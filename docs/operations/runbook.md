# Operations runbook

## Deployment shape

Run one release of the Laravel application behind HTTPS with:

- MySQL 8.4 with automated backups and UTC server time;
- one web process pool;
- one queue worker using the database queue;
- one scheduler invocation every minute;
- persistent `storage/app/private` for generated reports.

This is enough for the expected two-to-three-person workload. Add Redis or horizontally scaled workers only after measurement shows a real need.

## Required environment

Start from `.env.example`. The production review must confirm every item below before traffic is enabled:

- `APP_ENV=production`, `APP_DEBUG=false`, a generated `APP_KEY`, and a canonical `https://` `APP_URL`;
- `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, and the intended session domain/path;
- explicit `TRUSTED_PROXIES` CIDRs for the real reverse proxies only (never `*` on an internet-facing host);
- production MySQL credentials, production mail transport, and a non-default `MAIL_FROM_ADDRESS`;
- reviewed `LOGIN_SECURITY_*` thresholds. The defaults alert active Admin users on the third failed sign-in from one IP within 15 minutes, block on the fifth failure, and retain the block for 24 hours;
- `REPORT_DISK` points to private, non-web-served storage. The bundled `local` disk uses `storage/app/private` and must not be exposed by Nginx, a storage symlink, or temporary-file routes;
- `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, and `CACHE_LIMITER=file` for the documented single-host topology, unless the deployment design deliberately replaces them.

The `LEGACY_DB_*` account must have `SELECT` only. Remove or rotate those credentials after cutover.

## Release procedure

1. Confirm the database backup and recovery point.
2. Put the current application into maintenance mode if the migration is not backward compatible: `php artisan down --retry=60`.
3. Install locked backend dependencies: `composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader`.
4. Install locked frontend dependencies and compile assets: `npm ci && npm run build`.
5. Apply forward migrations: `php artisan migrate --force`.
6. Rebuild runtime caches: `php artisan optimize`.
7. Restart long-running workers: `php artisan queue:restart`.
8. Return traffic: `php artisan up`.
9. Verify `/up` (process liveness) and `/ready` (database, private storage, scheduler and queue), sign-in, one representative customer/case/job, a print view, and a queued report download.

Before enabling traffic, verify login-security delivery with the production mail transport: trigger three controlled failed sign-ins from a reserved test IP, confirm that each active Admin receives the database and email notification, then release the test IP from **Settings → Login Security**. Because the notification is queued, a configured mail transport without a running worker is not sufficient.

A queue supervisor should run:

```bash
php artisan queue:work --sleep=1 --tries=3 --timeout=120 --max-time=3600
```

The host scheduler should invoke this every minute:

```bash
php artisan schedule:run
```

Reference host configurations are provided in `docs/operations/supervisor.conf.example`, `docs/operations/nginx.conf.example`, and the `support-operations-scheduler.{service,timer}.example` systemd units. Replace paths, hostnames and PHP-FPM sockets for the target host. Keep `/ready` on the load-balancer health path; do not use `/up` for traffic readiness. A cron alternative is `* * * * * cd /var/www/support-operations && /usr/bin/php artisan schedule:run >> /dev/null 2>&1` under the application account.

The scheduler records its heartbeat and enqueues a worker heartbeat every minute. `/ready` returns HTTP 503 when either heartbeat is more than three minutes old, or when the database/private report disk cannot be used. After a release, allow one scheduler/worker cycle before adding an instance to service.

## Cutover rehearsal

Use a fresh target database restored from a recent legacy snapshot.

1. Run `php artisan migrate --force`.
2. Run `php artisan legacy:import --dry-run` and resolve missing-table or mapping warnings.
3. Run `php artisan legacy:import --force`.
4. Run `php artisan legacy:reconcile`; every tracked dataset must report `OK`.
5. Compare representative open, waiting, complete, and closed cases.
6. Compare an active job, an accepted job, work-log minutes, discounts, and both print formats.
7. Generate and compare all six reports for a known period.
8. Sign in with a migrated account and confirm its legacy password is upgraded on first successful login.

Record the rehearsal duration and warnings so the production freeze window is evidence-based.

## Final cutover

1. Announce the write freeze and prevent new writes in the legacy system.
2. Take a final legacy backup and record the snapshot timestamp.
3. Run the idempotent final import: `php artisan legacy:import --force`.
4. Run `php artisan legacy:reconcile` and the representative checks above.
5. Start the queue worker and scheduler, then switch users to the new URL.
6. Keep the legacy system read-only through the agreed observation period.

Do not cut over with unresolved reconciliation mismatches. Import warnings are retained in `legacy_import_runs` for review.

## Rollback

If application verification fails before users resume work, route users back to the read-only legacy service, stop the new queue worker, and preserve the new database for diagnosis. If users have already written data in the new system, do not silently reopen legacy writes: decide explicitly which system is authoritative and reconcile the delta first.

Application code can be rolled back to the previous release when its schema remains compatible. Database rollback uses the pre-release backup; never rely on destructive down-migrations as a production recovery plan.

## Backup and restore proof

Back up the MySQL database and `storage/app/private` as one documented recovery set. At least monthly, restore into an isolated environment, run `php artisan migrate:status`, `php artisan legacy:reconcile` during cutover periods, open representative records, and download a retained report. Record the backup identifier, restore duration, integrity checks and reviewer using `docs/operations/backup-restore-checklist.md`. A successful backup job without a tested restore is not release evidence.

## Routine operations

- Monitor failed jobs: `php artisan queue:failed`.
- Retry an understood transient failure: `php artisan queue:retry <id>`.
- The scheduler prunes expired report files daily after their 30-day private-storage retention while preserving export history.
- The scheduler marks queued/processing report exports failed when they remain unfinished past `REPORT_STALE_AFTER_MINUTES` (minimum five minutes), freeing per-user export capacity and recording an audit event. Investigate worker health before retrying repeated failures.
- Test database and private-file backups by restoring them, not only by checking backup-job success.
- Review the append-only audit log after user, role, billing, acceptance, or cancellation changes.
- Rotate application, database, legacy, and mail secrets without committing `.env`.
- Alert when `/ready` is non-200 for two consecutive probes, failed queue jobs are present, or report exports remain queued/processing beyond five minutes.
