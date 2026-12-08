# 02 — Workflow, DFD and business rules

## 1. Context and level-1 logical DFD

```mermaid
flowchart LR
  R[Requester: phone / existing form] --> A[Receptionist / assigner]
  A --> P1[1. Record and assign task]
  P1 --> D1[(Tasks and assignments)]
  D1 --> Q[Open task queue: limited summaries]
  U[Any active user] --> Q
  Q -->|Atomic self-claim| D1
  D1 --> P2[2. Assigned user work and updates]
  S[Assigned user of any role] <--> P2
  P2 --> D2[(Comments, photos, activity)]
  P2 --> D1
  P2 --> P3[3. Verification / reassignment]
  A <--> P3
  P3 --> D1
  P3 --> D2
  A --> P4[4. Schedule setup]
  P4 --> D3[(Schedules and staff)]
  D3 --> P5[5. Generate due occurrences]
  P5 --> D1
  P5 --> D3
  D1 --> P6[6. Dashboard and reports]
  D2 --> P6
  D3 --> P6
  P6 --> A
  AD[Administrator] <--> P7[7. Administration]
  P7 --> D4[(Users, masters, settings)]
  D4 --> P1
  D4 --> P4
```

Logical DFD, not a physical network diagram. Workflow events also create authorized in-app notifications.

## 2. Status lifecycle

```mermaid
stateDiagram-v2
    [*] --> Open: Create without staff
    [*] --> Assigned: Create with staff / generated task
    Open --> Assigned: Assign user or self-claim
    Assigned --> Open: Remove all staff
    Assigned --> InProgress: Staff starts
    Assigned --> Resolved: Staff resolves directly
    InProgress --> Resolved: Staff resolves
    Resolved --> Completed: Assigner verifies
    Resolved --> InProgress: Return with reason
    Completed --> InProgress: Reopen with reason
    Open --> Cancelled: Cancel
    Assigned --> Cancelled: Cancel
    InProgress --> Cancelled: Cancel
    Resolved --> Cancelled: Cancel
```

Persist enum-like strings `open`, `assigned`, `in_progress`, `resolved`, `completed`, `cancelled`. Reopen is an action, not a status. Cancelled is terminal and cannot be reopened in v1; create a linked note/new task if necessary. Completed is read-only until authorized reopen.

| ID | From | Action / actor | To | Preconditions and side effects |
|---|---|---|---|---|
| WF-01 | None | Create / assigner or admin | Open or Assigned | Validate data; determine status from active staff count; create owner, assignments, history and notifications atomically. |
| WF-02 | Open | Assign / owner or admin | Assigned | At least one active user of any role. |
| WF-10 | Open | Pick Task / any active user | Assigned | Zero current memberships; assign actor only; preserve responsible owner; atomic status, membership, activity and notification. |
| WF-03 | Assigned | Remove all / owner or admin | Open | Close pending requests for removed staff; log change. |
| WF-04 | Assigned | Start / active staff | In Progress | One shared status; record actor. |
| WF-05 | Assigned, In Progress | Resolve / active staff | Resolved | Mandatory nonblank resolution note; set resolved_by/at; close outstanding reassignment requests as withdrawn by resolution; notify owner. |
| WF-06 | Resolved | Complete / owner or admin | Completed | Explicit confirmation; record completed_by/at; optional verification note; notify current staff. |
| WF-07 | Resolved | Return / owner or admin | In Progress | Mandatory reason; at least one active eligible staff (replace inactive staff in same operation if necessary); clear current resolution fields; preserve old event; notify staff. |
| WF-08 | Completed | Reopen / owner or admin | In Progress | Mandatory reason; at least one active eligible staff; clear current resolution/completion fields; preserve old events. |
| WF-09 | Open, Assigned, In Progress, Resolved | Cancel / owner or admin | Cancelled | Mandatory reason; close outstanding reassignment requests; notify current staff. |

Other transitions forbidden. All mutations re-read locked current records and validate actor/status in a transaction. Use a `lock_version` optimistic check on management and staff actions where stale form data can overwrite changes; respond with refresh-required rather than silently applying stale changes. On MySQL use row-level locks for competing writes; on SQLite use its transaction semantics plus conditional updates/version checks. Test concurrency against MySQL too.

### Task Queue and self-claim

- Every active account of any role may view the common queue and pick a task for itself, after satisfying authentication and password-change requirements. Queue eligibility requires `status=open` and no current membership rows (not merely no active accounts). Queue-only access grants a limited summary: task number, title, category, department and creation date. Full details, comments, photos, requester contact and history require separate existing management or membership permission.
- Implement `claimTask(taskId, authenticatedActor)` as a server action; never accept a target user ID from the client. In a transaction lock/re-read task and actor eligibility using the same locking protocol as direct assignments and account deactivation; verify Open and zero current memberships. On SQLite use an atomic conditional update/version check with rollback/retry handling; on MySQL row locking. Insert one active membership with `user_id=actor.id`, membership `assigned_by=actor.id`, set status Assigned and increment lock_version. Do not change task-level `assigned_by` (responsible owner) or `created_by`.
- Record `task_claimed` with actor and status transition; notify responsible owner once (avoid redundant self-notification). The successful claimant sees the task in My Tasks. Refresh queue and show an unavailable message to losing claimants, including races against direct assignment or cancellation. No duplicate memberships, history or notifications on retry. A repeated claim cannot add a second user.
- After claim, normal assignment, status and reassignment rules apply. Owners/admin can add more users; no one can join already assigned tasks through the queue. Worker-mode users cannot directly drop tasks; management removal remains an explicit authorized action, not an unclaim shortcut. No new task status or queue database table.

### Edit and ownership rules

- Owner is the responsible assigner, initially the creator. Editing by a different administrator does not silently change ownership. Admin may transfer ownership to an active assigner/admin, with mandatory reason and history; notifications awaiting action go to the new owner. Preserve original creator.
- Edit task content only in Open/Assigned/In Progress; record old/new changes. Resolved/Completed/Cancelled content is frozen except permitted verification/reopen/cancel/ownership actions (ownership transfer only on nonterminal tasks).
- Add comments/photos in Open/Assigned/In Progress/Resolved only; staff-role users need active membership; admin/assigner retain separate authorized management comment/photo rights. Comments/photos are append-only from normal UI; no edit or deletion by normal users.
- Staff can be added/removed in Open/Assigned/In Progress only. In Progress cannot have zero active eligible staff: require replacement in same operation. Resolved staff changes require return to work first; completed staff changes require reopen first. Cancellation/completion retains assignment membership for history access.
- On deactivation of any user, block if any Open/Assigned/In Progress task would lose its last eligible assignee, or any enabled schedule would lose its last eligible assignee; require replacement first. Inactive users cannot authenticate or mutate; historical membership remains. Block deactivation of the last active admin and of an owner with actionable nonterminal tasks or enabled schedules until ownership is transferred. Admin may transfer schedule ownership with audit logging. Revoke sessions on deactivation or check active status on each authenticated request. Role change does not invalidate worker membership; block changes that invalidate owner/admin obligations and apply ownership/last-admin safeguards.

## 3. Multiple assignment and reassignment

A task has one shared status. All roles are eligible as active members, including the owner. Worker actions (start, resolve, request reassignment) require active membership even for admin/assigner. Administrative completion and decisions use separate ownership/role permission; an owner/admin may complete a task they resolved, but must perform the explicit completion action. All active members see the same task, comments/photos and timeline. Any one may resolve the whole task; no per-person completion. Membership periods retain `assigned_at/by` and `removed_at/by`. Re-adding a removed user creates a new period. Removed members immediately lose membership-derived access, including private attachments and stale notifications pointing to it; admin/assigner independent management visibility is unchanged. Staff-role users lose full access, except queue summaries if it later returns to Open. Their past contributions remain visible to authorized viewers.

```mermaid
flowchart TD
  A[Staff submits reason] --> B[Pending request]
  B --> C{Owner or admin decides}
  C -->|Approve| D[Remove requester / optionally add replacement]
  C -->|Reject| E[Keep current membership]
  D --> F[Record decision and notify]
  E --> F
  B -->|Resolved / cancelled / requester removed separately| G[Withdraw with system reason]
```

- Requests allowed only in Assigned/In Progress, by currently assigned active staff; reason required (max 2,000 chars). One pending request per task/user. User remains assigned until approval. No direct transfer button in worker mode for any role. Admin/owner may act separately under management permissions.
- Approval may remove only requester if other eligible staff remain, or replace requester with one or more eligible staff. For Assigned, if no replacement and no other staff remain, require replacement for approval (do not silently abandon accepted work); direct removal by owner can explicitly return Assigned to Open. In Progress always retains eligible staff. Never remove uninvolved staff through approving one request.
- Rejection requires reason; leaves assignments unchanged. Approval and rejection record decision actor/time and optional approval note. Decisions are atomic with assignment mutations and notifications. Duplicate decisions must not overwrite the first. Close pending requests when requester is independently removed or task is resolved/cancelled. Pending requests are independent of task status.

## 4. Scheduling rules

```mermaid
flowchart TD
  A[Owner configures schedule] --> B[(Enabled schedule with next_run_at)]
  B --> C[Scheduler checks due rows every minute]
  C --> D{Due occurrence?}
  D -->|No| Z[End cycle]
  D -->|Yes| E[Lock and validate schedule / eligible users]
  E --> F{Valid?}
  F -->|No| G[Record error, notify owner/admin, keep occurrence due]
  F -->|Yes| H[Create task snapshot + assignments + activity + notifications]
  H --> I[Advance next_run_at or mark finished in same transaction]
  I --> C
```

- Schedule form: category, department, title, description, required one or more active users of any role, first occurrence local date/time, recurrence (`once`, `daily`, `weekly`, `monthly`), optional inclusive end date. Weekly repeats on the first occurrence weekday; monthly repeats on its day of month. Keep original monthly day and clamp to last day in shorter months, then restore original day in subsequent months. UI explains this. No complex RRULE or holiday exceptions.
- Validate first occurrence in future (or current minute, rounded to minutes); end date >= start date. Store actual occurrence instants in UTC; compute recurrences in Asia/Dhaka local calendar. Do not compute next from the actual worker execution time; compute from intended occurrence. End date is inclusive in local time. One-time schedule becomes finished after generating its one task. Recurring becomes finished when no next occurrence falls within end date.
- Schedule states `enabled`, `paused`, `finished`, `disabled`. Paused schedules generate nothing; on resume, skip occurrences during pause and set next occurrence at/after resume time. Explicitly disclose this in UI; finished/disabled cannot be resumed (clone to create a new schedule). Disabled is irreversible in v1. Edits permitted only on enabled/paused schedules; take effect prospectively, never rewrite generated tasks; recalculate next run if timing changed. If overdue work exists, require processing it before timing edits or explicitly pausing to skip it (audit). Non-timing edits preserve next_run_at. A failed enabled occurrence remains due until corrected or explicitly paused/disabled by owner.
- Every generated task is a snapshot of title, description, category, department and current eligible user list. `created_by` and `assigned_by` are the current schedule owner; activity marks scheduler as system actor. Initial status Assigned; source Internal. Unique `(schedule_id, scheduled_for)` is the database backstop. Do not create partial or duplicate tasks if a run fails, restarts or overlaps. Insert task and advance schedule in same transaction; if an occurrence already exists on retry, validate its presence and advance safely without duplicating assignments or notifications.
- Catch up all missed occurrences after server downtime while schedule was enabled, including old occurrences before an inclusive end date. Batch work (e.g. 100 occurrences per invocation) to avoid unbounded processing; fair selection across schedules; leave remaining due items for the next run. Do not skip based on `now` alone. A blocked schedule must not block others. Record last error and timestamp; notify once per unchanged error, clear after recovery. If owner/category/department/required staff is no longer eligible, leave due occurrence pending and alert; do not silently drop invalid staff or substitute owner.
- Use Artisan command `tms:generate-scheduled-tasks` invoked every minute via Laravel Scheduler; use withoutOverlapping when supported, but database constraints/locks remain the authoritative duplicate defense. Do not assume a queue worker or external calendar service.

## 5. Notifications

Use database notifications with read/unread state. Send only after an accepted business action; persist in the same transaction for the database channel (no external sends). Assignment/new scheduled occurrence -> new members; self-claim -> responsible owner (deduplicate when claimant is owner); resolution/reassignment request -> current owner; decision -> requester; return/reopen/completion/cancel -> current members. Removal -> removed user with generic message, no private task detail/link access. Ownership transfer -> new owner with outstanding action summary. Avoid duplicate notifications during retries. Clicking notification always reauthorizes current task access; do not reveal inaccessible task details in notification preview. Queue-only access does not authorize notifications, full detail or attachments. Staff dashboard and assigner queues are authoritative even if notification read.

## 6. Photo and security rules

Password validation is a shared rule across user creation, admin reset, forced change, self-service change and admin CLI: minimum 8 characters, no character-class or mixed-case requirements; digits-only and letters-only are allowed. Do not cast numeric strings to numbers or trim passwords. Use a secure supported hashing algorithm (prefer Argon2id where available), login throttling and password confirmation for new passwords; avoid silent truncation by the chosen hasher. Do not log passwords. Stronger passwords are encouraged but not enforced by composition.

Validate actual content MIME and image decoding, max 5 MB/file by default and configurable 1–10 MB; up to 5 per upload; JPG/PNG/WebP only. Enforce safe image dimension/pixel limit (e.g. 24 MP). Random storage filenames, no user-controlled path, no SVG or executable content; strip EXIF where supported by server image processing. Preserve orientation. Store on private disk; never create public symlink to task photos. Upload temporary files safely, clean on validation/transaction failure and provide orphan cleanup command with dry run; never remove referenced files. Stream via controller with policy checks for task and attachment linkage. No patient images, medical records or credentials. Keep app logs free of secrets and attachment contents. Audit changes without recording passwords.

## 7. Integrity and error handling

- All critical mutations atomic, including activities and notification rows. Use server validation; trim inputs, reject empty required text, validate all master/user IDs and membership; escape rendered content.
- User-visible errors must state what needs correction without exposing SQL, stack traces or file paths. Disable repeated submissions on UI; use server guards/unique constraints for double clicks, version conflicts and schedule races. Create form uses a per-submission unique UUID to make retried task creation idempotent; reject token reuse with different payload, do not leak another user's task.
- Store immutable event snapshots for assignment/status changes including actor, from/to and reason. Preserve chronology across reopens and multiple assignment periods. Use local display timezone; store UTC timestamps. No derived response duration, downtime or SLA fields.
