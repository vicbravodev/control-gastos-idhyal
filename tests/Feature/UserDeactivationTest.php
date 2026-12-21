<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserDeactivationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_admin_deactivates_and_reactivates_without_deleting(): void
    {
        $admin = User::factory()->forRole('super_admin')->create();
        $asesor = User::factory()->forRole('asesor')->create();

        $this->actingAs($admin)->post(route('admin.users.deactivate', $asesor))->assertRedirect();
        $this->assertNotNull($asesor->fresh()->deactivated_at);

        $this->actingAs($admin)->post(route('admin.users.reactivate', $asesor))->assertRedirect();
        $this->assertNull($asesor->fresh()->deactivated_at);
    }

    public function test_deactivated_user_is_logged_out_on_next_request(): void
    {
        $asesor = User::factory()->forRole('asesor')->create(['deactivated_at' => now()]);

        $this->actingAs($asesor)->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_only_staff_managers_can_deactivate_and_nobody_deactivates_themselves(): void
    {
        $admin = User::factory()->forRole('super_admin')->create();
        $asesor = User::factory()->forRole('asesor')->create();

        $this->actingAs($asesor)->post(route('admin.users.deactivate', $admin))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.users.deactivate', $admin))->assertStatus(422);
        $this->assertNull($admin->fresh()->deactivated_at);
    }

    public function test_list_splits_active_and_deactivated(): void
    {
        $admin = User::factory()->forRole('super_admin')->create();
        User::factory()->forRole('asesor')->create(['deactivated_at' => now()]);

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertInertia(fn ($page) => $page->has('users', 1)->where('statusCounts.deactivated', 1));
        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'deactivated']))
            ->assertInertia(fn ($page) => $page->has('users', 1)->where('users.0.deactivated_at', fn ($v) => $v !== null));
    }
}
