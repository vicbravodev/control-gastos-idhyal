<?php

namespace Tests\Cuentas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ModeIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_cuentas_has_none_of_the_expense_routes_or_tables(): void
    {
        $this->assertFalse(Route::has('dashboard'));
        $this->assertFalse(Route::has('expense-requests.index'));
        $this->assertFalse(Schema::hasTable('expense_requests'));
        $this->assertFalse(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('accounts'));
    }

    public function test_login_page_is_neutral_with_every_company_logo(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn ($page) => $page
            ->component('auth/login')
            ->where('brand.key', 'cuentas')
            ->has('brand.logos', count(config('brand.brands'))));
    }
}
