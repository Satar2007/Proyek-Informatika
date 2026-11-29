# Disaster recovery and database restore validation

## Scope and measured results

Local validation on 29 November 2026, MySQL 8.0.30, baseline PR #50. This is a logical InnoDB table backup exercise, not a production disaster recovery certification.

| Check | Operational | Testing |
| --- | ---: | ---: |
| Tables restored and validated | 19/19 | 20/20 |
| Foreign key constraints audited | 13 | 15 |
| Business consistency rules | 16/16 | 16/16 |
| Orphan findings / business findings / skipped checks | 0 / 0 / 0 | 0 / 0 / 0 |
| Dump duration | 65 ms | 60 ms |
| Import duration | 474 ms (separate benchmark) | 321 ms |

All 39 tables matched row counts, content fingerprints and effective schema metadata. Four had exact DDL; 35 differed only in redundant explicit charset declarations verified against column metadata. The first operational import completed but its strict DDL validation stopped; its elapsed time was not recorded. It was accepted after diagnostic review and semantic validation, without re-importing. A separate operational benchmark validated 19/19 tables, with 229 ms validation and 703 ms combined import and validation (one trial). These timings exclude provisioning, application recovery and service checks. They are not a production RTO or RPO commitment. The tested source schemas had no triggers, routines or events. Testing was mostly empty apart from migration history. Operational schema had 24 migrations; testing had 27. Do not silently migrate a historical restore to match testing.

## Backup procedure

1. Confirm the source schema, approved maintenance window, application version, database version and environment identity. Quiesce writers and schema changes; check all included tables are InnoDB. Never use the test account for operational data.
2. Use a dedicated least-privilege source account and a compatible MySQL client. Keep credentials out of CLI arguments, shell history, source control and logs. For table-only dumps use `mysqldump --single-transaction --quick --skip-lock-tables --skip-add-locks --skip-add-drop-table --no-tablespaces --set-gtid-purged=OFF --skip-triggers --skip-routines --skip-events --hex-blob` with a single explicitly selected database and secure result file. Verify privileges and client options locally. Do not use `--databases` or `--all-databases` for this exercise.
3. Record table inventory, effective schema, auto-increment, row counts and deterministic content fingerprints before and after the dump. Stop on differences. Verify exit status, dump completion marker and SHA-256. A matching hash alone does not prove recoverability.
4. Back up relevant environment and application encryption key separately under restricted access; capture application release and dependency locks. Never expose secrets in evidence or commit dumps, snapshots, credentials or environment backups. Store encrypted independent copies off the source host, restrict access, test availability and establish retention/rotation with the responsible owner. Local ACLs alone are not encryption or offsite protection.
5. Inventory triggers, routines, events, accounts/grants, uploads, external integrations and other state separately. A table-only backup does not include these. Choose an additional authorized recovery procedure if needed.

## Isolated restore drill

1. Verify the trusted backup manifest and provenance. Inspect SQL for database directives, unsafe statements and unsupported objects. Text screening alone is not an isolation boundary.
2. Provision a fresh empty restore schema with matching charset/collation and a separate local account using an authorized administrator. Grant only required schema-specific privileges (SELECT, INSERT, CREATE, ALTER, INDEX, REFERENCES for the tested dump); escape wildcard characters in schema grants. Verify exact grants, no active roles or grant option, and denied access to every source and other restore schema. Never import as root. Never target an existing operational or testing schema.
3. Import the verified dump with the restricted account into the explicitly chosen empty schema. Disable local infile and interactive client commands where supported; do not force continuation on errors. Preserve private logs, remove temporary credential files, and measure elapsed time. Stop on any failure: MySQL DDL may have committed partially. Do not retry into a nonempty target or drop anything without separate approval.
4. Compare table inventory, counts and sorted row fingerprints to the source snapshot. Compare effective column/table metadata, indexes, keys, references and auto-increment. Require exact DDL except narrowly proven redundant charset spelling; do not discard unexplained differences. Check all foreign keys and relevant business rules. Missing columns or skipped checks require review. Preserve original evidence and record the acceptance decision.
5. Keep the application disconnected from drill schemas. Lock temporary restore accounts after verification, check there are no active sessions and confirm login denial. Retain the restore schemas only as long as authorized; do not delete or unlock automatically. This drill retains three schemas and locks their three temporary accounts. Source accounts and data are unchanged. The retained databases contain sensitive copies, so access and retention must be reviewed.

## Real incident recovery (requires owner approval)

Isolate the failed service, preserve evidence, determine the last trustworthy recovery point and assess possible compromise. Prepare a clean compatible host and a new isolated database, restore and validate using the drill above. Restore the matching application release, protected encryption key and necessary external state through approved channels. Review schema migrations and rehearse any necessary upgrades on a separate clone first. In an isolated staging environment check authentication, roles, transactions, payments, stock, logs and external services with safe test credentials. Do not replay real payments, jobs or webhooks during validation; invalidate restored sessions, review queued work and rotate compromised credentials under an approved incident plan. The responsible owner must approve cutover and rollback, reconcile data written since the backup, and confirm service health. Preserve the former database and recovery evidence until approved retention/disposal. Do not treat the drill as authorization to change production configuration.

## Open operational decisions

Define backup frequency, retention, independent encrypted storage, restore drill cadence, ownership and target RPO/RTO before deployment. No scheduled backup, offsite recovery, full application recovery, live gateway recovery or production failover was proven by this exercise. Post-merge CI and deployment readiness require separate evidence.
