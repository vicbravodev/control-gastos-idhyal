<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Services\Inbox\PendingInbox;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** El inicio es la bandeja "Mis pendientes": lo que le toca a la persona, lo más viejo arriba. */
class DashboardController extends Controller
{
    public function __invoke(Request $request, PendingInbox $inbox): InertiaResponse
    {
        $user = $request->user();

        return Inertia::render('dashboard', [
            'items' => $inbox->for($user),
            'inFlight' => $inbox->inFlightFor($user),
            'stats' => $inbox->statsFor($user),
            'budget' => $user->can('viewAny', Budget::class) || $user->hasPermission('expense_request.approve') ? $inbox->territoryBudgetFor($user) : null,
            'kinds' => collect(PendingInbox::KINDS)
                ->map(fn (array $k, string $id) => ['id' => $id, 'label' => $k[0], 'missing' => $k[1], 'action' => $k[2]])
                ->values(),
        ]);
    }
}
