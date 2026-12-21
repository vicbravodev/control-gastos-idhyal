<?php

namespace App\Cuentas\Http\Controllers;

use App\Cuentas\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SignOutController
{
    public function __invoke(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Solo se vuelve a un sistema registrado, nunca a una URL que venga en la petición.
        $client = Client::find($request->query('client_id'));

        return $client ? redirect()->away($client->homeUrl()) : redirect()->route('login');
    }
}
