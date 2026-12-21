<?php

return [
    'key' => env('APP_BRAND', 'idhyal'),

    'brands' => [
        'idhyal' => [
            'name' => 'IDHYAL',
            'app_name' => 'Control de Gastos IDHYAL',
            'logo' => 'images/logo-idhyal.png',
            'logo_alt' => 'IDHYAL',
            // Correos y PDFs: tokens brand-deep, brand-accent, brand y brand-soft del design system.
            'colors' => ['bar' => '#0B2238', 'accent' => '#E2A520', 'brand' => '#005993', 'soft' => '#E6EEF5'],
            'modules' => ['syndicates' => false, 'receipts' => false, 'sales' => true],
            // Las facturas deben venir a nombre de la empresa (RFC en EXPENSE_REPORT_CFDI_EXPECTED_RECEIVER_RFC).
            'validates_cfdi_receiver_rfc' => true,
            // Con qué tipo de comprobante arranca el formulario: aquí casi todo es factura.
            'default_document_type' => 'factura',
            // Si un recibo o nota puede comprobarse con una foto (JPG o PNG) además de PDF.
            'receipt_photos' => false,
            // Consulta cada factura en el SAT y cruza al emisor con la lista 69-B (deduce gastos).
            'verifies_cfdi_with_sat' => true,
            // Pide evidencia de materialidad por concepto (perfiles) y datos del viaje en viáticos.
            'requires_expense_evidence' => true,
        ],
        'conasim' => [
            'name' => 'CONASIM',
            'app_name' => 'Control de Gastos CONASIM',
            'logo' => 'images/logo-conasim.png',
            'logo_alt' => 'Confederación de Agrupaciones Sindicales Mexicanas — CONASIM',
            'colors' => ['bar' => '#00669B', 'accent' => '#9FD8F5', 'brand' => '#0076B3', 'soft' => '#E3F1F9'],
            'modules' => ['syndicates' => true, 'receipts' => true, 'sales' => false],
            'validates_cfdi_receiver_rfc' => false,
            // Sin RFC no se deduce: lo común es comprobar con recibos o notas, no con CFDI.
            'default_document_type' => 'recibo',
            'receipt_photos' => true,
            // Sin RFC propio: casi todo se comprueba con recibos y nada se deduce.
            'verifies_cfdi_with_sat' => false,
            'requires_expense_evidence' => false,
        ],
    ],
];
