<?php

return [
    // Report-only is diagnostic; no remote report collector is configured.
    'csp_report_only' => env('JIMNY_CSP_REPORT_ONLY', true),

    // Opt in only after browser and external-service compatibility are verified.
    // Takes precedence over report-only; false preserves the previous behaviour.
    'csp_enforce' => env('JIMNY_CSP_ENFORCE', false),

    // Requires production and a secure request, in addition to explicit opt-in.
    'hsts_enabled' => env('JIMNY_HSTS_ENABLED', false),
];
