# KYAMCH Task Management System (`kyamch-tms`)

An internal, lightweight task management register and live departmental operations monitor built for **Khwaja Yunus Ali Medical College & Hospital (KYAMCH)**, Enayetpur, Sirajganj.

> **Scope Note:** This application is a focused, temporary internal work register prior to a permanent support ticketing platform. It intentionally excludes urgency/priority tiers, SLA/response-time/downtime calculations, automatic escalations, multi-level approval chains, subtasks, and external HIS/Oracle integrations.

---

## Table of Contents

1. [Overview & Objectives](#1-overview--objectives)
2. [Technology Stack & Verified Versions](#2-technology-stack--verified-versions)
3. [Application Architecture](#3-application-architecture)
4. [Roles & Permission Matrix](#4-roles--permission-matrix)
5. [Core Workflows & Features](#5-core-workflows--features)
   - [Task Creation & Multi-User Assignment](#task-creation--multi-user-assignment)
   - [Common Task Queue & Self-Claim](#common-task-queue--self-claim)
   - [Task Status Lifecycle](#task-status-lifecycle)
   - [Comments & Private Photo Attachments](#comments--private-photo-attachments)
   - [Reassignment Workflow](#reassignment-workflow)
   - [Scheduled & Recurring Tasks](#scheduled-and-recurring-tasks)
   - [Verification, Reopening, Notifications & Reports](#verification-reopening-notifications--reports)
   - [UI/UX & Searchable Select Components](#uiux--searchable-select-components)
6. [Live Department Operations Command Center (Smart TV)](#6-live-department-operations-command-center-smart-tv)
7. [Local Development Setup (Windows)](#7-local-development-setup-windows)
8. [Database & Environment Configuration](#8-database--environment-configuration)
9. [Scheduler & Cron Setup](#9-scheduler--cron-setup)
10. [Ubuntu Production Deployment](#10-ubuntu-production-deployment)
11. [Application Update Procedure](#11-application-update-procedure)
12. [Backup & Restoration Runbook](#12-backup--restoration-runbook)
13. [Security Considerations](#13-security-considerations)
14. [Troubleshooting](#14-troubleshooting)

---

## 1. Overview & Objectives

Receptionists record work requests received by phone or physical complaint forms, assign one or more active users (of any role) or leave them in the Common Task Queue, and track work through resolution and verification. Any active user can pick unassigned `Open` tasks, update progress, post comments and private photos, request reassignment, and mark work resolved. Responsible assigners and administrators verify and close completed work, manage recurring schedules, and monitor hospital-wide operations via reports and a dedicated Smart TV Operations Command Center.

- **Timezone:** Stored in `UTC`; displayed in `Asia/Dhaka` (`UTC+06:00`).
- **No Public Portal:** Internal authenticated access only (no public registration).
- **No Hard Deletes:** Users, departments, categories, and schedules are deactivated/disabled rather than deleted to preserve audit history for future migration.

---

## 2. Technology Stack & Verified Versions

| Layer | Technology / Package | Version |
|---|---|---|
| Backend Runtime | PHP | `8.2.33` (`^8.2`) |
| Framework | Laravel Framework | `v11.57.2` (`^11.0`) |
| Reactive UI | Livewire (with bundled Alpine.js) | `v3.5.0` |
| Styling | Tailwind CSS + `@tailwindcss/forms` | `^3.4.19` / `^0.5.11` |
| Asset Bundler | Vite + `laravel-vite-plugin` | `^5.0` (`5.4.21`) |
| Node.js / npm | Node.js / npm | `v26.7.0` / `11.19.0` |
| Code Style & Testing | Laravel Pint / PHPUnit | `^1.13` / `^10.5` |
| Database | SQLite (dev/test) / MySQL 8+ (production) | PDO SQLite / PDO MySQL |

---

## 3. Application Architecture

```mermaid
flowchart LR
  A[Reception / Admin Browser] --> H[Internal HTTPS / Nginx]
  B[Assigned User Desktop / Mobile] --> H
  TV[Smart TV Display Browser] -->|Read-Only Display Token| H
  H --> L[Laravel 11 + Livewire 3]
  C[System Cron Every Minute] -->|tms:generate-scheduled-tasks| L
  L --> D[(SQLite Dev / MySQL Prod)]
  L --> F[(Private Disk: storage/app/private)]
  D --> K[Protected Backups]
  F --> K
```

- **Thin Livewire Components & Controllers:** Delegate transactional mutations to domain services (`TaskService`, `ReassignmentService`, `ScheduleService`, `UserService`, `AttachmentService`, `SettingService`, `ReportQueryService`, `MonitorQueryService`).
- **Authorization:** Enforced server-side via policies (`TaskPolicy`, `TaskAttachmentPolicy`, `TaskSchedulePolicy`, `UserPolicy`) and middleware (`EnsureUserIsActive`, `EnsurePasswordChanged`, `EnsureRole`, `EnsureValidMonitorToken`).
- **13 Domain Tables:** `users`, `departments`, `task_categories`, `settings`, `notifications`, `task_schedules`, `task_schedule_assignments`, `tasks`, `task_assignments`, `task_comments`, `task_attachments`, `task_activities`, `reassignment_requests`.

---

## 4. Roles & Permission Matrix

Every user has one exclusive role: `admin`, `assigner`, `receptionist`, or `staff`. All active users regardless of role can be assigned to tasks/schedules and can pick tasks from the Common Task Queue.

| Action | Admin | Assigner | Receptionist | Staff |
|---|---|---|---|---|
| View all tasks and reports | Yes | Yes | No (`My Created Tasks` only) | No |
| View assigned tasks (`My Tasks`) | Yes (own active) | Yes (own active) | Yes (own active) | Yes (own active) |
| View `Task Queue` & `Pick Task` for self | Yes | Yes | Yes | Yes |
| Be assigned in tasks & schedules | Yes | Yes | Yes | Yes |
| Create task (without assignment) | Yes | Yes | Yes | No |
| Assign users during creation or edit | Yes | Yes | No | No |
| Edit task details / manage assignments | Any eligible | Own or unassigned-owner eligible | No | No |
| Add comment / private photo | Any nonterminal | Any nonterminal | Own active, nonterminal | Own active, nonterminal |
| Start / Resolve / Request Reassignment | Own active assignment | Own active assignment | Own active assignment | Own active assignment |
| Decide reassignment / Complete / Return / Reopen / Cancel | Any eligible | Own or unassigned-owner eligible | No | No |
| Transfer task or schedule ownership | Yes | No | No | No |
| Manage schedules | All | Own | No | No |
| Manage users, departments, categories, settings, TV monitor | Yes | No | No | No |

---

## 5. Core Workflows & Features

### Task Creation & Multi-User Assignment
- Single-page intake form (`/tasks/create`) captures request source (`phone`, `form`, `internal`), optional requester name/contact, category (defaults to active **User Support**), department, title, optional description, optional photos, and — for `admin` and `assigner` roles — optional multi-user assignment (across `admin`, `assigner`, `receptionist`, and `staff`). Receptionists create `Open` tasks directly into the Common Task Queue (`assigned_by = NULL`) until an Assigner or Admin assigns them or claims verification responsibility.
- Uses a per-submission UUID (`creation_token`) and payload hash to make retried submissions idempotent while rejecting token reuse with altered payloads.
- Server-generated immutable task numbers follow `{PREFIX}-{YYMMDD}-{000001}` (e.g., `TSK-261207-000001`).

### Common Task Queue & Self-Assignment
- Available to all active roles at `/task-queue`.
- Displays only `Open` tasks with zero active assignments using a limited summary (`task_no`, `title`, `department`, `category`, `created_at`) — hiding requester contact, descriptions, comments, and photos until claimed.
- **Pick Task** (`TaskService::claimTask`) executes inside a database transaction with row locking and conditional `lock_version` update, assigns only the authenticated user, transitions `Open → Assigned`, preserves the original responsible assigner (`assigned_by`), logs `task_claimed`, and notifies the owner.

### Task Status Lifecycle

```mermaid
stateDiagram-v2
    [*] --> Open: Create without assignees
    [*] --> Assigned: Create with assignees / Scheduled
    Open --> Assigned: Assign users or Pick Task
    Assigned --> Open: Remove all assignees
    Assigned --> InProgress: Assigned user starts
    Assigned --> Resolved: Assigned user resolves directly
    InProgress --> Resolved: Assigned user resolves
    Resolved --> Completed: Owner/Admin verifies
    Resolved --> InProgress: Owner/Admin returns with reason
    Completed --> InProgress: Owner/Admin reopens with reason
    Open --> Cancelled: Owner/Admin cancels
    Assigned --> Cancelled: Owner/Admin cancels
    InProgress --> Cancelled: Owner/Admin cancels
    Resolved --> Cancelled: Owner/Admin cancels
```

- `lock_version` optimistic locking prevents silent lost updates on concurrent edits or state changes.

### Comments & Private Photo Attachments
- Append-only comments and photos on nonterminal tasks (`Open`, `Assigned`, `In Progress`, `Resolved`).
- Photos (JPG, PNG, WebP, up to 5 per upload, configurable 1–10 MB, max 24 MP) are validated by content MIME (`finfo`) and `getimagesize()`, re-encoded via PHP GD to strip EXIF metadata while preserving orientation, hashed (`sha256`), and stored privately under `storage/app/private/tasks/{task_id}/`.
- Served exclusively through `TaskAttachmentController` (`/attachments/{attachment}` and `/attachments/{attachment}/download`) after `TaskAttachmentPolicy::view` checks.
- Orphan cleanup command: `php artisan tms:cleanup-orphan-attachments --dry-run`.

### Reassignment Workflow
- Currently assigned active users on `Assigned` or `In Progress` tasks can request reassignment with a mandatory reason (one pending request per user/task).
- Responsible assigner or admin approves (with replacement guard if no other active assignee remains) or declines with a reason atomically.
- Pending requests are automatically withdrawn if the task is resolved, cancelled, or the requester is independently removed.

### Scheduled and Recurring Tasks
- Dedicated schedule manager (`/schedules`) supports `once`, `daily`, `weekly`, and `monthly` (preserving anchor day and clamping to month-end, e.g., Jan 31 → Feb 28/29 → Mar 31) with optional inclusive local end dates.
- States: `enabled`, `paused` (skips occurrences during pause), `finished`, and `disabled` (irreversible).
- `php artisan tms:generate-scheduled-tasks` runs every minute via Laravel Scheduler (`withoutOverlapping`), catches up missed occurrences in bounded batches (default 100), enforces unique `(schedule_id, scheduled_for)`, records validation errors without dropping due occurrences, and notifies once per unchanged error.

### Verification, Reopening, Notifications & Reports
- Dedicated **Verification Queue** (`/queues/verification`) and **Reassignments Queue** (`/queues/reassignments`), scoped by ownership for assigners and global for admins.
- Database notifications with 45-second polling bell (`/notifications`) that reauthorize task/schedule access on open.
- Unified **Reports** (`/reports`) with 9 presets (`all`, `pending`, `resolved`, `completed`, `staff_wise`, `department_wise`, `category_wise`, `scheduled`, `reassignments`), printer-friendly view, and formula-injection-safe Excel-compatible CSV export (`/reports/export`).

### UI/UX & Searchable Select Components
- Art & Craft / editorial visual language with Light Canvas (`#F6F4EE`) and Dark Charcoal (`#161A18`) modes, collapsible sidebar, mobile drawer, and responsive desktop/mobile layouts.
- Reusable Alpine + Livewire `<x-ui.searchable-select>` and `<x-ui.searchable-multi-select>` components replace all native `<select>` elements across the application, supporting keyboard navigation, auto-focused search, removable chips, and `x-teleport="body"` positioning.

---

## 6. Live Department Operations Command Center (Smart TV)

A dedicated, read-only monitoring display (`/monitor/{token}`) designed for departmental monitors and Smart TV browsers without requiring a user login.

- **Access & Security:** Configured under **Administration → TV Monitor** (`/admin/monitor-settings`). Protected by `EnsureValidMonitorToken` (SHA-256 `hash_equals` validation, optional IP/CIDR allowlist, `X-Robots-Tag: noindex, nofollow`). Regenerating the token or disabling the display immediately invalidates prior URLs. Grants zero access to admin, task detail, or mutation routes.
- **Privacy:** Exposes no requester phone numbers, descriptions, private comments, or attachments.
- **Command Center Layout:** Dark operations theme (`#080F19` / `#111E2D` / `#38BDF8` / `#34D399` / `#FBBF24` / `#A78BFA` / `#FB923C` / `#FB7185`) and daylight mode, adaptive 720p / 1080p / 4K viewport-locked scaling with overscan margins, animated KPI counters, Live Workstream, stacked Staff Workload bars, Waiting Queue, Awaiting Review, Upcoming Schedules with countdown, and Live Activity Ticker.
- **Smart TV Resilience:** Non-overlapping `XMLHttpRequest` polling, connection-lost indicator with last-sync timestamp and auto-retry, height-adaptive automatic page rotation, `prefers-reduced-motion` support, and a TV Compatibility Mode (static / low-CPU).

---

## 7. Local Development Setup (Windows)

### Prerequisites
- PHP `>= 8.2` with extensions: `pdo_sqlite`, `pdo_mysql`, `gd`, `exif`, `fileinfo`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `zip`
- Composer `>= 2.x`
- Node.js `>= 20.x` and npm

### Installation Steps (PowerShell)

```powershell
copy .env.example .env
composer install
npm install
php artisan key:generate
New-Item -ItemType File -Path database\database.sqlite -Force
php artisan migrate --seed
npm run build
```

### Create Initial Administrator

```powershell
php artisan tms:create-admin
```

Follow the interactive prompts (name, email, and hidden password of minimum 8 characters).

### Optional: Seed Synthetic Demo Data (Non-Production Only)

```powershell
php artisan db:seed --class=DemoDataSeeder
```

### Run Local Server & Tests

```powershell
php artisan serve
php artisan test
php vendor/bin/pint --test
```

---

## 8. Database & Environment Configuration

### SQLite (Local Development)

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_TIMEZONE=UTC
TMS_DISPLAY_TIMEZONE=Asia/Dhaka
DB_CONNECTION=sqlite
```

### MySQL (Production)

```sql
CREATE DATABASE kyamch_tms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'kyamch_tms_app'@'localhost' IDENTIFIED BY '<STRONG_SECRET>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON kyamch_tms.* TO 'kyamch_tms_app'@'localhost';
FLUSH PRIVILEGES;
```

```dotenv
APP_NAME="KYAMCH TMS"
APP_ENV=production
APP_DEBUG=false
APP_TIMEZONE=UTC
TMS_DISPLAY_TIMEZONE=Asia/Dhaka
APP_URL=https://tms.kyamch.internal

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=kyamch_tms
DB_USERNAME=kyamch_tms_app
DB_PASSWORD=<STRONG_SECRET>

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
```

---

## 9. Scheduler & Cron Setup

The scheduled-task generator (`tms:generate-scheduled-tasks`) is registered in `routes/console.php` to run every minute with overlap protection.

Verify registration:

```bash
php artisan schedule:list
```

On the production Linux server, add a cron entry under the application service user (e.g., `www-data`):

```cron
* * * * * cd /var/www/kyamch-tms && /usr/bin/php artisan schedule:run >> /var/log/kyamch-tms-scheduler.log 2>&1
```

---

## 10. Ubuntu Production Deployment

1. **System Requirements:** Ubuntu LTS, Nginx, PHP 8.2+ FPM (`php8.2-fpm`, `php8.2-mysql`, `php8.2-sqlite3`, `php8.2-gd`, `php8.2-mbstring`, `php8.2-xml`, `php8.2-curl`, `php8.2-zip`), MySQL 8+, Node.js, Composer.
2. **Application Directory:** Deploy to `/var/www/kyamch-tms` owned by `www-data:www-data`.
3. **Permissions:** Grant write access only to `storage/` and `bootstrap/cache/` (`750` / `640`, never `777`).
4. **Nginx Root & Livewire:** Point `root` to `/var/www/kyamch-tms/public` (or CloudPanel site `public/`). Do **not** run `php artisan storage:link` for task photos; task attachments live in `storage/app/private/`. In CloudPanel Nginx, ensure `/livewire/livewire.js` is proxied in the `443` block and passed to `index.php` in the `8080` block above any static `.js` rule.
5. **CloudPanel PHP & Nginx Photo Upload Limits:**
   - Verify PHP GD with WebP support (`php -m | grep gd` and `php -r "var_dump(function_exists('imagewebp'));"`).
   - Recommended PHP settings in CloudPanel: `upload_max_filesize = 12M`, `post_max_size = 64M`, `memory_limit = 256M`, `max_file_uploads = 10`.
   - Recommended Nginx setting: `client_max_body_size 64M;` (accommodates up to 5 × 10 MB fallback uploads before WebP optimization).
6. **HTTPS & Camera Permissions:** Terminate TLS with a valid trusted certificate for `https://task-management.kyamch.org` so `MediaDevices.getUserMedia()` works without browser warnings. Ensure Nginx does not send `Permissions-Policy: camera=()` (use `camera=(self)` if restricting origins; microphone is never requested). Restrict access to the internal hospital network / VPN.
7. **Initial Provisioning:**
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   php artisan migrate --force
   php artisan db:seed --class=TaskCategorySeeder --force
   php artisan tms:create-admin
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

---

## 11. Application Update Procedure

1. Take a verified database + `storage/app/private/` backup before updating.
2. Enable maintenance mode: `php artisan down`
3. Pull the approved release tag/commit.
4. Install dependencies & build assets:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   ```
5. Run database migrations (never `migrate:fresh` in production):
   ```bash
   php artisan migrate --force
   ```
6. Clear and rebuild caches:
   ```bash
   php artisan optimize:clear
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
7. Bring application back online: `php artisan up` and verify `/up` health endpoint.

---

## 12. Backup & Restoration Runbook

Backups must capture **both** the MySQL database and `storage/app/private/` together, with `.env` stored separately in a secure vault.

### Backup Commands

```bash
mysqldump --single-transaction --routines --triggers -u kyamch_tms_app -p kyamch_tms > /backups/kyamch_tms_$(date +%F).sql
tar -czf /backups/kyamch_tms_private_$(date +%F).tar.gz -C /var/www/kyamch-tms storage/app/private
```

### Restore Drill (Isolated Test Instance)

```bash
mysql -u <test_user> -p kyamch_tms_restore_test < /backups/kyamch_tms_YYYY-MM-DD.sql
tar -xzf /backups/kyamch_tms_private_YYYY-MM-DD.tar.gz -C /var/www/kyamch-tms-test
```

Verify restored attachment checksums against `task_attachments.sha256` and confirm unauthorized users still receive `403` on `/attachments/{id}`.

### Orphan Attachment Cleanup

```bash
php artisan tms:cleanup-orphan-attachments --dry-run
php artisan tms:cleanup-orphan-attachments
```

---

## 13. Security Considerations

- **Login Identifiers:** Users can authenticate and be provisioned with either an **email address** (e.g. `admin@kyamch.org`) or a **username** (e.g. `admin`, `prodip`, `mehedi.hasan`, `staff01`, `100025`), stored normalized in lowercase with case-insensitive uniqueness.
- **Temporary Password Helper:** User creation and password reset modals include a **Set Default Password** button (`12345678`) with show/hide masking and forced password change on first login.
- **Password Policy:** Minimum 8 characters, any composition (letters, numbers, symbols allowed); hashed via Laravel's configured driver; login throttled per identifier + IP.
- **Active Account Guard:** `EnsureUserIsActive` checks `is_active` on every web and Livewire request; deactivated users have sessions revoked immediately.
- **Forced Password Change:** Newly provisioned or admin-reset accounts must change their temporary password before accessing any route.
- **Private Storage:** Task photos and branding logos are stored on the `private` disk and streamed only after policy/token verification.
- **CSV Formula Injection Protection:** Exported cells starting with `=`, `+`, `-`, `@`, or leading control whitespace are prefixed with `'`.
- **No Sensitive Data on TV Monitor:** The Smart TV display never exposes requester phone numbers, descriptions, private comments, or attachments.

---

## 14. Troubleshooting

- **`Undefined array key` in Settings after update:** Run `php artisan cache:clear` to flush cached settings.
- **Vite manifest or asset mismatch:** Run `npm run build` and `php artisan view:clear`.
- **Scheduled tasks not generating:** Check `php artisan schedule:list`, verify the system cron is running under the app user, and inspect **Scheduled Tasks** (`/schedules`) for red validation errors (e.g., an assigned user or department was deactivated).
- **Smart TV shows `403`:** Confirm **Enable Display** is checked in `/admin/monitor-settings`, the URL token matches the latest generated token, and the TV's IP matches `Allowed Internal IPs / CIDRs` (if configured).
- **Smart TV layout clipping or high CPU:** Switch **Resolution Scaling** (`720p`, `1080p`, `4K`) or enable **TV Compatibility Mode** in `/admin/monitor-settings`.

---

## 15. Built-in Bangla Phonetic Typing & Third-Party Licenses

Supported task, comment, resolution, reassignment, and schedule text fields include a built-in **`EN | বাংলা`** typing mode selector (default `EN`, persisted in browser `localStorage`).

- **Toggle Mode:** Click `EN` / `বাংলা` next to the field label or press **`Ctrl + Shift + B`** inside any supported field.
- **Suggestion Controls:**
  - `ArrowDown` / `ArrowUp`: Highlight next or previous candidate (the original Romanized word is also kept as an option).
  - `Enter`: Accept the highlighted candidate without submitting the form.
  - `Space`: Accept the highlighted candidate and insert a space.
  - `Escape`: Dismiss suggestions without converting.
  - **Mouse / Touch:** Tap any candidate in the popup.
- **Offline Operation:** Uses the locally hosted OmicronLab Avro Phonetic engine and dictionary (`public/avro/`) and locally bundled `Noto Sans Bengali` fonts (`@fontsource/noto-sans-bengali`), requiring zero external APIs or internet access.

### Third-Party Attributions
- **OmicronLab Avro Phonetic Engine & Dictionary** (`@msishamim/avro` / `public/avro/`): © OmicronLab (`jsAvroPhonetic` & `ibus-avro`), licensed under **Mozilla Public License 1.1 (MPL-1.1)**. See `public/avro/LICENSE.txt` and `public/avro/CREDITS.md`.
- **Noto Sans Bengali** (`@fontsource/noto-sans-bengali`): Licensed under **SIL Open Font License 1.1 (OFL-1.1)**.
