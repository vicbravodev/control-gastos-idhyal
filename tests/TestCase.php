<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyFeature(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * Las solicitudes que la persona ve en Pendientes con ese "qué falta".
     *
     * @return list<int>
     */
    protected function pendingIds(User $user, string $kind): array
    {
        $items = $this->actingAs($user)->get(route('dashboard'))->assertOk()->viewData('page')['props']['items'];

        return array_values(array_map(fn (array $i) => $i['expense_request_id'], array_filter($items, fn (array $i) => $i['kind'] === $kind)));
    }
}
