# Support Operations engineering contract

This directory is a clean rebuild. Treat `../../old-source-code` as behavioural evidence only and `../../new-source-code` as a rejected experiment. Never import their UI, layout, CSS, JavaScript, or architecture.

## Product boundaries

- This is an internal support operations system for two to three staff members.
- The core workflow is Customer -> Case -> Job Sheet.
- Version one uses internal acceptance only. Do not add customer portal, customer passwords, public acceptance links, attachments, bookmarks, or configurable ACLs.
- Roles are fixed: Admin (`ADM`), Manager (`MNG`), Engineer (`ENG`). Authorization belongs in policies and domain actions.
- Discounts are stored as minutes plus a required reason.

## Architecture

- PHP 8.4, Laravel 13, Livewire 4, Alpine, Tailwind 4, MySQL 8.4.
- Build a modular monolith. Domain behaviour lives under `app/Domain/<Domain>`; Livewire screens orchestrate actions and never contain business rules.
- Models live under `app/Models` and use integer primary keys plus immutable public ULIDs (`public_id`).
- State changes go through explicit transition actions. A transition validates authorization and preconditions, mutates inside a database transaction, records transition history/audit data, and dispatches after-commit work.
- Use policies as the single ability source for routes, navigation, buttons, and actions.
- Avoid repositories over Eloquent, generic service layers, event-sourcing, microservices, and speculative abstractions.
- Persist timestamps in UTC; display them in the configured local timezone.
- Never use `updated_at` as a business timestamp. Use fields such as `closed_at`, `accepted_at`, and `cancelled_at`.

## Database rules

- All business tables use foreign keys and intentional indexes.
- Customer, case, job, note, contact, and user records support soft deletion/archive where appropriate.
- Snapshot customer/contact name, address, email, and phone on cases and jobs so historical documents remain stable.
- Invalid legacy contact email must remain importable; application validation applies to new edits, not raw migration staging.
- Use optimistic `lock_version` columns on cases and jobs.
- Audit entries are append-only.

## UI contract

- Read `docs/product/design-direction.md` before changing UI.
- The visual language is quiet, precise, and operational: warm white canvas, deep ink, one cobalt accent, strong typography, hairline dividers, minimal card chrome.
- Use the project-owned components in `resources/views/components`. Do not introduce an admin template or a second component library.
- Every screen must include purposeful loading, empty, validation/error, disabled, and destructive-confirmation states.
- The desktop shell must collapse cleanly to structured mobile rows; interaction targets are at least 44px and WCAG 2.2 AA contrast is required.

## Quality gates

- Add tests for every domain invariant and transition.
- Run `composer test`, `composer analyse`, `vendor/bin/pint --test`, and `npm run build` before handoff.
- Browser-test the critical paths at desktop and mobile widths.
- Do not edit another agent's assigned files unless coordination requires it. Keep migrations domain-scoped and do not edit `routes/web.php` or the shared layout unless explicitly assigned.
