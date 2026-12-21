<?php

namespace App\Cuentas\Http\Controllers;

use App\Cuentas\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class SignOutController
{
    public function __invoke(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Solo se vuelve a un sistema registrado, nunca a una URL que venga en la petición.
        $id = (string) $request->query('client_id');
        $client = Str::isUuid($id) ? Client::find($id) : null;

        return $client ? redirect()->away($client->homeUrl()) : redirect()->route('login');
    }
}
