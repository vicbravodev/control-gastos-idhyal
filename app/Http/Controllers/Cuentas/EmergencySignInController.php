<?php

namespace App\Http\Controllers\Cuentas;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class EmergencySignInController
{
    public function __invoke(Request $request, User $user): RedirectResponse
    {
        // Un solo uso: la firma se guarda al usarla.
        abort_unless(Cache::add('login-link:'.$request->query('signature'), true, now()->addMinutes(15)), 403);
        abort_if($user->deactivated_at !== null, 403);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('cuentas.signed_in_at', now()->timestamp);
        Log::warning('gastos: entrada de emergencia', ['user_id' => $user->id, 'ip' => $request->ip()]);

        return redirect()->route('dashboard');
    }
}
