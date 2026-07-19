# Design direction

## Visual thesis

Support Operations is a quiet, exacting operations workspace: warm paper-like surfaces, deep ink typography, hairline structure, and a single cobalt action colour. It should feel closer to a well-edited technical logbook than a generic admin dashboard.

The interface is cardless by default. Use page rhythm, columns, alignment, typography, and separators before bordered containers. Surfaces exist only when they communicate elevation, selection, or a bounded task. Icons are simple strokes; initials are used instead of stock avatars. Status is always written in words and never communicated by colour alone.

## Content thesis

Each page leads with the next operational decision, not vanity metrics.

- **My Work** answers: what needs attention now, what am I timing, which jobs await acceptance, and which followed cases changed?
- **Cases** make ownership, waiting state, customer, age, and latest activity scannable.
- **Case workspace** places the chronological record first and keeps stable context in an inspector.
- **Job workspace** places the live timer and acceptance readiness first, then linked cases, work logs, and billing calculation.
- **Customers** present durable context: contacts, notes, coverage, and work history.
- **Reports** present the six known reports with explicit filters, generation progress, and downloadable output.

Language is direct and operational. Prefer “Assign to me”, “Request acceptance”, and “Waiting for customer” over generic labels such as “Submit” or “Status 5”.

## Interaction thesis

Common work should stay in context. Filters remain visible and persistent. Creating a case or job uses a focused workspace, not a chain of modal dialogs. The case composer makes Customer reply versus Internal note impossible to confuse. Job acceptance is a guided checklist with visible preconditions; the system never silently punches out an active timer.

State transitions show their consequences before confirmation. Destructive or irreversible actions require a reason when the domain needs one. Keyboard focus is visible, Livewire updates announce themselves to assistive technology, and motion is short and functional (roughly 140–200ms) with reduced-motion support.

## Foundations

- Canvas: warm white `#F7F6F2`; primary surface `#FEFDFB`; ink `#18202A`; muted ink `#66717F`; line `#D9DDE2`.
- Accent: cobalt `#2457D6`; use it for primary actions, active navigation, focus, and selected filters.
- Semantic colours are restrained and always paired with text: success `#247A52`, warning `#A35B14`, danger `#B43B3B`.
- Typography: Instrument Sans for interface text and tabular numerals for identifiers, durations, and money.
- Content width: fluid operations canvas with a readable maximum; detail workspaces may use a 2/3 + 1/3 split.
- Minimum target: 44x44px. Base body text: 15–16px. Default radius: 8px; pills only for compact statuses/filters.

## Information architecture

Primary navigation: My Work, Cases, Job Sheets, Customers, Reports, Settings. Settings contains Users, Customer Groups, and Audit Log. Profile and Sign out live in the account menu. A single global New action replaces separate historical “new” navigation entries.

Mobile keeps the same nouns. Tables become structured rows with the identifier and status first; filters use a labelled sheet and preserve their active summary on return.
