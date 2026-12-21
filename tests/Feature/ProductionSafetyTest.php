<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_skips_demo_data_in_production(): void
    {
        $this->app['env'] = 'production';

        // Directo, sin db:seed: en producción ese comando pide confirmación.
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();

        $this->assertSame(0, User::query()->count());
    }

    public function test_horizon_is_closed_to_regular_users_outside_local(): void
    {
        $this->seed(RoleSeeder::class);
        $this->app['env'] = 'production';

        $this->actingAs(User::factory()->forRole('contabilidad')->create())
            ->get('/horizon')
            ->assertForbidden();

        $this->actingAs(User::factory()->forRole('super_admin')->create())
            ->get('/horizon')
            ->assertOk();
    }
}
