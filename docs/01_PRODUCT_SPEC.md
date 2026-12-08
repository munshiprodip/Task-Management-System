# 01 — Product specification (SRS)

**Product:** KYAMCH Task Management System (TMS)  
**Organization:** Khwaja Yunus Ali Medical College & Hospital, Enayetpur, Sirajganj  
**Application slug:** `kyamch-tms`  
**Document status:** Proposed development baseline, version 1.1  
**Timezone:** Asia/Dhaka (UTC+06:00)

## 1. Purpose and scope

Receptionists record work requests received by phone or through existing complaint forms, assign one or more active users of any role, and follow the work until it is verified and closed. Staff update the shared task status, add comments and photos and request reassignment. Assigners also create one-time or recurring schedules for planned work. The system is an internal web application running until a full support ticketing application is developed. Preserve portable historical data for future migration.

### Included

- Authentication and role-based access.
- Configurable task categories, departments and users.
- Single-page creation and assignment of tasks; unassigned tasks may be saved.
- Common Task Queue, My Tasks for every role, shared task details, comments, photos and timeline.
- Reassignment requests and verification by the responsible assigner.
- One-time, daily, weekly and monthly scheduled task generation.
- Dashboard, actionable in-app notifications, filters, reports and export.
- Organization branding, basic settings, private storage, backups and deployment documentation.

### Explicitly excluded

Urgency/routine flags, priority levels, SLA/response/downtime calculations, escalation, approval chains, public requester account or portal, satisfaction ratings, subtasks, per-person completion tracking, inventory, native mobile app, GPS, external notifications, real-time sockets, external calendar integration and integration with HIS/Oracle. Dates are retained only for records, filtering, schedules and ordinary workflow history.

## 2. Roles and permission matrix

Exactly one role per user: `admin`, `assigner`, `staff`. Receptionist and assigner are the same role. Every active user is eligible for assignment and queue picking regardless of role; throughout these documents, staff/assignee in a work context means any assigned user. Staff-role users may see full details only for tasks with current membership, including completed tasks, plus limited summaries in the common Task Queue. Assigners may view all tasks for reception coverage and manage their own tasks; admins may manage all. Worker actions require active membership irrespective of role. Admins and assigners retain their separate management visibility and permissions even when not assigned. The owner may resolve as a member and subsequently complete as owner; no independent verifier is required in this MVP.

| Action | Admin | Assigner | Staff |
|---|---|---|---|
| View all tasks and reports | Yes | Yes | No |
| View tasks assigned to self | Yes | Yes | Yes, active membership only |
| Be assigned / appear in assignment selectors | Yes | Yes | Yes |
| View Task Queue / pick Open task for self | Yes | Yes | Yes |
| Create task and assign staff | Yes | Yes | No |
| Edit task details, change staff | Any eligible task | Own eligible task | No |
| Add comment/photo | Any nonterminal task | Any nonterminal task | Own active, nonterminal task |
| Start or resolve task | Own active assignment | Own active assignment | Own active assignment |
| Request reassignment | Own active assignment | Own active assignment | Own active assignment |
| Decide reassignment | Any eligible task | Own eligible task | No |
| Complete, return, cancel, reopen | Any eligible task | Own eligible task | No |
| Transfer responsible assigner | Yes | No | No |
| Manage schedules | All | Own | No |
| Manage masters/settings/users | Yes | No | No |
| View own notifications/profile | Yes | Yes | Yes |

Every operation is subject to the state-specific rules in document 02. Never rely on frontend role checks alone.

## 3. Functional requirements

| ID | Requirement | Acceptance focus |
|---|---|---|
| FR-01 | Admin creates/activates/deactivates users, resets passwords and manages master data. | No public registration; disabled account cannot authenticate or continue actions. |
| FR-02 | Create task with optional multiple staff in one transaction. | Open if none; Assigned otherwise; unique task number. |
| FR-03 | Capture category, requesting department, requester, contact, source, title and description. | Required/optional rules below. |
| FR-04 | Search and filter all tasks. | Number/title, date, department, category, staff, status, source. |
| FR-05 | My Tasks and detail screen for all roles. | Own assignments; phone-friendly UI. |
| FR-06 | Shared status lifecycle. | Any active member resolves, responsible assigner verifies/completes. |
| FR-07 | Add comments/photos and unified activity timeline. | Actor/time preserved, authorized downloads only. |
| FR-08 | Request and decide reassignment. | No duplicate pending request per staff/task; no unauthorized transfer. |
| FR-09 | Schedule one-time and recurring work. | Automatically generated once per due occurrence, with template snapshots. |
| FR-10 | In-app notifications. | Assignment, resolution, return, completion, reassignment, cancellation. |
| FR-11 | Dashboards, filtered reports, CSV export, print view. | Count distinct tasks; staff rows show membership, not workload time. |
| FR-12 | Branding and basic settings. | Name, logo, address, footer, task prefix, upload limit, light/dark theme. |
| FR-13 | Complete operation history and migration-ready data. | Original actor, assignments, notes, photos, status transitions retained. |
| FR-14 | Backup/restore and deployment. | Database plus attachments restored together in test environment. |
| FR-15 | Common Task Queue and self-claim. | Any active user picks an Open task with zero current memberships; exactly one claimant succeeds; original owner unchanged. |
| FR-16 | Password policy: minimum eight characters, no composition rules. | Letters-only, digits-only and mixed passwords accepted; seven characters rejected. |

## 4. Task form data dictionary

| Field | Rule |
|---|---|
| Task number | Server generated; immutable; unique; e.g. TSK-261207-000001. |
| Category | Required, active category; seed User Support, Maintenance Request, New Site Work, Scheduled Task. |
| Department | Required, active department. |
| Requester name | Optional, max 150 characters. |
| Requester contact | Optional, max 50 characters; allow phone/extension, no strict numeric-only rule. |
| Request source | Required: Phone, Form, Internal. Generated schedules use Internal. |
| Title | Required, max 200 characters. |
| Description | Required, max 10,000 characters; plain text. |
| Assigned staff | Optional list of unique active user IDs of any role; can be empty on manual creation. |
| Photos | Optional JPG/PNG/WebP; private storage. |
| Created by / responsible assigner | Automatic, initially creator; never editable by staff. |
| Status | Derived by workflow; no arbitrary dropdown update. |
| Schedule | Link only for auto-generated tasks; manual task form has no recurrence controls. |

The Scheduled Tasks category and scheduling mechanism are separate: a manually created task can use any category, and any schedule can generate tasks in a selected active category (default Scheduled Task). Use a dedicated schedule form to avoid two competing recurrence implementations.

## 5. Screens and navigation

### Admin and receptionist

| Screen | Required functionality |
|---|---|
| Dashboard | Cards: total, Open, Assigned, In Progress, Resolved, Completed, Cancelled; actionable verification and reassignment queues; upcoming schedule list; recent tasks. Date filters apply consistently and are labelled. |
| All Tasks | Paginated table; search, filters, date range, assigned staff chips, status, owner, detail links, export. |
| Create Task | Single form, searchable multi-select staff, optional photos, Create/Open or Create & Assign behavior based on staff selection. |
| Task Detail | Summary, department/requester, staff list, status, timeline, comments/photos, context-sensitive actions, reassignment history. |
| Awaiting Verification | Resolved tasks; assigner sees own actionable items; admin sees all. Verify/complete or return with reason. |
| Reassignment Requests | Pending decisions for responsible assigner/admin; history and outcome. |
| Scheduled Tasks | List, add/edit, pause/resume/disable, next run, generated occurrence history, schedule validation errors. |
| Reports | One reusable report page with presets and filters rather than separate duplicate pages. |
| Masters (admin only) | Users, categories, departments; deactivate rather than delete. |
| Settings (admin only) | Organization branding and operational configuration. |

### Common work screens (all roles)

Task Queue, My Tasks, Task Detail, Notifications, Profile. Staff-role dashboard shows own counts plus queue availability. Admin/assigner menus also include Task Queue and My Tasks. Task Queue lists only Open tasks with zero current memberships; summary fields are task number, title, department, category and creation date. Provide search, pagination and Pick Task action; do not expose requester contact, full details, photos or comments through queue-only permission. After claim, open the authorized task detail. Default My Tasks view shows Assigned, In Progress and Resolved; optional history view for Completed/Cancelled. Show all co-assignees. Use tap-friendly buttons and inline image upload from phone. Staff-role users have no access to management screens or arbitrary task IDs; admin/assigner management permissions remain separate.

## 6. Interface requirements

Use Blade/Livewire with responsive Tailwind layouts, compact collapsible icon sidebar, mobile drawer, accessible focus/keyboard navigation, readable contrast in day/night modes and consistent status labels. On mobile, replace wide tables with cards or a usable compact layout. Use loading/disabled states to avoid duplicate submissions, confirmations for completion/cancellation, clear inline validation, empty/error states and pagination. Use ordinary notification polling (e.g. 30–60 seconds) rather than WebSockets. Provide logo upload; do not invent a replacement hospital mark. Use a text fallback until official branding is configured.

## 7. Reports and exports

All, Pending (Open/Assigned/In Progress), Resolved, Completed, Staff-wise, Department-wise, Category-wise, Scheduled and Reassignment reports. Include date range (task creation by default, explicitly labelled), category, department, staff and status filters; a completion-date filter may be offered for completed records. Overall totals count each task once. Staff-wise history uses distinct task/user pairs, including removed staff labelled historical; operational staff filters default to active assignments. Schedule reports distinguish template/occurrence. CSV export reflects filters and visibility; neutralize spreadsheet formula injection. Provide printer-friendly HTML; CSV is Excel-compatible. Native XLSX is not required in this temporary baseline.

## 8. Nonfunctional requirements

- Intranet-first responsive web app; no public endpoint required. HTTPS, secure sessions, CSRF and throttling. Password minimum 8 characters, no mandatory letters, numbers, case or symbols; apply consistently to provisioning, reset, change and CLI. Hash passwords; never store plaintext. No location master, location field or location-specific filter; department remains, and room/floor may be mentioned in ordinary description.
- MySQL production and SQLite development/test; no database-specific implementation assumptions without tests.
- Use paginated queries, eager loading and indexed filters; do not load full attachment bodies into task lists.
- Preserve audit records, normalized relationships, attachment manifests and stable identifiers for future migration.
- Avoid collecting patient details; task and photo screens show a reminder not to upload identifiable patients, medical records or credentials. Access to photos is restricted.
- Backups include the database, private images and essential configuration; document a restore drill and access controls.

## 9. Design assumptions to confirm during deployment

Existing complaint forms are handled by reception; no online requester intake has been assumed. Any assigned user can resolve the entire shared task; self-claim assigns only the claimant and preserves ownership. An owner who is also assigned may verify their own resolution (no additional approval layer). Only responsible assigner/admin closes it. Three exclusive user roles, internal hosting, basic recurrence, admin ownership transfer, in-app notifications and CSV export are deliberate MVP choices. All example users/departments in UI or fixtures are synthetic. Production branding, real accounts, departmental lists, hostname, retention policy and infrastructure credentials must come from authorized KYAMCH personnel; no values are fabricated.
