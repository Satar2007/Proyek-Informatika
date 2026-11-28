<?php

return [
    // Report-only is diagnostic; no remote report collector is configured.
    'csp_report_only' => env('JIMNY_CSP_REPORT_ONLY', true),

    // Requires production and a secure request, in addition to explicit opt-in.
    'hsts_enabled' => env('JIMNY_HSTS_ENABLED', false),
];
