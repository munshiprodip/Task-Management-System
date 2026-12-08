# 04 — Implementation plan and release deliverables

## 1. Execution strategy

Build a complete vertical slice before adding ancillary features. Temporary does not mean insecure or inconsistent. Use the workflow rules and schema as the source of truth. If repository already contains work, inspect and adapt without destructive replacement. Do not generate unnecessary architecture layers or packages. Keep business mutations testable outside UI.

| Phase | Build | Gate |
|---|---|---|
| 0 | Inspect repository, environment, PHP/Node/DB compatibility, git status; select supported dependency versions. | Record actual versions and commands; preserve user changes. |
| 1 | Laravel bootstrap, authentication, roles, active account middleware, admin bootstrap, layout, user and master CRUD. | Login/logout/reset/deactivation, permissions and migrations pass. |
| 2 | Tasks, assignments, common queue and atomic self-claim, task numbering, filters, detail screen, state machine, ownership. | Create -> assign -> start -> resolve -> complete works end-to-end; authorization/concurrency tests pass, including competing claims. |
| 3 | Staff mobile UI, comments, photos, activity timeline, reassignment and verification queues. | Private photo access, multi-member behavior, reassignment and reopen tested. |
| 4 | Schedule CRUD, generator, recurrence, pause/resume, catch-up and notifications. | Freeze-time tests and duplicate-generation race tests pass. |
| 5 | Dashboards, reports, CSV, print view, organization branding and UI polish. | Counts and filters agree; role menus and mobile behavior verified. |
| 6 | Security/functional audit, real browser scenarios, MySQL integration, backup/restore and release docs. | All required acceptance tests pass or explicit blockers documented. |

## 2. Build details

### Phase 0 — Repository readiness

Inspect git status, current files, tooling and existing migrations. If empty, scaffold using supported Laravel and Livewire setup. Use PHP and Node versions required by chosen releases. Do not install globally or change OS/system settings without authorization. Use existing project dependencies when compatible. Maintain `.env.example` without real secrets. Use Git ignore for `.env`, databases, uploads, logs and build dependencies. Create `docs/DECISIONS.md` only for deviations/actual version choices; do not duplicate requirements into more speculative docs.

### Phase 1 — Foundation

Implement standard session authentication (no public registration); admin CLI provisioning `php artisan tms:create-admin` with interactive hidden password, validation, no default credentials. Implement admin account reset with force-change flag and account deactivation guard. Prevent business actions until password changed. Use Laravel hashing and throttling; enforce shared minimum-eight-character policy with no composition restrictions for all password-setting paths. Remove location master and fields entirely. Set explicit application UTC storage and Asia/Dhaka display helpers. Build UI shell, role menus, theme, accessible forms and master records. Safe category seeder only; use test/demo seeders separately and protect against production execution. Run feature tests for permission matrix.

### Phase 2 — Core workflow

Implement schema and Eloquent relationships, policies, task service and transactional assignment logic, version/conflict guards and creation token. Implement single-page create and task detail actions. All active roles are selectable assignees. Implement common queue with limited summaries and transactional self-claim; keep owner unchanged. Test competing claims and direct assignment races. Ensure all lists scoped and paginated. Implement state machine as service methods, not generic status editing. Log events, resolution/verification notes and ownership changes. Build integration tests for duplicate form submits, membership uniqueness and competing state updates.

### Phase 3 — Staff workflow

Implement My Tasks for all roles, responsive task details and actions, comments and private attachments. Validate uploaded image data before persistence, compensate for filesystem writes if database transaction fails. Build verification and reassignment screens. Preserve prior membership periods and notes. Use one unified timeline with chronological order and clear actor attribution. Add action notifications. Use Playwright, browser tool or equivalent real browser automation if available; test mobile viewport and file upload, plus unauthorized direct routes. Do not claim real-device testing unless performed.

### Phase 4 — Scheduling

Build schedule templates and staff selection including admin/assigner/staff. Use small pure recurrence calculator with timezone-aware tests. Implement `tms:generate-scheduled-tasks` and invoke each minute through scheduler; include overlap and idempotency protection. Validate eligible owner/masters/staff; report failures once, retry without skipping. Preserve templates and occurrence history. Test restart catch-up, leap/non-leap month ends, pause/resume, inclusive end dates, future edits, disable and owner transfer. Do not use real system clock in deterministic tests.

### Phase 5 — Reporting and polish

Use aggregate queries and distinct task IDs. Reuse filter builder for lists, counts, exports, print. CSV includes field names, task number, relevant actor names, timestamps formatted in local time, status and assignments as permitted. Prevent formula injection. No public export URL; stream authorized exports. Dashboard queues use current statuses and responsible owner. Use organization settings and official logo upload. Avoid heavy charts and animation; focus on task actions and legibility.

### Phase 6 — Release verification

Run static lint/format checks, complete automated suite, frontend production build, manual browser flows, MySQL migration and concurrency checks. Audit access control, mass assignment, IDOR, CSRF, session handling, input validation, upload paths, formula injection and transaction behavior. Fix defects and rerun affected plus regression tests. Verify DB/file restore into isolated environment, not production. Do not report pass if tests were skipped or failed. Remove only files introduced by this implementation that are genuinely unused; preserve repository/user content.

## 3. Deployment runbook requirements

Agent must produce a README tailored to selected versions and actual commands, including:

- Prerequisites and local setup (PHP extensions including SQLite/MySQL PDO, Composer, supported Node/npm, image processing support), environment setup, application key, migrations, safe seeding, admin creation, frontend build, test commands.
- MySQL production database/user setup with least privilege, Nginx document root pointing at Laravel `public/`, PHP-FPM configuration, limited write permissions on `storage` and `bootstrap/cache`, HTTPS, environment variables, APP_DEBUG=false, session settings, and network/firewall requirements. Never set world-writable permissions.
- Scheduler cron under service account, e.g. `* * * * * cd /var/www/kyamch-tms && /usr/bin/php artisan schedule:run >> /dev/null 2>&1` (use actual PHP path and monitored application logs). `php artisan schedule:list` and a controlled scheduler health check. Do not manually run generator against live data without understanding effect.
- Production deployment order: pre-deployment verified backup, pull approved revision, install locked dependencies, build assets, configure environment, migration review and `php artisan migrate --force` when approved, rebuild caches, check app health and login. Do not use `migrate:fresh` or demo seeds in production. Rollback via reviewed code/database backup strategy, not blind destructive rollback.
- Backup runbook: DB consistent dump, private task images and logo, essential configuration securely stored separately; coordinate writes or snapshot consistency; protect backups and test restore with attachment checksums. Define retention with authorized operator; default suggestion daily backups and periodic off-host copy, not a hardcoded retention purge.
- Operator mini-guide: receptionist task intake, queue picking, all-role worker actions, reassignment, scheduled work, completion, reports, and what to do when schedule fails.

## 4. Required handoff artifacts

- Working source code, migrations, factories, test fixtures, safe seeders, lockfiles and `.env.example`.
- Project README, deployment and backup/restore instructions, brief operator guide (can live in README/docs).
- Automated tests and actual commands/results; record browser tests and MySQL checks, with blockers if not available.
- Any deviations from this baseline, with reason and impact. No fabricated proof or hard-coded demo tasks in production.

## 5. Definition of done

All mandatory features and release tests in 05 implemented and verified. The agent should not stop at mock UI, schema only, plan only or audit findings. No unauthorized production deployment; deliver local/test-ready application and deployment instructions unless deployment has separately been authorized. Future ticketing migration remains outside implementation scope.
