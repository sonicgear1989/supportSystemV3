# Backup and restore verification checklist

Record one row of evidence for every rehearsal. Never include secret values in the record.

## Backup set

- [ ] MySQL snapshot/backup identifier and UTC completion time recorded.
- [ ] `storage/app/private` snapshot identifier recorded at the same recovery point.
- [ ] Encryption-at-rest and off-host retention confirmed.
- [ ] Backup job reported success and expected byte/row counts.

## Isolated restore

- [ ] Restore target is isolated from production mail, DNS and queue workers.
- [ ] Database restored without errors; application DB account has only required privileges.
- [ ] Private report files restored with ownership restricted to the application account.
- [ ] Release matching the backup schema deployed and `php artisan migrate:status` reviewed.
- [ ] `/ready` returns 200 after scheduler and queue heartbeats run.

## Data and workflow proof

- [ ] User, customer, contact, coverage, case, activity, follower, job, link and time-log counts recorded.
- [ ] Representative open, waiting, complete and closed cases opened.
- [ ] Representative active, pending-acceptance, accepted and cancelled jobs opened.
- [ ] One retained report downloaded and its file type/content checked.
- [ ] One new report queued, generated, downloaded and audited.
- [ ] Sign-in and one non-destructive workflow change completed.

## Evidence and closure

- [ ] Recovery point, restore start/end, RPO/RTO result and reviewer recorded.
- [ ] Deviations have owners and due dates.
- [ ] Temporary credentials, restored files and test database securely removed after approval.
