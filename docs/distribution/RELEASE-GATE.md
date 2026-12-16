# Distribution release gate (candidate)

Base: R17 merge `111466c699a9a89199b8ccdc8db72226cdabc662`. Candidate distribution changes must receive fresh CI evidence; no inherited PASS for changed code.

Before publishing:

- [ ] Separate branch, reviewed diff and normal CI (Laravel + Python), JS regression.
- [ ] Fresh Docker workflow passes from checkout: build vendor/npm from lock, initialize fresh database, interactively create roles, login and authorization/CSRF, custom brand. Docker 8.4 compatibility must be proven by this run.
- [ ] Native Windows and Linux installation verified on empty database (manual or CI); no prior `.env`, vendor, build or data reused. Verify rollback/retry refusal and dependency checks.
- [ ] Review tracked source and full Git history for secrets, PII, exports, screenshots and third-party assets; rotate previously exposed secrets. File/path audit is not a full secret scan.
- [ ] Review rights of all contributors and third-party assets; select a license only with owner/contributor authorization. Existing Composer skeleton MIT metadata is not proof of license for entire project.
- [ ] Review README and release notes, verify source archive and checksums. Create a draft release only after required checks, then publish with explicit owner approval. Never upload .env, DB dump, generated model/data, operational logs, or vendor cache.

Suggested release notes: self-hostable installation (native + Docker), configurable business identity, dedicated database and interactive role bootstrap, fresh-clone acceptance workflow. Payment safeguards unchanged from R17. No real production hosting/pilot claim. JSA training and TLS deployment are operator responsibilities. Draft tag suggestion: `v3.1.0-distribution-rc.1` (confirm existing tags before choosing).
