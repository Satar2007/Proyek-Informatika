# JIMNY Coffee deployment readiness

Status: **local validation complete; production acceptance pending**. This runbook records the scope of the Dika deployment hardening work. It is not a production deployment approval or a security certification.

## Validated baseline

- Application source baseline: merged PR #52 (`4f4563c5020959161562b26871dced56c09975dd`). Main CI run 46322111113 reported successful Laravel and Python ML jobs.
- Local runtime observed: PHP 8.5.11, MySQL 8.0.30, Node.js 26.10.0. Runtime versions are observations, not security endorsements.
- Local debug disabled; session encryption and HttpOnly enabled, SameSite=Lax. Testing uses isolated database credentials, array session/cache/mail and sync queue. Cross-schema SELECT was denied for the tested application accounts; no global grant or grant option was detected in that audit.
- MySQL classic and X protocol listeners changed from wildcard to IPv4 loopback (3306 and 33060). Graceful shutdown, configuration validation and direct restart succeeded. Effective firewall profiles were enabled with inbound Block and outbound Allow during the audit. No firewall rules were changed.
- Prior restore validation covered 58 tables across three isolated restore schemas; temporary restore accounts were locked. See [disaster recovery](disaster-recovery.md).

## Verification results

| Check | Observed result |
| --- | --- |
| Local JavaScript regression on complete archived source | 53/53 passed, no skipped or failed tests |
| Local Python regression | Passed |
| Main CI on validated baseline | Laravel and Python ML jobs passed |
| Synthetic CSP/HSTS scenarios | 4/4 passed; no real TLS or browser acceptance implied |
| Database fingerprints during remediation and prior validation | 19/19 operational and 20/20 testing preserved; final JS run did not recheck database |
| Scoped OSV query | 115 Packagist, 189 npm and 2 PyPI package-version pairs; no matching advisory in queried scope |

Earlier JavaScript failures were missing files in partial source archives; the final full-source run passed without changing application code or test assertions. Local PHPUnit was not rerun against the existing testing schema to avoid destructive test migrations. OSV results are point-in-time, do not cover all installed/transitive Python packages or runtime CVEs, and are not proof of absence of vulnerabilities.

## Production release gates (not validated)

1. Establish a dedicated deployment target, approved HTTPS certificate and trusted proxy configuration; serve only the Laravel `public` directory. Keep debug disabled, secrets outside source control, and verify effective production settings after deployment.
2. Verify real Secure/HttpOnly/SameSite cookies, TLS redirects, HSTS and CSP enforcement in a browser, including POS, authentication and payment flows. Keep CSP report-only until the intended deployment passes acceptance; do not enable production payment credentials in local tests.
3. Confirm root authentication and least privilege, effective firewall rules and remote reachability, and persistence of database bind settings after Laragon/Windows restart. Plan supported MySQL runtime upgrade, complete dependency/runtime advisory coverage, and Ollama live inference verification if enabled.
4. Review pending operational migrations on an isolated staging copy, with tested backup and rollback before approval. Do not run destructive testing or migrations on operational data.
5. Validate encrypted offsite backup, automated backup schedule, and full application recovery; record recovery objectives and owners. Perform end-to-end deployment acceptance with synthetic data before any production release.

## Change control

Local environment files, server configuration, backup contents and detailed private evidence are not committed. This documentation-only change does not deploy the application, alter production settings, or authorize migration. Production release remains blocked until the responsible team verifies the outstanding gates and explicitly approves deployment.
