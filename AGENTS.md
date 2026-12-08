# KYAMCH TMS — Agent instructions

Build a lightweight, production-ready internal task management web application for Khwaja Yunus Ali Medical College & Hospital (KYAMCH). This is a temporary work register before a permanent support ticketing system, not a ticketing platform.

## Read before writing code

1. `docs/01_PRODUCT_SPEC.md` — scope, roles, screens and functional requirements.
2. `docs/02_WORKFLOW_AND_RULES.md` — authoritative state transitions, assignments, schedule rules and security.
3. `docs/03_DATABASE_AND_ARCHITECTURE.md` — schema, ERD, service boundaries and deployment design.
4. `docs/04_IMPLEMENTATION_PLAN.md` — implementation sequence and delivery requirements.
5. `docs/05_ACCEPTANCE_TESTS.md` — release gate and manual verification scenarios.

If documents appear inconsistent, the explicit workflow rules in 02 govern behavior, and the data constraints in 03 govern persistence. Do not silently extend scope. Record any necessary design deviation in `docs/DECISIONS.md` with its reason and impact. The docs describe a new application, not an audited existing repository.

## Non-negotiable requirements

- Laravel, Livewire, Blade, Tailwind CSS and Alpine.js; SQLite for development, MySQL for production. Select mutually compatible supported stable versions, verify requirements against the actual environment, pin dependency versions and commit lockfiles. No separate SPA or API unless necessary for the stated scope.
- A task can have multiple active users of any role (admin, assigner, staff), one shared status and a single responsible assigner. Only assigned active members can start/resolve/request reassignment; only responsible assigner/admin can complete. No direct worker reassignment. All roles have My Tasks and Task Queue; any active user may atomically pick an Open task with zero current memberships for self, preserving original owner.
- Remove location entirely (master, fields, schema, UI, reports); retain department. Password minimum 8 characters, no complexity rules; digits-only allowed. Preserve hashing, throttling and secure sessions.
- Enforce roles, task membership and state transitions server-side on every action; do not rely on UI visibility. Default deny. No public signup or complaint portal.
- Schedule generation is idempotent and transactional; one task per occurrence. A failed occurrence is not silently discarded.
- Preserve assignment and activity history; never hard-delete business records through the application. Store photos privately and serve only through authorization checks.
- Use a responsive interface for receptionist desktops and staff phones. Keep navigation and forms minimal. Do not add urgency/priority, SLA, response-time, downtime, escalation, ratings, subtasks, inventory, native mobile app, external messaging or HIS integrations.
- No fake successful actions, placeholder production pages or invented credentials. No destructive commands against an existing database. No secrets in source control. Do not bypass environment or tool permission controls.

## Working method

Inspect the repository and environment first; preserve unrelated existing work. If empty, initialize a clean app. Work in vertical slices, run migrations and tests, and fix failures before proceeding. Use factories and deterministic fixtures for automated tests. Verify the full workflow in a real browser (including a mobile viewport), not solely HTTP requests or screenshots of mockups. Use safe local/test data, and never test against live hospital data without explicit authorization.

Deliver actual code, migrations, tests, setup scripts or documented commands, sample environment configuration, and an accurate README. Implement and verify the defined acceptance criteria. If an operation cannot be performed, state exactly what remains unverified; do not claim completion. Do not stop after generating a plan or an audit report.
