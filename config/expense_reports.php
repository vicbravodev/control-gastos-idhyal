<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validación semántica del XML de comprobación (CFDI SAT México)
    |--------------------------------------------------------------------------
    |
    | Además de mimes:xml, el sistema puede exigir que el archivo sea un
    | Comprobante Fiscal Digital por Internet en los namespaces oficiales
    | del SAT (CFDI 3.3 / 4.0) y, opcionalmente, que el atributo Total
    | coincida con el monto comprobado declarado en el formulario.
    |
    */

    'cfdi' => [

        'validate_structure' => (bool) env('EXPENSE_REPORT_CFDI_VALIDATE_STRUCTURE', true),

        'require_total_matches_reported' => (bool) env('EXPENSE_REPORT_CFDI_REQUIRE_TOTAL_MATCH', true),

        'total_match_tolerance_cents' => max(0, (int) env('EXPENSE_REPORT_CFDI_TOTAL_TOLERANCE_CENTS', 2)),

        'require_moneda_mxn' => (bool) env('EXPENSE_REPORT_CFDI_REQUIRE_MONEDA_MXN', true),

        /*
        |----------------------------------------------------------------------
        | Validación del RFC del receptor
        |----------------------------------------------------------------------
        |
        | Si se define, el atributo `Receptor.Rfc` del CFDI debe coincidir
        | exactamente con este valor. Atrapa el error común de subir una
        | factura emitida a nombre personal en lugar de a la empresa.
        | Dejarlo en null deshabilita la validación.
        |
        */

        'expected_receiver_rfc' => env('EXPENSE_REPORT_CFDI_EXPECTED_RECEIVER_RFC'),

        /*
        |----------------------------------------------------------------------
        | Validación del rango de fechas del comprobante
        |----------------------------------------------------------------------
        |
        | Rechaza facturas más viejas que `max_age_days` o emitidas con más de
        | `allow_future_days` de adelanto. Sirve para evitar comprobaciones
        | extemporáneas o facturas adelantadas.
        |
        */

        'validate_fecha_range' => (bool) env('EXPENSE_REPORT_CFDI_VALIDATE_FECHA_RANGE', true),

        'max_age_days' => max(0, (int) env('EXPENSE_REPORT_CFDI_MAX_AGE_DAYS', 365)),

        'allow_future_days' => max(0, (int) env('EXPENSE_REPORT_CFDI_ALLOW_FUTURE_DAYS', 1)),

    ],

    /*
    |--------------------------------------------------------------------------
    | Verificación de facturas con el SAT (materialidad, fase 1)
    |--------------------------------------------------------------------------
    |
    | Solo corre en marcas con `verifies_cfdi_with_sat` en config/brand.php.
    | Al subir una factura se consulta su estado en el servicio público del
    | SAT y se cruza al emisor con la lista del artículo 69-B del CFF. Una
    | factura cancelada o de un emisor definitivo en 69-B no se acepta. Si el
    | SAT no responde, la factura entra y se revisa después con
    | `sat:recheck-cfdis --pending`.
    |
    */

    'sat' => [

        'verify' => (bool) env('EXPENSE_REPORT_SAT_VERIFY', true),

        'consulta_url' => env(
            'EXPENSE_REPORT_SAT_CONSULTA_URL',
            'https://consultaqr.facturaelectronica.sat.gob.mx/ConsultaCFDIService.svc',
        ),

        'timeout_seconds' => max(1, (int) env('EXPENSE_REPORT_SAT_TIMEOUT_SECONDS', 8)),

        'list_69b_url' => env(
            'EXPENSE_REPORT_SAT_69B_URL',
            // Liga del portal de Datos Abiertos del SAT; la vieja de omawww.sat.gob.mx dejó de actualizarse.
            'https://wu1agsprosta001.blob.core.windows.net/agsc-publicaciones/Datos_abiertos/Documents_AGAFF/Listado_completo_69-B.csv',
        ),

        // Si la descarga trae menos filas, se descarta para no vaciar la lista por un archivo roto.
        'list_69b_min_rows' => max(1, (int) env('EXPENSE_REPORT_SAT_69B_MIN_ROWS', 1000)),

        // Antigüedad máxima (por fecha del CFDI) de lo que se vuelve a revisar cada semana.
        'recheck_months' => max(1, (int) env('EXPENSE_REPORT_SAT_RECHECK_MONTHS', 12)),

    ],

];
