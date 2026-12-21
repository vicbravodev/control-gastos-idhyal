<?php

return [
    'key' => env('APP_BRAND', 'idhyal'),

    'brands' => [
        'idhyal' => [
            'name' => 'IDHYAL',
            'app_name' => 'Control de Gastos IDHYAL',
            'logo' => 'images/logo-idhyal.png',
            'logo_alt' => 'IDHYAL',
            'pdf' => ['primary' => '#1a3a73', 'accent' => '#c09940'],
            'modules' => ['syndicates' => false, 'receipts' => false],
        ],
        'conasim' => [
            'name' => 'CONASIM',
            'app_name' => 'Control de Gastos CONASIM',
            'logo' => 'images/logo-conasim.png',
            'logo_alt' => 'Confederación de Agrupaciones Sindicales Mexicanas — CONASIM',
            'pdf' => ['primary' => '#0076B3', 'accent' => '#005A8A'],
            'modules' => ['syndicates' => false, 'receipts' => false],
        ],
    ],
];
