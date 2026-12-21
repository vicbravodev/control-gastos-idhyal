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
            // Correos: tokens brand-deep, brand-accent y brand del design system.
            'mail' => ['bar' => '#0B2238', 'accent' => '#E2A520', 'button' => '#005993'],
            'modules' => ['syndicates' => false, 'receipts' => false],
            // Las facturas deben venir a nombre de la empresa (RFC en EXPENSE_REPORT_CFDI_EXPECTED_RECEIVER_RFC).
            'validates_cfdi_receiver_rfc' => true,
        ],
        'conasim' => [
            'name' => 'CONASIM',
            'app_name' => 'Control de Gastos CONASIM',
            'logo' => 'images/logo-conasim.png',
            'logo_alt' => 'Confederación de Agrupaciones Sindicales Mexicanas — CONASIM',
            'pdf' => ['primary' => '#0076B3', 'accent' => '#005A8A'],
            'mail' => ['bar' => '#00669B', 'accent' => '#9FD8F5', 'button' => '#0076B3'],
            'modules' => ['syndicates' => false, 'receipts' => false],
            'validates_cfdi_receiver_rfc' => false,
        ],
    ],
];
