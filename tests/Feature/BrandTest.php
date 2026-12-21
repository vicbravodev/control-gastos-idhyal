<?php

namespace Tests\Feature;

use App\Support\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_is_idhyal(): void
    {
        $this->assertSame('IDHYAL', Brand::current()['name']);
    }

    public function test_key_is_case_insensitive(): void
    {
        config(['brand.key' => 'Conasim']);

        $this->assertSame('conasim', Brand::current()['key']);
    }

    public function test_unknown_brand_fails_loudly(): void
    {
        config(['brand.key' => 'conasin']);
        $this->expectException(\InvalidArgumentException::class);

        Brand::current();
    }

    public function test_apply_sets_app_and_mail_sender_name(): void
    {
        config(['brand.key' => 'conasim']);

        Brand::apply();

        $this->assertSame('Control de Gastos CONASIM', config('app.name'));
        $this->assertSame('Control de Gastos CONASIM', config('mail.from.name'));
    }

    public function test_login_shares_the_active_brand(): void
    {
        config(['brand.key' => 'conasim']);
        Brand::apply();

        $this->get('/login')->assertInertia(fn ($page) => $page
            ->where('brand.name', 'CONASIM')
            ->where('brand.modules.syndicates', false)
            ->where('brand.modules.receipts', false));
    }

    public function test_every_brand_logo_exists(): void
    {
        foreach (config('brand.brands') as $brand) {
            $this->assertFileExists(public_path($brand['logo']));
        }
    }
}
