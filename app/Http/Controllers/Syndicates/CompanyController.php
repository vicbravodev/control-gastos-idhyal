<?php

namespace App\Http\Controllers\Syndicates;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Syndicate;
use App\Models\User;
use App\Support\Informes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Empresas afiliadas: cada asesor las registra en los sindicatos que tiene asignados. */
class CompanyController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $syndicates = Syndicate::query()->visibleTo($user)->orderBy('name')->get();

        return Inertia::render('syndicates/companies', [
            // Con informes conectado, las empresas se dan de alta allá; aquí quedan las copias de los recibos.
            'fromInformes' => Informes::enabled(),
            // Para registrar, solo los activos; la lista incluye las de sindicatos ya inactivos.
            'syndicates' => $syndicates->where('is_active', true)->values()->map(fn (Syndicate $s): array => ['id' => $s->id, 'name' => $s->label()]),
            'companies' => Company::query()->whereIn('syndicate_id', $syndicates->pluck('id'))
                ->with('syndicate')->withCount('receipts')->orderBy('name')->get()
                ->map(fn (Company $c): array => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'syndicate' => $c->syndicate->label(),
                    'receipts_count' => $c->receipts_count,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_if(Informes::enabled(), 404);

        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'syndicate_id' => ['required', 'integer', Rule::in(Syndicate::query()->usableBy($user)->pluck('id'))],
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('companies', 'name')->where('syndicate_id', $request->integer('syndicate_id')),
            ],
        ], [
            'syndicate_id.in' => __('No tienes asignado ese sindicato.'),
            'name.unique' => __('Esa empresa ya está registrada en ese sindicato.'),
        ]);

        Company::query()->create([...$data, 'name' => trim($data['name']), 'created_by_user_id' => $user->id]);

        return back()->with('status', __('Empresa registrada.'));
    }
}
