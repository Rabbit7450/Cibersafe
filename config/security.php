<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content-Security-Policy
    |--------------------------------------------------------------------------
    |
    | Política base para reducir XSS y cargas de terceros no autorizadas.
    | Puedes ajustar script/style src si incorporas librerías externas.
    |
    */

    'enable_csp' => (bool) env('SECURITY_ENABLE_CSP', true),

    'enable_csp_local' => (bool) env('SECURITY_ENABLE_CSP_LOCAL', false),

    'csp_script_src' => env('SECURITY_CSP_SCRIPT_SRC', "'self' 'unsafe-inline'"),

    'csp_style_src' => env('SECURITY_CSP_STYLE_SRC', "'self' 'unsafe-inline'"),

    'csp_upgrade_insecure_requests' => (bool) env('SECURITY_CSP_UPGRADE_INSECURE_REQUESTS', true),

    /*
    |--------------------------------------------------------------------------
    | HTTP Strict Transport Security
    |--------------------------------------------------------------------------
    |
    | Solo se aplica en producción. 31536000 equivale a 1 año.
    |
    */

    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),

];
