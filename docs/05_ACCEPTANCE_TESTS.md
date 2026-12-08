# 05 — Acceptance and regression test specification

## 1. Test method

Use synthetic users: Admin A, Assigner R1, Assigner R2, Staff S1/S2/S3, disabled Staff S4. Seed synthetic departments/categories. Use isolated SQLite and MySQL test databases, not hospital production. Freeze clock for schedule tests. Test policies at HTTP/Livewire/service boundaries. For concurrency, use separate database connections/processes on MySQL. For UI, perform genuine browser click interactions with recorded outcomes, including a phone-sized viewport; direct HTTP alone is not sufficient for the manual browser acceptance gate.

Result categories: PASS, FAIL, BLOCKED, NOT RUN. Record actual commands/results and reasons. Do not report a blocked test as passed.

## 2. Functional acceptance cases

| ID | Scenario | Expected |
|---|---|---|
| AUTH-01 | Login/logout as each role; open role navigation. | Appropriate menus; no public registration; logout invalidates session. |
| AUTH-02 | Admin provisions user, resets password; use temporary password. | Force password change before task access; secrets not logged. |
| AUTH-03 | Disable logged-in staff; attempt next request/action. | Session revoked or blocked immediately on next request. |
| AUTH-04 | Try deactivating last admin or owner of outstanding work. | Rejected until safeguards satisfied. |
| AUTH-05 | Disable staff who are sole eligible assignees / schedule staff. | Block until eligible replacements installed. |
| AUTH-06 | Staff tries to create/edit master data, export all tasks or assign staff via direct requests. | Denied; no data changed. |
| AUTH-07 | R2 opens R1 task and tries close/reassign/edit. | Can view; mutations requiring ownership denied. Allowed comments/photos only nonterminal; if assigned, R2 may start/resolve/request reassignment, but cannot manage R1 task. |
| AUTH-08 | Admin transfers R1 ownership to R2. | Original creator retained; history recorded; pending queues/notifications go to R2. |
| AUTH-09 | Provision/reset/change/CLI with 12345678, abcdefgh, mixed password and seven-character password. | All eight-character examples accepted; seven rejected; hashed storage, no composition rule. |
| MASTER-02 | Inspect creation/schedule forms, schema, filters, reports and master menus. | No location option, table or field; department remains. |
| MASTER-01 | Create/update/deactivate category, department. | Unique names enforced; inactive rows not selectable for new work; old tasks readable. |
| TASK-01 | Create phone request with no assignee. | Unique task number; Open; mandatory field checks and owner correct. |
| TASK-02 | Create form request assigned to S1 and S2. | Exactly one task, two active memberships; Assigned; both notified. |
| TASK-03 | Submit missing title/description/category/department, invalid or disabled staff. | Rejected server-side; no partial records. |
| TASK-04 | Double-click create and retry with same token. | One task; different payload with same token rejected. |
| TASK-05 | Assign S1 to Open task, remove all while Assigned. | Assigned then Open; history retained. |
| TASK-06 | Staff starts work, co-assignee views it. | Shared In Progress status, correct actor. |
| TASK-07 | Try removing last eligible staff from In Progress. | Rejected unless replacement added atomically. |
| TASK-08 | S2 resolves task with note (also test direct Assigned -> Resolved). | Resolved; actor and note retained; R1 notified. |
| TASK-09 | Attempt resolve without note or complete before resolved. | Rejected with no data change. |
| TASK-10 | Staff attempts complete; R1 completes from Resolved. | Staff denied; R1 succeeds; completion actor/time recorded. |
| TASK-11 | R1 returns resolved work with reason; staff resolves again. | In Progress then Resolved; previous resolution history preserved. |
| TASK-12 | R1 reopens completed work with reason. | In Progress; current resolution/completion fields cleared; old events retained. |
| TASK-13 | Cancel open/assigned/in-progress/resolved task; attempt reopen cancelled. | Reason required; Cancelled terminal; notifications sent; reopen denied. |
| TASK-14 | Attempt edits/photos/comments on Completed/Cancelled. | Denied; completed can be explicitly reopened first. |
| TASK-15 | Add/remove/re-add member. | Exactly one active period; historical period and actor retained. |
| TASK-16 | S3 guesses ID of S1 task; tries detail/action/attachment. | Denied at all entry points. |
| TASK-17 | Removed S1 uses stale task page or notification link. | Denied; no private preview/detail leaks. |
| TASK-18 | Edit task after concurrent state change or stale lock_version. | Conflict/refresh feedback; no lost update. |
| TASK-19 | Assign A and R2 alongside S1; use My Tasks as each role and start/resolve/request reassignment in eligible state. | All roles selectable; only active members can perform worker actions; management permissions remain independent. |
| TASK-20 | Owner R1 assigns self, resolves and explicitly completes. | Separate resolution and completion recorded; allowed without additional approval. |
| TASK-21 | Remove R2 from task owned by R1. | Loses worker actions/My Tasks membership; retains normal assigner management visibility. |
| QUEUE-01 | Create Open task; inspect queue as A, R1, R2, S1. | All see limited summary; no full details/photos/contact via queue-only access. |
| QUEUE-02 | Pick task as each role in separate fixtures. | One membership, Assigned, My Tasks entry, original owner unchanged, actor audit and owner notification; removed from queue. |
| QUEUE-03 | Two users pick same task concurrently on MySQL; repeat on SQLite. | Exactly one winner; loser gets unavailable/refresh; no duplicate membership or notification. |
| QUEUE-04 | Race claim against owner assignment or cancellation; retry stale claim. | Only valid transition wins; no unauthorized join or duplicate events. |
| QUEUE-05 | Disabled user, forged target ID, assigned/resolved/completed/cancelled task claim; attempt unclaim as staff. | Denied, no changes. |
| QUEUE-06 | Owner adds another user after claim, or explicitly removes all while Assigned. | Shared task; no longer queue eligible until returned to Open with no memberships. |
| COMMENT-01 | S1/S2 add comments with HTML/script-like strings. | Correct authors/time; escaped text; one timeline item each. |
| PHOTO-01 | Upload valid JPG, PNG, WebP from desktop and mobile viewport. | Private files, correct MIME/checksum and authorized preview/download. |
| PHOTO-02 | Upload oversized image, SVG, renamed executable, invalid/truncated image, path traversal name. | Rejected safely; no public or orphaned file. |
| PHOTO-03 | Simulate failed database write after image processing. | No orphaned committed references; cleanup documented/tested. |
| REASSIGN-01 | S1 requests reassignment with reason while assigned. | Pending, owner notified, S1 stays assigned. |
| REASSIGN-02 | Duplicate pending request for same staff/task. | No duplicate. |
| REASSIGN-03 | R1 approves S1 removal when S2 remains. | S1 loses access; S2 remains; decision + history preserved. |
| REASSIGN-04 | Approve sole assignee without replacement; then approve with S3. | First rejected; second succeeds atomically. |
| REASSIGN-05 | R1 rejects with reason. | Membership unchanged; requester notified. |
| REASSIGN-06 | Request pending then task resolved/cancelled or requester independently removed. | Request withdrawn with reason; no stale actionable item. |
| REASSIGN-07 | Two sessions decide same request. | Only one decision succeeds. |

## 3. Schedule acceptance cases

| ID | Scenario | Expected |
|---|---|---|
| SCH-01 | Create one-time schedule with staff, run before and at due minute. | No early task; exactly one Assigned task at due; finished. |
| SCH-02 | Daily and weekly schedules across multiple dates. | Correct local occurrence times/days; distinct task numbers. |
| SCH-03 | Monthly anchor Jan 31 -> Feb -> Mar, including leap year. | Clamp February to last day; March returns to 31. |
| SCH-04 | End date same as due occurrence date. | Occurrence included; no later occurrence. |
| SCH-05 | Trigger generator twice or concurrently for same due row. | One task, correct membership and one set of notifications. |
| SCH-06 | Simulate downtime over multiple enabled occurrences. | Catch up all due occurrences (bounded batches); no skip/duplicates. |
| SCH-07 | Edit title/staff for future occurrence. | Earlier task snapshot unchanged; future uses new template. |
| SCH-08 | Pause, advance time, resume. | No generation during pause; skipped occurrences not replayed; future schedule correctly calculated. |
| SCH-09 | Disable schedule; attempt resume. | No future generation; disabled cannot resume. |
| SCH-10 | Make owner/staff/master invalid; run generator. | No incomplete task; occurrence remains due; actionable error with deduped notifications; unrelated schedules continue. |
| SCH-11 | Fix invalid schedule and retry. | Due task created once; last error cleared. |
| SCH-12 | Fail after insert before schedule advancement. | Transaction rolls back; retry creates only one task. |
| SCH-13 | Transfer owner; generate next task. | New owner responsible; old task ownership unchanged. |
| SCH-14 | Timing edit with missed unprocessed occurrences. | Block timing change until processed or explicit audited pause/skip. |
| SCH-16 | Schedule with admin, assigner and staff together. | Generated task contains all active users; owner remains responsible. |
| SCH-15 | Test UTC persistence and Asia/Dhaka display around midnight. | Correct local date, time and task numbering; no timezone shift. |

## 4. Reports, notifications and operational tests

| ID | Scenario | Expected |
|---|---|---|
| REP-01 | Filter by status/category/date/department/staff, paginate and export. | Same visibility/filters; totals count distinct tasks, no duplicate due to multi-staff. |
| REP-02 | Staff-wise historical report after reassignment. | Distinct task/user pairs; removed staff labelled historical. |
| REP-03 | CSV includes title starting with =, +, -, @ or control whitespace. | Formula-safe export. |
| REP-04 | Dashboard verification/reassignment counts for R1/R2/admin. | Ownership-aware actionable queues; totals reconcile. |
| NOTIF-01 | Assignment, resolution, return, decision, completion/cancellation, schedule generation. | Correct recipients; read/unread works; retry does not duplicate. |
| NOTIF-02 | Removed member opens old notification. | Generic content only and denied target access. |
| UI-01 | Desktop reception and mobile staff (e.g. 390 x 844 viewport). | No obstructed actions; scroll, forms and sidebar usable; responsive layout. |
| UI-02 | Light/dark theme, keyboard navigation, validation error and empty list. | Readable, accessible and clear. |
| SET-01 | Admin changes logo/prefix/name; staff attempts settings edit. | Future number prefix only, existing immutable; branding updated; staff denied. |
| SEC-01 | Attempt CSRF, overposting status/owner/role, invalid IDs and unauthorized upload route. | Rejected; no unauthorized mutations. |
| SEC-02 | Inspect production config and public files. | No debug stack, real secrets, public task images or default accounts. |
| DB-01 | Run clean migrations on SQLite and MySQL; test constraints. | Consistent schema; FKs and unique keys enforced. |
| DB-02 | Parallel create/assignment/resolution/reassignment/generation. | No duplicate numbers, active memberships or occurrences; correct final state. |
| OPS-01 | Build assets, run scheduler command and verify configuration. | Successful build; due task generated from cron-equivalent trigger; scheduler registered. |
| OPS-02 | Restore DB and private file backup in isolated test instance. | Task histories and photos match checksum; access rules still enforced. |

## 5. Mandatory real browser scenario

1. Sign in as admin; create synthetic R1, S1, S2 and S3, department; verify no staff administration access.
2. Sign in as R1; create a phone complaint and assign S1/S2 in a single form; record task number.
3. Sign in as S1 in a phone-sized viewport; open My Tasks, start work, enter comment and upload test photo.
4. Sign in as S2; verify shared In Progress state; request reassignment with reason.
5. Sign in as R1; approve S2 replacement with S3; verify history. Sign in as S2 and confirm task and attachment are inaccessible.
6. Sign in as S3; mark resolved with note. Sign in as R1, return with reason; S1 resolves again; R1 verifies and completes.
7. Confirm completed task is read-only; verify timeline and counts; test reopen and re-complete.
8. As R1, create one-time schedule and recurring schedule with assigned users. Use isolated test clock or due-time test fixtures plus actual generator command; view generated task in UI; verify duplicate run does not create another occurrence. Exercise pause and resume UI.
9. Create unassigned tasks; use admin, assigner and staff accounts to pick separate tasks. Verify queue visibility, My Tasks, owner preservation, limited pre-claim access and explicit self-resolution/verification. Test competing picks separately using concurrent requests.
10. Review filtered reports and CSV, notification state, branding, desktop and mobile UI. Run unauthorized direct request checks separately.

Record actual results, browser/tool, viewport, test identifiers and any limits. Production launch must not occur solely on the basis of screenshots or mocked behavior.
