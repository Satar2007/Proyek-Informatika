# Local security monitoring

Run from `jimny-coffee` with trusted administrator access:

```powershell
php scripts/security_log_summary.php
```

The summary counts known schema-v1 events in the newest at most 90 matching operational daily log files (up to 64 MiB read budget). It excludes `storage/logs/testing`, `laravel.log`, raw records and all event context. `complete: false` or exit 2 means the result is incomplete (e.g. malformed/partial records, unreadable files, or limits). Zero events does not prove absence of incidents; logging may be unavailable. Review aggregates periodically and investigate repeated authentication failures/lockouts, access denials, invalid signatures, AI failures and guard errors. AI busy is an operational signal, not necessarily an attack.

The independent Monolog sink writes daily JSON records with `SECURITY_LOG_DAYS` default 30 (clamped 1–90 daily files); cleanup occurs on rotation, not on an independent timer. This is not a byte quota, tamper-proof archive or automated alerting service. Restrict the storage directory to trusted application/administrator accounts (verify Windows ACLs and production permissions separately), monitor available disk space and archive only according to policy. Do not publish logs or copy them into Git. Pseudonymous IP hashes and internal actor IDs still require access controls. Logging failures emit a fixed error to the PHP error log and do not alter security decisions. Existing Laravel exception logs are separate and may require independent privacy review. No real payment payloads or raw prompts should be shared during investigation.
