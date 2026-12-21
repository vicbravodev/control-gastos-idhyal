<?php

namespace Tests\Feature;

use App\Support\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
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
            ->where('brand.modules.syndicates', true)
            ->where('brand.modules.receipts', true));
    }

    public function test_idhyal_has_no_syndicate_modules(): void
    {
        $this->get('/login')->assertInertia(fn ($page) => $page
            ->where('brand.modules.syndicates', false)
            ->where('brand.modules.receipts', false));
    }

    public function test_every_brand_logo_exists(): void
    {
        foreach (config('brand.brands') as $brand) {
            $this->assertFileExists(public_path($brand['logo']));
        }
    }

    public function test_conasim_login_has_no_idhyal(): void
    {
        config(['brand.key' => 'conasim']);
        Brand::apply();

        $this->get('/login')->assertSee('data-brand="conasim"', false)
            ->assertSee('images/logo-conasim.png', false)
            ->assertDontSee('IDHYAL')
            ->assertDontSee('logo-idhyal');
    }

    public function test_no_brand_is_hardcoded_in_views_or_ui(): void
    {
        $hits = collect(File::allFiles(resource_path()))
            ->filter(fn ($file) => preg_match('/IDHYAL|logo-idhyal/', $file->getContents()))
            ->map->getRelativePathname()->values()->all();

        $this->assertSame([], $hits);
    }

    public function test_ui_uses_color_tokens_instead_of_palette_shades(): void
    {
        // text-red-600, bg-amber-50… se saltan los tokens (success, warning, destructive…) y no siguen la marca.
        $palette = '/\b(?:bg|text|border|ring|fill|stroke|decoration|from|to|via|outline|divide)-(?:red|green|blue|yellow|amber|emerald|orange|gray|slate|zinc|neutral|stone|purple|indigo|sky|rose|pink|lime|teal|cyan|violet|fuchsia)-\d{2,3}\b/';

        $hits = collect(File::allFiles(resource_path('js')))
            ->filter(fn ($file) => preg_match($palette, $file->getContents()))
            ->map->getRelativePathname()->values()->all();

        $this->assertSame([], $hits);
    }

    public function test_conasim_colors_cover_light_and_dark(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertStringContainsString("[data-brand='conasim'] {", $css);
        $this->assertStringContainsString("[data-brand='conasim'].dark {", $css);

        foreach (['--brand:', '--brand-deep:', '--brand-accent:', '--gold-500:', '--blue-500:'] as $token) {
            $this->assertStringContainsString($token, Str::after($css, "[data-brand='conasim'] {"));
        }
    }

    public function test_pdf_layout_uses_the_brand(): void
    {
        config(['brand.key' => 'conasim']);

        $html = view('pdf.layout', ['generatedAt' => now()])->render();

        $this->assertStringContainsString('CONASIM', $html);
        $this->assertStringContainsString('#0076B3', $html);
        $this->assertStringContainsString('data:image/png;base64,'.base64_encode(File::get(public_path('images/logo-conasim.png'))), $html);
        $this->assertStringNotContainsString('IDHYAL', $html);
    }

    public function test_empty_private_root_falls_back_to_the_default(): void
    {
        $_ENV['FILESYSTEM_LOCAL_ROOT'] = $_SERVER['FILESYSTEM_LOCAL_ROOT'] = '';

        try {
            $config = require config_path('filesystems.php');
        } finally {
            unset($_ENV['FILESYSTEM_LOCAL_ROOT'], $_SERVER['FILESYSTEM_LOCAL_ROOT']);
        }

        $this->assertSame(storage_path('app/private'), $config['disks']['local']['root']);
    }

    /** Texto blanco sobre #2a9bd6 no llega a contraste AA; sobre #0a72ad (azul de botón en oscuro) sí. */
    public function test_conasim_dark_buttons_keep_readable_contrast(): void
    {
        $dark = Str::before(Str::after(File::get(resource_path('css/app.css')), "[data-brand='conasim'].dark {"), '}');

        $this->assertStringContainsString('--brand: #0a72ad;', $dark);
    }
}
