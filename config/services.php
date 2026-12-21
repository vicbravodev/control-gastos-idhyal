<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Inicio de sesión único (modo gastos). Sin CUENTAS_URL cada instancia usa su propio login.
    'cuentas' => [
        'url' => env('CUENTAS_URL'),
        // Para llamadas de servidor a servidor, si no es la pública (en local: http://cuentas).
        'internal_url' => env('CUENTAS_INTERNAL_URL'),
        'client_id' => env('CUENTAS_CLIENT_ID'),
        'client_secret' => env('CUENTAS_CLIENT_SECRET'),
        'webhook_secret' => env('CUENTAS_WEBHOOK_SECRET'),
    ],

    // Modo cuentas: ritmo de las invitaciones en bloque. Resend permite 10 correos por segundo en toda la cuenta y,
    // en el plan gratuito, 100 al día: el resto queda para los demás correos. por_dia en 0 = sin tope diario.
    'invitaciones' => [
        'por_segundo' => (int) env('INVITACIONES_POR_SEGUNDO', 2),
        'por_dia' => (int) env('INVITACIONES_POR_DIA', 80),
    ],

    // Gastos CONASIM: las empresas de los recibos vienen de informes. Sin INFORMES_URL, se registran aquí.
    'informes' => [
        'url' => env('INFORMES_URL'),
        'secret' => env('INFORMES_SECRET'),
    ],

];
