<?php

namespace App\Http\Controllers\Syndicates;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Syndicate;
use App\Models\SyndicateReceipt;
use App\Models\User;
use App\Support\AmountInWords;
use App\Support\PdfDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Recibos que emite un sindicato por dinero ya recibido de una empresa afiliada.
 * Cada quien ve y emite solo en sus sindicatos. Se cancelan con motivo; nunca se borran.
 */
class SyndicateReceiptController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $syndicateIds = Syndicate::query()->visibleTo($user)->pluck('id');

        $receipts = SyndicateReceipt::query()
            ->whereIn('syndicate_id', $syndicateIds)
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
            'canIssue' => Syndicate::query()->usableBy($user)->exists(),
            'hasSyndicates' => $syndicateIds->isNotEmpty(),
        ]);
    }

    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('syndicates/receipts/create', [
            'syndicates' => Syndicate::query()->usableBy($user)->with(['companies' => fn ($q) => $q->orderBy('name')])->orderBy('name')->get()
                ->map(fn (Syndicate $s): array => [
                    'id' => $s->id,
                    'name' => $s->label(),
                    'companies' => $s->companies->map->only(['id', 'name'])->values(),
                ]),
            'today' => now()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $usable = Syndicate::query()->usableBy($user)->pluck('id');

        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->whereIn('syndicate_id', $usable->all())],
            'amount_cents' => ['required', 'integer', 'min:1', 'max:99999999999'],
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'concept' => ['required', 'string', 'max:2000'],
        ], ['company_id.exists' => __('Elige una empresa de un sindicato que tengas asignado.')]);

        $company = Company::query()->findOrFail($data['company_id']);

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
        abort_unless(Syndicate::query()->visibleTo($user)->whereKey($receipt->syndicate_id)->exists(), 403);
    }
}
