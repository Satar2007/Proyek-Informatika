# CSP enforcement readiness

## Scope and configuration

Default operation remains report-only. `JIMNY_CSP_ENFORCE=false` is the default; `JIMNY_CSP_REPORT_ONLY=true` enables diagnostic policy. Explicit `JIMNY_CSP_ENFORCE=true` takes precedence and emits `Content-Security-Policy`. Setting both flags false disables CSP. Change configuration only in the target environment, rebuild the production Vite bundle when needed, and refresh configuration cache through the normal deployment process. To roll back enforcement, set enforcement false and report-only true, then refresh configuration. Do not add script `unsafe-inline` or `unsafe-eval` to work around violations.

The middleware generates a fresh 32-byte random nonce per request, passes it via a request attribute, and adds it to the script policy. Explicit security headers are preserved. The remaining Midtrans inline script uses the request nonce. The policy retains same-origin scripts and the two Midtrans Snap origins; jsDelivr is no longer permitted. Style `unsafe-inline` is retained for compatibility. Report-only has no remote report collector configured.

Native HTML handlers were migrated to external JavaScript. Named Alpine providers handle UI, modal, stock, POS, attendance, QRIS and Smart Assistant interactions. Alpine CSP 3.15.12 and SweetAlert2 11.26.26 are pinned npm dependencies; SweetAlert2 is bundled locally. Server-side authorization, CSRF and payment validation remain required independently of client-side confirmation.

## Local validation (2026-11-29, PR 49 baseline)

- Full regression: 250 Laravel tests / 1425 assertions, 53 JavaScript tests, 206 Python tests; 509 tests passed. Default report-only, explicit enforcement tests included.
- Browser fixture: 15/15 on Edge with enforced CSP and real Alpine CSP and SweetAlert2; synthetic data and mocked APIs.
- Laravel route and rendered HTML checks: 28 pages across guest, owner, admin and cashier, 5 tests / 20758 assertions. Browser snapshots: 27 pages and 8 interactions, zero reported browser issues; Snap page excluded. Snapshot server used mocked APIs, not a live Laravel backend.
- Loopback HTTP authentication: 4/4 groups with real Laravel enforced response headers, 13 unique HTML nonces, session and CSRF checks; not a browser test of the live server.
- Backend integration regression: 68/68 payment, stock, authorization and JSA tests (339 assertions), plus database safety test; not live payment or model inference.
- Final local audit: 57 Blade files checked; no native inline handler pattern detected; one remaining nonce-bearing inline script. npm and Composer reported zero advisories at audit time.
- Dedicated MySQL test account/database; cross-database access denied. Checked operational row counts unchanged before/after tests; testing data returned to baseline. Counts alone are not a complete data-integrity proof.

## Release gates and limitations

Keep production enforcement disabled until authenticated browser smoke tests against the actual HTTP deployment, Midtrans Snap Sandbox payment lifecycle (including callback, cancel and expiry), and direct JSA/Ollama integration are verified. Confirm configuration, HTTPS, correct asset origin and required external payment origins. Test owner/admin/cashier functionality, inspect browser console and CSP violations, and verify no unexpected requests or data changes. Use sandbox credentials and synthetic test data only. Do not publish secrets, database dumps, logs or backup files. Keep public web root restricted to intended public assets; move local backup files outside it. Local operational schema on the validation laptop still requires a separately planned migration; database backup checksums were verified but restore has not been tested. No deployment or production security certification is implied by this validation.

CI should rerun the existing Laravel, JavaScript and Python test entry points. Browser fixture and temporary HTTP checks were executed locally, not added to CI in this change. Review the PR and CI results before merging.
