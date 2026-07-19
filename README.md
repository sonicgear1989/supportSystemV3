# Support Operations

Support Operations is a clean rebuild of the internal Customer → Case → Job Sheet workflow. It is intentionally sized for a two-to-three-person service team: one modular application, one MySQL database, and one database-backed queue worker.

This directory is the only implementation target. `../../old-source-code` is behavioural evidence; `../../new-source-code` is a rejected experiment. No UI or architecture is inherited from either project.

## What is included

- Fixed Admin, Manager, and Engineer roles with policy-based authorization.
- Customer groups, customers, contacts, operational notes, and engineer coverage.
- Explicit case lifecycle, assignment, followers, customer replies, internal notes, and immutable snapshots.
- Job sheets with linked cases, explicit timers, work logs, billing rules, internal acceptance, and cancellation safeguards.
- My Work queues, database/mail notifications, print views, six queued XLSX/PDF reports, and append-only audit history.
- Idempotent legacy import and row-count reconciliation commands.
- Responsive, keyboard-accessible Livewire UI built around the new product direction.

The architectural rules are in [AGENTS.md](AGENTS.md), the system shape is in [docs/architecture/overview.md](docs/architecture/overview.md), and the visual direction is in [docs/product/design-direction.md](docs/product/design-direction.md).

## Runtime

- PHP 8.4 with the extensions required by Laravel, MySQL, DomPDF, and PhpSpreadsheet
- MySQL 8.4
- Node.js 22 LTS and npm
- A web server, one `queue:work` process, and Laravel's scheduler

Redis and a separate frontend service are deliberately not required at this scale.

## Local setup

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

Create the MySQL database and user described in `.env`, then run:

```bash
php artisan migrate
npm run build
composer run dev
```

For a disposable visual demo only:

```bash
php artisan migrate:fresh
php artisan db:seed --class=DemoSeeder
```

Demo sign-in: `admin` / `SupportDemo123!`. Never run `DemoSeeder` in a production environment.

## Quality gates

```bash
composer test
composer analyse
vendor/bin/pint --test
npm run build
composer validate --no-check-publish
```

The same gates run in CI. Tests use isolated SQLite and do not depend on the local development database.

## Legacy cutover

Configure the `LEGACY_DB_*` variables with a read-only database account, then rehearse before the final freeze:

```bash
php artisan legacy:import --dry-run
php artisan legacy:import
php artisan legacy:reconcile
```

The importer is idempotent. In production, a write import additionally requires `--force`. Full deployment, cutover, rollback, worker, backup, and verification steps are in [docs/operations/runbook.md](docs/operations/runbook.md).

## Important boundaries

- Internal acceptance only; there is no customer portal or public acceptance link.
- No attachments or configurable ACL builder in version one.
- All times are stored in UTC and rendered in `APP_DISPLAY_TIMEZONE`.
- Reports remain private and are served only through authorized download routes.
- Business state changes belong in `app/Domain`; Livewire components only orchestrate them.
