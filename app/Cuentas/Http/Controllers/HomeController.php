<?php

namespace App\Cuentas\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class HomeController
{
    /** Inicio de cuentas: a qué sistemas entra la persona. */
    public function __invoke(): Response
    {
        $account = request()->user();

        return Inertia::render('cuentas/inicio', [
            'sistemas' => $account->isActive()
                ? $account->systems()->where('revoked', false)->orderBy('name')->get()->map(fn ($c) => [
                    'nombre' => $c->name,
                    'url' => $c->entryUrl(),
                    'logo' => config('brand.brands.'.$c->brandKey().'.logo'),
                ])
                : [],
            'dos_factores' => $account->two_factor_confirmed_at !== null,
        ]);
    }
}
