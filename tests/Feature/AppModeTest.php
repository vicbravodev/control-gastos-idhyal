<?php

namespace Tests\Feature;

use App\Support\AppMode;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AppModeTest extends TestCase
{
    public function test_gastos_does_not_expose_the_cuentas_server(): void
    {
        $this->assertSame('gastos', AppMode::current());
        $this->assertFalse(Route::has('passport.authorizations.authorize'));
        $this->assertFalse(Route::has('passport.token'));
        $this->assertFalse(Route::has('cuentas.me'));
        $this->get('/oauth/authorize')->assertNotFound();
    }

    public function test_unknown_mode_fails_loudly(): void
    {
        config(['app.mode' => 'cuenta']);
        $this->expectException(\InvalidArgumentException::class);

        AppMode::current();
    }
}
