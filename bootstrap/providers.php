<?php

use App\Providers\AppServiceProvider;
use App\Providers\CuentasServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    HorizonServiceProvider::class,
    // Al final: en gastos con cuentas encendido, reemplaza el login local de FortifyServiceProvider.
    CuentasServiceProvider::class,
];
