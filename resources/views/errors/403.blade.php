@php($brand = \App\Support\Brand::current())
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sin permiso · {{ $brand['name'] }}</title>
    <link rel="icon" href="/{{ $brand['logo'] }}" type="image/png">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-paper text-ink">
    <main class="mx-auto flex min-h-svh max-w-md flex-col justify-center gap-3 px-6">
        <span class="t-overline">Error 403</span>
        <h1 class="t-h1">No tienes permiso para ver esto</h1>
        <p class="text-ink-3">{{ $exception->getMessage() && ! in_array($exception->getMessage(), ['This action is unauthorized.', __('This action is unauthorized.')], true) ? $exception->getMessage() : 'Tu cuenta no tiene acceso a esta parte. Si crees que debería, pídelo a administración.' }}</p>
        <p class="mt-3"><a href="/dashboard" class="font-medium text-brand-text hover:underline">Volver al inicio</a></p>
    </main>
</body>
</html>
