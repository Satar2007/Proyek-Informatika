# Distribution Release Candidate

**Base:** R17 / PR #60. Proposed version: v3.1.0-distribution-rc.1 (verify tags first).

## Added
- Interactive fresh-install command: dedicated empty MySQL database and distinct Admin/Owner/Kasir accounts.
- Native Windows and Linux setup wrappers; dependency install and Vite build from lockfiles.
- Docker Compose baseline with PHP-FPM, Nginx, private MySQL, persisted storage, and opt-in queue/scheduler.
- Environment-controlled business branding and receipt identity, plus PHP Ollama URL and model settings.
- Clean-install CI for Linux native and Docker, JavaScript regression and release checklist.

## Changed
- Safer example environment defaults, distribution-specific ignore rules and installation documentation.
- Existing R17 payment safety behavior retained; no migration of existing business data in this package.

## Verification before public release
Fill in actual CI links, clean Windows installation evidence, secret/history and asset rights review, selected license, final tag and checksums. This candidate is not an assertion of production capacity, TLS, payment gateway or live operational readiness.
