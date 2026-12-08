# 03 — Database and application architecture

## 1. Stack and deployment

A single Laravel monolith with Blade, Livewire, Tailwind CSS, Alpine.js, PHP, Vite and relational persistence. Use currently supported mutually compatible releases that run on the actual target environment; pin Composer/npm lockfiles. SQLite for local development and fast tests; MySQL for production and integration tests. Ubuntu + Nginx + PHP-FPM recommended for the internal VM. No microservices, Redis, external queue, separate API, SPA or container orchestration required. Use Laravel scheduler through cron, database notifications and private local disk. Enable HTTPS using the organization's trusted certificate and restrict access to internal network/VPN as authorized.

```mermaid
flowchart LR
  A[Reception / admin browser] --> H[Internal HTTPS / Nginx]
  B[Staff desktop / mobile browser] --> H
  H --> L[Laravel + Livewire]
  C[System cron every minute] --> L
  L --> D[(MySQL production)]
  L --> F[(Private photos / branding)]
  D --> K[Protected backups]
  F --> K
```

Suggested production path `/var/www/kyamch-tms`; use actual authorized host, service user and configuration. Store UTC; display Asia/Dhaka. Do not change system timezone or credentials without authorization.

## 2. Schema conventions

Use Laravel migrations, `BIGINT` IDs (SQLite equivalent), matching foreign-key types, UTC timestamps, bounded strings and `TEXT` for longer content, booleans with explicit defaults, portable application enums (string values + validation; DB checks where supported). All business foreign keys restrict destructive deletion. Users, master data and schedules are deactivated/disabled, not hard-deleted. IDs listed below refer to existing related rows. `?` = nullable. Unmarked fields are required unless a default is provided. Every application table includes `created_at`, `updated_at` unless immutable event rows explicitly use only `created_at`. Use standard Laravel `users` and database `notifications` compatible structures. Framework support tables (sessions/cache/password reset) as required are not domain tables.

## 3. Domain tables (13)

### 3.1 `users`
`id`, `name` varchar(150), `email` varchar(190) unique (normalize lowercase), `password` hashed, `role` varchar(20) (`admin`, `assigner`, `staff`), `is_active` bool default true, `remember_token`?, `theme`? (`light`, `dark`, `system`), timestamps. Optional `email_verified_at` from framework but no public verification/signup flow. Admin provisions accounts; use secure password reset through admin, force password change on first login/reset (`must_change_password` bool). Ensure role/status checks on every request, including Livewire actions and attachment routes. No default shared production passwords. Minimum eight characters, any composition, validated consistently for all password-setting paths; use secure hashing and do not truncate passwords.

### 3.2 `departments`
`id`, `name` varchar(150) unique, `is_active` bool default true, timestamps. Seed only examples in test/dev; admin imports or enters real names.

### 3.3 `task_categories`
`id`, `name` varchar(100) unique, `is_active` bool default true, timestamps. Seed four initial categories, idempotently. Renaming a master affects display of linked tasks; event snapshots preserve old labels where needed. Inactive masters remain readable historically and cannot be selected for new work.

### 3.4 `tasks`
- `id` PK, `task_no` varchar(40) unique; `creation_token` UUID string? unique (manual form idempotency; scheduled tasks null); `creation_payload_hash` varchar(64)? (retry validation).
- `category_id` FK, `department_id` FK.
- `requester_name` varchar(150)?, `requester_contact` varchar(50)?, `request_source` varchar(20): `phone`, `form`, `internal`.
- `title` varchar(200), `description` text, `status` varchar(20), `lock_version` unsigned integer default 0.
- `created_by` FK users, `assigned_by` FK users (responsible owner, even when Open).
- `schedule_id` FK task_schedules?, `scheduled_for` UTC datetime? (both null or both set).
- `resolved_by` FK users?, `resolved_at` datetime?, `completed_by` FK users?, `completed_at` datetime?.
- timestamps. Add unique `(schedule_id, scheduled_for)`; indexes `(status, created_at)`, `(assigned_by, status)`, `(department_id, created_at)`, `(category_id, created_at)`, `completed_at`. Index foreign keys as needed.

Task number generation: use immutable numeric PK, local creation date and configured prefix to create e.g. `TSK-261207-000001` (sequence is global PK padded to at least six digits, not reset daily; may grow). In one transaction insert with a unique temporary UUID-based task number (e.g. `TMP-` + UUID), then replace with final number before commit. This avoids race-prone `MAX()+1` and extra sequence table. No committed temporary task numbers. Prefix 2–10 uppercase alphanumeric characters; prefix changes affect future tasks only. Never infer business metrics from number or sequence gaps.

### 3.5 `task_assignments`
`id`, `task_id` FK, `user_id` FK, `assigned_by` FK users, `assigned_at` UTC datetime, `removed_by` FK users?, `removed_at` datetime?, `active_marker` smallint? (1 for active period, NULL for historical), timestamps. Unique `(task_id, user_id, active_marker)` allows multiple historical rows with null markers in SQLite/MySQL, only one active period. Check marker/removal consistency. Index `(user_id, active_marker, task_id)` and `(task_id, active_marker)`. All active user roles are eligible. For self-claim, membership assigned_by is the claimant; task-level assigned_by remains the responsible owner. A membership may remain active after task completion; active user status is separately checked. Assignments are append-only periods except removal fields.

### 3.6 `task_comments`
`id`, `task_id` FK, `user_id` FK, `kind` varchar(20) (`comment`, `resolution`, `verification`, `return`, `reopen`, `cancellation`), `body` text, `created_at` only. Index `(task_id, created_at, id)`. Ordinary comments 1–10,000 chars; mandatory action notes follow workflow rules. No HTML interpretation. Timeline references comment ID to avoid displaying same comment twice.

### 3.7 `task_attachments`
`id`, `task_id` FK, `uploaded_by` FK users, `disk` varchar(30), `path` varchar(500) unique, `original_name` varchar(255), `mime_type` varchar(100), `size_bytes` bigint, `sha256` char(64) (integrity manifest), `created_at` only. Index `(task_id, created_at)`. Store actual bytes privately; original name is display metadata, not filesystem path. Optional note belongs in comment rather than a second comment subsystem.

### 3.8 `task_activities`
`id`, `task_id` FK, `actor_id` FK users? (null for scheduler), `event_type` varchar(50), `from_status` varchar(20)?, `to_status` varchar(20)?, `metadata` JSON/TEXT (structured event payload), `created_at` only. Index `(task_id, created_at, id)`. Event types include created, task_claimed, assignment_added, assignment_removed, details_updated, comment_added, attachment_added, started, resolved, returned, completed, reopened, cancelled, reassignment_requested/approved/rejected/withdrawn, ownership_transferred, schedule_generated. Store referenced IDs, affected names and old/new state as needed; do not duplicate full photo bytes or expose private paths. Comments and attachments render from referenced records. Immutable history; scheduler uses system actor plus schedule owner context.

### 3.9 `reassignment_requests`
`id`, `task_id` FK, `requested_by` FK users, `reason` text, `status` varchar(20): `pending`, `approved`, `rejected`, `withdrawn`; `pending_marker` smallint? (1 only pending, otherwise null), `decided_by` FK users? (system withdrawal may be null), `decided_at` datetime?, `decision_note` text?, timestamps. Unique `(task_id, requested_by, pending_marker)`, indexes `(task_id, status)`, `(requested_by, status)`. Match pending marker to state and audit all decisions. Replacement member IDs recorded in activity metadata and actual membership rows, no redundant junction table.

### 3.10 `task_schedules`
`id`, `owner_id` FK users, `created_by` FK users, `category_id`, `department_id`, `title` varchar(200), `description` text, `frequency` varchar(10): once/daily/weekly/monthly, `first_run_at` UTC datetime, `end_date` local date?, `next_run_at` UTC datetime?, `last_run_at` UTC datetime? (last successfully generated intended occurrence), `state` varchar(15): enabled/paused/finished/disabled, `last_error` text?, `last_error_at` datetime?, `lock_version` integer default 0, timestamps. Index `(state, next_run_at)`, `(owner_id, state)`. Original first run defines weekday/monthly day/time; edits to first run change anchor prospectively. For paused, finished and disabled, next_run_at may be null; resume computes from anchor. Store schedule change history in `change_history` JSON array on schedule, append bounded-size entries per change (actor, action, old/new values, timestamp) under lock; do not truncate automatically. This avoids adding an additional domain table for low-volume schedule configuration history. Do not put passwords or photos in history.

### 3.11 `task_schedule_assignments`
`id`, `schedule_id` FK, `user_id` FK, timestamps. Unique `(schedule_id, user_id)`. Current template membership only; prior changes in schedule change_history; generated task assignments never altered by template edits. Require at least one active user of any role when enabled; validate entire staff list at generation.

### 3.12 `notifications`
Use standard Laravel database notifications: UUID primary key, `type`, polymorphic notifiable type/id (users only), `data` JSON/TEXT, `read_at`?, timestamps. Index recipient/read status as appropriate. Use stable action/event identifiers in data for traceability and prevent duplicate sends by transactional state guards. Store generic message + target identifiers; reauthorize target and redact inaccessible detail on read.

### 3.13 `settings`
`id`, `key` varchar(100) unique, `value` JSON/TEXT, `updated_by` FK users?, timestamps. Typed allowlist for organization name, logo private path, address, footer, app name, task prefix, upload MB limit and default theme. Use separate authorized branding-serving route; no arbitrary setting keys or executable templates. No secrets here; use environment config. Maintain cache invalidation on update.

## 4. ERD

```mermaid
erDiagram
  USERS ||--o{ TASKS : creates
  USERS ||--o{ TASKS : owns
  USERS o|--o{ TASKS : resolves
  USERS o|--o{ TASKS : completes
  DEPARTMENTS ||--o{ TASKS : categorizes_department
  TASK_CATEGORIES ||--o{ TASKS : categorizes
  TASKS ||--o{ TASK_ASSIGNMENTS : has
  USERS ||--o{ TASK_ASSIGNMENTS : member
  TASKS ||--o{ TASK_COMMENTS : has
  USERS ||--o{ TASK_COMMENTS : writes
  TASKS ||--o{ TASK_ATTACHMENTS : has
  USERS ||--o{ TASK_ATTACHMENTS : uploads
  TASKS ||--o{ TASK_ACTIVITIES : records
  USERS o|--o{ TASK_ACTIVITIES : acts
  TASKS ||--o{ REASSIGNMENT_REQUESTS : receives
  USERS ||--o{ REASSIGNMENT_REQUESTS : requests
  USERS o|--o{ REASSIGNMENT_REQUESTS : decides
  USERS ||--o{ TASK_SCHEDULES : owns
  USERS ||--o{ TASK_SCHEDULES : creates
  DEPARTMENTS ||--o{ TASK_SCHEDULES : department
  TASK_CATEGORIES ||--o{ TASK_SCHEDULES : category
  TASK_SCHEDULES o|--o{ TASKS : generates
  TASK_SCHEDULES ||--o{ TASK_SCHEDULE_ASSIGNMENTS : templates
  USERS ||--o{ TASK_SCHEDULE_ASSIGNMENTS : member
  USERS ||--o{ NOTIFICATIONS : receives
  USERS o|--o{ SETTINGS : updates
```

Diagram shows logical principal relations; exact FK fields, secondary actors and unique constraints are specified in section 3. Create tables in dependency order (users/masters, schedules, tasks, children and infrastructure). Roll back safely in reverse order. Add no destructive production seed/reset commands.

## 5. Source organization

```text
app/
  Models/                     Eloquent domain models
  Enums/                      TaskStatus, Role, ScheduleFrequency, etc.
  Policies/                   Task, Schedule, Attachment, User policies
  Services/                   TaskService, AssignmentService,
                              ReassignmentService, ScheduleService,
                              AttachmentService, ReportQueryService
  Livewire/                   Dashboard, Tasks, TaskQueue, MyTasks, Schedules,
                              Reports, Admin, Notifications
  Http/Controllers/           Authorized attachment and export streaming
  Console/Commands/           GenerateScheduledTasks, CreateAdmin,
                              CleanupOrphanAttachments
resources/views/              Blade layouts and component views
routes/                       web.php and scheduler registration
config/                       application configuration
storage/app/private/          task files and organization assets
database/                    migrations, factories, safe seeders
tests/                       feature, unit, integration tests
docs/                        this specification and decision notes
```

Use thin Livewire components/controllers delegating business mutations to services; policies protect routes/actions and services enforce invariants. Prefer Eloquent/query builder over custom repository abstraction. Shared query scopes ensure reports, exports and detail pages have identical authorization. Use transactions, deterministic lock order (task/schedule then affected rows; for account deactivation use a consistent documented strategy with retries), and unique constraints. Test scheduler/assignment races and account eligibility at mutation boundaries. Derive queue from tasks.status=open plus NOT EXISTS current task_assignments (active_marker=1); index existing status and membership fields. No separate queue table. Claim uses the same transaction/locking protocol as management assignment, conditionally changes status, inserts claimant membership, records task_claimed and notifies owner. Prevent competing claims, assignments and cancellation from violating invariants. Do not use role=staff as an assignment eligibility filter. No location table, foreign key or detail field.

## 6. Migration and portability

Keep stable IDs/task numbers, timestamps, membership periods, comments, statuses, schedule references and attachment checksums. Provide README data dictionary and documented export procedure: database dump plus private-file manifest/archive, with access controls. Do not implement future ticketing schema or integration now. No retention purge before authorized policy is supplied. Use off-host protected backups and verify restoration of matching DB/files before go-live.
