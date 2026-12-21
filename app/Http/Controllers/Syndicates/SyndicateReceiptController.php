<?php

namespace App\Http\Controllers\Syndicates;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Syndicate;
use App\Models\SyndicateReceipt;
use App\Models\User;
use App\Support\AmountInWords;
use App\Support\Informes;
use App\Support\InformesException;
use App\Support\PdfDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Recibos que emite un sindicato por dinero ya recibido de una empresa afiliada.
 * Cada quien ve y emite solo en sus sindicatos. Se cancelan con motivo; nunca se borran.
 *
 * Con informes conectado (Informes::enabled), las empresas son las que la persona ve en informes y el
 * sindicato que emite es el de la empresa allá; cada quien ve además los recibos que emitió.
 */
class SyndicateReceiptController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $syndicateIds = Syndicate::query()->visibleTo($user)->pluck('id');
        $informes = Informes::enabled();

        $receipts = SyndicateReceipt::query()
            ->where(fn ($q) => $q->whereIn('syndicate_id', $syndicateIds)->when($informes, fn ($q) => $q->orWhere('issued_by_user_id', $user->id)))
            ->with(['syndicate', 'company', 'issuedBy:id,name', 'cancelledBy:id,name'])
            ->when($request->query('search'), fn ($q, $search) => $q->whereHas('company', fn ($c) => $c->whereRaw('lower(name) like ?', ['%'.mb_strtolower($search).'%'])))
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (SyndicateReceipt $r): array => [
                'id' => $r->id,
                'folio' => $r->folio,
                'syndicate' => $r->syndicate->label(),
                'company' => $r->company->name,
                'amount_cents' => $r->amount_cents,
                'concept' => $r->concept,
                'issued_on' => $r->issued_on->toDateString(),
                'issued_by' => $r->issuedBy->name,
                'cancelled_at' => $r->cancelled_at?->toIso8601String(),
                'cancelled_by' => $r->cancelledBy?->name,
                'cancellation_reason' => $r->cancellation_reason,
            ]);

        return Inertia::render('syndicates/receipts/index', [
            'receipts' => $receipts,
            'filters' => ['search' => $request->query('search', '')],
            'canCancel' => $user->hasPermission('syndicate_receipt.cancel'),
            'canIssue' => $informes || Syndicate::query()->usableBy($user)->exists(),
            'hasSyndicates' => $informes || $syndicateIds->isNotEmpty(),
            'fromInformes' => $informes,
        ]);
    }

    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (Informes::enabled()) {
            try {
                $syndicates = $this->informesSyndicates(Informes::companies($user));
                $error = null;
            } catch (InformesException $e) {
                [$syndicates, $error] = [[], $e->getMessage()];
            }

            return Inertia::render('syndicates/receipts/create', [
                'syndicates' => $syndicates,
                'today' => now()->toDateString(),
                'fromInformes' => true,
                'informesError' => $error,
            ]);
        }

        return Inertia::render('syndicates/receipts/create', [
            'syndicates' => Syndicate::query()->usableBy($user)->with(['companies' => fn ($q) => $q->orderBy('name')])->orderBy('name')->get()
                ->map(fn (Syndicate $s): array => [
                    'id' => $s->id,
                    'name' => $s->label(),
                    'companies' => $s->companies->map->only(['id', 'name'])->values(),
                ]),
            'today' => now()->toDateString(),
            'fromInformes' => false,
            'informesError' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $rules = [
            'amount_cents' => ['required', 'integer', 'min:1', 'max:99999999999'],
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'concept' => ['required', 'string', 'max:2000'],
        ];

        if (Informes::enabled()) {
            $data = $request->validate(['company_id' => ['required', 'integer'], ...$rules]);
            $company = $this->companyFromInformes($user, (int) $data['company_id']);
        } else {
            $usable = Syndicate::query()->usableBy($user)->pluck('id');
            $data = $request->validate([
                'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->whereIn('syndicate_id', $usable->all())],
                ...$rules,
            ], ['company_id.exists' => __('Elige una empresa de un sindicato que tengas asignado.')]);
            $company = Company::query()->findOrFail($data['company_id']);
        }

        $receipt = DB::transaction(function () use ($company, $data, $user): SyndicateReceipt {
            // Bloquea al sindicato para que dos recibos al mismo tiempo no tomen el mismo folio.
            Syndicate::query()->whereKey($company->syndicate_id)->lockForUpdate()->first();
            $folio = (int) SyndicateReceipt::query()->where('syndicate_id', $company->syndicate_id)->max('folio') + 1;

            return SyndicateReceipt::query()->create([
                'syndicate_id' => $company->syndicate_id,
                'folio' => $folio,
                'company_id' => $company->id,
                'amount_cents' => $data['amount_cents'],
                'concept' => trim($data['concept']),
                'issued_on' => $data['issued_on'],
                'issued_by_user_id' => $user->id,
            ]);
        });

        return redirect()->route('syndicate-receipts.index')
            ->with('status', __('Recibo :folio emitido.', ['folio' => $receipt->folio]));
    }

    public function pdf(Request $request, SyndicateReceipt $receipt): HttpResponse
    {
        $this->authorizeSyndicate($request->user(), $receipt);
        $receipt->load(['syndicate', 'company', 'issuedBy', 'cancelledBy']);

        return PdfDocument::make('pdf.syndicate-receipt', [
            'receipt' => $receipt,
            'amountInWords' => AmountInWords::pesos($receipt->amount_cents),
            'generatedAt' => now(),
        ])->stream('recibo-'.str($receipt->syndicate->label())->slug().'-'.$receipt->folio.'.pdf');
    }

    public function cancel(Request $request, SyndicateReceipt $receipt): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasPermission('syndicate_receipt.cancel'), 403);
        $this->authorizeSyndicate($user, $receipt);

        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        if ($receipt->cancelled_at !== null) {
            return back()->withErrors(['reason' => __('Ese recibo ya estaba cancelado.')]);
        }

        $receipt->forceFill([
            'cancelled_at' => now(),
            'cancelled_by_user_id' => $user->id,
            'cancellation_reason' => trim($data['reason']),
        ])->save();

        return back()->with('status', __('Recibo :folio cancelado.', ['folio' => $receipt->folio]));
    }

    private function authorizeSyndicate(User $user, SyndicateReceipt $receipt): void
    {
        abort_unless(
            (Informes::enabled() && $receipt->issued_by_user_id === $user->id)
            || Syndicate::query()->visibleTo($user)->whereKey($receipt->syndicate_id)->exists(),
            403,
        );
    }

    /**
     * Las empresas de informes agrupadas por el sindicato de aquí que les corresponde (tabla informes_syndicates:
     * varias ramas de informes caen en un mismo sindicato de aquí). Una empresa cuya rama no está emparejada, o
     * cuyo sindicato está inactivo aquí, no sale.
     *
     * @param  list<array{id: int, name: string, branch: ?string, syndicate_id: int}>  $companies
     * @return list<array{id: int, name: string, companies: list<array{id: int, name: string}>}>
     */
    private function informesSyndicates(array $companies): array
    {
        $local = self::localSyndicates(array_column($companies, 'syndicate_id'));

        return collect($companies)
            ->filter(fn (array $c) => $local->has($c['syndicate_id']))
            ->groupBy(fn (array $c) => $local[$c['syndicate_id']]->id)
            ->map(fn ($group) => [
                'id' => $local[$group->first()['syndicate_id']]->id,
                'name' => $local[$group->first()['syndicate_id']]->label(),
                'companies' => $group->map(fn (array $c) => ['id' => $c['id'], 'name' => self::companyLabel($c)])->values()->all(),
            ])
            ->sortBy('name')->values()->all();
    }

    /**
     * La empresa elegida, si sigue entre las que la persona ve en informes, copiada aquí con el nombre y el
     * sindicato de hoy. Si después la renombran en informes, el siguiente recibo usa otra copia y los viejos
     * conservan la suya: un recibo no cambia nunca.
     */
    private function companyFromInformes(User $user, int $informesId): Company
    {
        try {
            $companies = Informes::companies($user);
        } catch (InformesException $e) {
            throw ValidationException::withMessages(['company_id' => $e->getMessage()]);
        }

        $chosen = collect($companies)->firstWhere('id', $informesId);
        $syndicate = $chosen ? self::localSyndicates([$chosen['syndicate_id']])->first() : null;

        if ($syndicate === null) {
            throw ValidationException::withMessages(['company_id' => __('Esa empresa ya no está entre las tuyas en Informes.')]);
        }

        // Por (sindicato, nombre), que es único: con el mismo nombre, el recibo se ve igual.
        $company = Company::query()->firstOrNew(['syndicate_id' => $syndicate->id, 'name' => self::companyLabel($chosen)]);
        if (! $company->exists) {
            $company->forceFill(['informes_id' => $informesId, 'created_by_user_id' => $user->id])->save();
        }

        return $company;
    }

    /**
     * Los sindicatos activos de aquí, por id de la rama en informes.
     *
     * @param  array<int>  $informesIds
     * @return Collection<int, Syndicate>
     */
    private static function localSyndicates(array $informesIds): Collection
    {
        $pairs = DB::table('informes_syndicates')->whereIn('informes_id', $informesIds)->pluck('syndicate_id', 'informes_id');
        $syndicates = Syndicate::query()->where('is_active', true)->whereIn('id', $pairs->unique())->get()->keyBy('id');

        return $pairs->filter(fn ($id) => $syndicates->has($id))->map(fn ($id) => $syndicates[$id]);
    }

    /** @param  array{name: string, branch: ?string}  $company */
    private static function companyLabel(array $company): string
    {
        return filled($company['branch']) ? "{$company['name']} — {$company['branch']}" : $company['name'];
    }
}
