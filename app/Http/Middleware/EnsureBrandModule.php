<?php

namespace App\Http\Middleware;

use App\Support\Brand;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas de un módulo que solo existe en algunas marcas (config/brand.php): en las demás, 404.
 *   middleware('module:syndicates')
 */
class EnsureBrandModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless(Brand::module($module), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
