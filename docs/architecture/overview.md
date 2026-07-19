# Architecture overview

## Shape

The application is a Laravel modular monolith. HTTP and Livewire are delivery mechanisms; the domain layer owns workflow. The deployable topology starts deliberately small: one web process, one database-backed queue worker, MySQL 8.4, and scheduled commands. Redis is not required for the initial two-to-three-person deployment.

## Modules

- **Identity**: authentication, fixed roles, policies, profile, active-user controls.
- **Customers**: groups, organisations, contacts/PICs, notes, preferred engineer coverage.
- **Cases**: lifecycle, handler, timeline, customer/internal messages, important entries, followers.
- **Job Sheets**: linked cases, timers, work logs, billing minutes, acceptance/cancellation.
- **Reporting**: six known PDF/XLSX exports generated through queued jobs.
- **Platform**: append-only audit, notifications, legacy migration, health and diagnostics.

Cross-module workflows use application actions and one database transaction. External effects are queued only after commit.

## State machines

Case states: `OP` Open, `AK` Acknowledged, `IP` In Progress, `PS` On Hold, `PC` Pending Customer, `PD` Pending, `CO` Complete, `CL` Closed.

Job states: `D` Active, `P` Pending Acceptance, `CL` Accepted, `CC` Cancelled.

Linking a case records its previous state and moves it to In Progress. Requesting acceptance requires at least one linked case, every linked case in On Hold / Pending Customer / Pending / Complete, at least one completed work log, and no running timer. Acceptance closes only linked Complete cases. Cancellation is allowed only when no cases remain linked.

## Time and billing

Onsite work has a two-hour minimum; remote work has a one-hour minimum. Discounts are integer minutes, require a reason, and are applied before the service minimum and upward half-hour rounding. Actual time is the full elapsed duration between each timer start and stop. These rules are isolated behind billing policy objects so later configuration does not rewrite job workflow.

## Delivery sequence

1. Identity, customers, policies, audit foundation.
2. Case lifecycle and workspace.
3. Job lifecycle, timer, billing, acceptance.
4. My Work, reporting, notifications, printing.
5. Idempotent legacy import, reconciliation, cutover tooling.
