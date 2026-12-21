<?php

namespace App\Cuentas\Http\Controllers;

use App\Cuentas\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController
{
    public function __invoke(Request $request): JsonResponse
    {
        $account = $request->user();
        $client = Client::findOrFail($account->token()->oauth_client_id);

        // El acceso se decide aquí, no en cada gastos: sin acceso a este sistema, no hay datos.
        abort_unless($account->canEnter($client), 403, 'Sin acceso a este sistema.');

        return response()->json([
            'cuentas_id' => $account->uuid,
            'nombre' => $account->name,
            'correo' => $account->email,
            'activo' => true,
            'version' => $account->version,
        ]);
    }
}
