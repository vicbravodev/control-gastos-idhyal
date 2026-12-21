<?php

namespace Tests\Feature;

use App\Models\ExpenseRequest;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseRequestSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_finds_own_requests_by_folio_and_hides_others(): void
    {
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        $asesor = User::factory()->forRole('asesor')->create();
        $other = User::factory()->forRole('asesor')->create();
        ExpenseRequest::factory()->create(['user_id' => $asesor->id, 'folio' => 'EXP-777001']);
        ExpenseRequest::factory()->create(['user_id' => $other->id, 'folio' => 'EXP-777002']);

        $this->actingAs($asesor)
            ->getJson(route('expense-requests.search', ['search' => '777']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.folio', 'EXP-777001');

        $this->actingAs($asesor)
            ->getJson(route('expense-requests.search', ['search' => '7']))
            ->assertJsonCount(0, 'data');
    }
}
