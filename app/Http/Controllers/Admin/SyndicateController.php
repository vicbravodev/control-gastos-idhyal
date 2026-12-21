<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Syndicate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Catálogo de sindicatos: datos del encabezado del recibo y logo. */
class SyndicateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/syndicates/index', [
            'syndicates' => Syndicate::query()->withCount(['users', 'companies', 'receipts'])->orderBy('name')->get()
                ->map(fn (Syndicate $s): array => [
                    ...$s->only(['id', 'name', 'short_name', 'address', 'registration', 'city', 'is_active', 'users_count', 'companies_count', 'receipts_count']),
                    'logo_url' => $s->logo_path ? route('syndicates.logo', $s) : null,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $syndicate = Syndicate::query()->create($this->validated($request));
        $this->storeLogo($request, $syndicate);

        return back()->with('status', __('Sindicato creado.'));
    }

    public function update(Request $request, Syndicate $syndicate): RedirectResponse
    {
        $syndicate->update($this->validated($request, $syndicate));
        $this->storeLogo($request, $syndicate);

        return back()->with('status', __('Sindicato actualizado.'));
    }

    /** El logo sale en pantalla y en el recibo; no es confidencial. */
    public function logo(Syndicate $syndicate): StreamedResponse
    {
        abort_if($syndicate->logo_path === null || ! Storage::exists($syndicate->logo_path), 404);

        return Storage::response($syndicate->logo_path);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Syndicate $syndicate = null): array
    {
        return Arr::except($request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('syndicates', 'name')->ignore($syndicate?->id)],
            'short_name' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string', 'max:1000'],
            'registration' => ['nullable', 'string', 'max:64'],
            'city' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
            // PNG o JPG: es lo que dompdf incrusta sin problema.
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048'],
        ]), ['logo']) + ['is_active' => $request->boolean('is_active', $syndicate?->is_active ?? true)];
    }

    private function storeLogo(Request $request, Syndicate $syndicate): void
    {
        if (! $request->hasFile('logo')) {
            return;
        }

        // El logo anterior se conserva, con quién y cuándo lo reemplazó: los recibos ya emitidos lo usaron.
        $previous = $syndicate->previous_logos ?? [];
        if ($syndicate->logo_path !== null) {
            $previous[] = [
                'path' => $syndicate->logo_path,
                'replaced_at' => now()->toIso8601String(),
                'replaced_by_user_id' => $request->user()->id,
            ];
        }

        $syndicate->forceFill([
            'logo_path' => $request->file('logo')->store('sindicatos/logos'),
            'previous_logos' => $previous,
        ])->save();
    }
}
