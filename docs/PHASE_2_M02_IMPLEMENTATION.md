# Phase 2: M02 Leads / CRM (PDF pages 2–13)

**Date:** 2026-10-07
**Implementation map:** `docs/PDF_PAGES_1_26_AUDIT.md` §3 (pp. 2–13), §4 (C-1 … C-4), §8 step 2
**Scope:** C-1 (CRM stage + outcome), C-2 (incomplete opportunity), C-3 (inquiry processing), C-4 (tasks), then the M02 pages 2–13 and their `/api/v1` support, in the mandated order 2A → 2L.
**Out of scope (unchanged):** pages 1 and 14–26, M03 (beyond reading visits in the lead file), M05, M06, M07–M12, and every `[ ]` / NEEDS_DECISION value (§16).

How it was run: as in Phase 1, on a byte-for-byte copy of the project (no shell on the developer machine). Every command in §14 ran there, on SQLite (the project's test setup) **and** on MariaDB 10.11 (installed for this phase to verify `->change()`, the correlated sub-queries, the migration round-trip and the full suite). Only the files in the final report were written back. Nothing was reset, reverted, or deleted, and no existing test was removed. Three existing assertions were updated because Phase 2 deliberately changes the behaviour they pinned (§14.3).

---

## 1. C-1: CRM stage + outcome

**Two new, independent axes on `opportunities`. The legacy `status` is kept as it is.**

| Axis | Column | Values | Who writes it |
|---|---|---|---|
| CRM stage | `crm_stage` (default `new`) | `new · contacted · qualified · visit_booked · ready · converted` (PDF p. 3) | Manual stages (`new…visit_booked`): the "change stage" action, **forward only**, skips allowed. `ready`: only through **mark ready** (`markReady`), after checks. `converted`: only when a real application is created (`ApplicationService::createDraft` → `markConverted`). |
| Outcome | `outcome` (default `open`) + `close_reason`, `closed_at`, `closed_by`, `status_before_close` | `open · closed` | **close** (a written reason is required) / **reopen** |

**Rules (in `OpportunityService`):**
- `stageChangeBlocker()` / `allowedCrmStages()` are the single source used by the web UI, the API and the error codes.
- A closed opportunity can't change stage (`OPPORTUNITY_CLOSED`).
- Going backwards, setting `ready`/`converted` by hand, or moving out of `converted` → `INVALID_STAGE_TRANSITION`.
- **Close** needs a non-empty reason (`CLOSE_REASON_REQUIRED`, 422). It is refused while the opportunity has active tasks (`OPPORTUNITY_HAS_OPEN_TASKS`). It keeps the CRM stage and sets the legacy `status` to `rejected` (the existing contract's "closed" value), except when the status is `enrolled`. The previous legacy status is saved in `status_before_close`.
- **Reopen** works on the same row (no duplicate). It restores `status_before_close` and clears the close fields. Reopening an open opportunity → `OPPORTUNITY_NOT_CLOSED`.
- **A visit never advances the CRM stage.** `VisitService` still writes legacy `status = visit`, exactly as before; `crm_stage` is untouched (test `test_completed_visit_does_not_advance_crm_stage`).
- **Converting** doesn't close the opportunity, and nothing closes its tasks.

**Legacy ↔ CRM mapping (final, after reading the existing state machine).**

*At migration time (`0020_01` backfill):*
- an application exists → `converted`;
- otherwise `new` → `new`, `contacted` → `contacted`, `visit` → `visit_booked`, any other status (`applied`/`decision`/`enrolled`/`rejected` with no application row) → `contacted`;
- legacy `rejected` → `outcome = closed`, `close_reason = legacy:status_rejected`, `closed_at = updated_at`.

*At run time:*
- The old endpoint (`PATCH /leads/{id}/status`, `POST /api/v1/leads/{id}/status`) still writes `status` and then calls `syncCrmFromLegacy()`:
  - `contacted` → `contacted`
  - `visit` → `visit_booked`
  - `applied` / `decision` / `enrolled` → `converted`, **only if an application really exists**
  - `rejected` → closed with the legacy marker
  - The CRM stage only moves forward.
- In the other direction, a CRM stage change moves legacy `status` forward only when there is an explicit counterpart: `contacted` / `qualified` → `contacted`, and `visit_booked` → `visit`.
- The legacy marker is displayed as *"أُغلقت بتحويل الحالة القديمة إلى «مرفوض»"* (`close_reason_label`). It is never shown as a raw string.

**Audit:**
- `opportunity.stage_changed`:
  - old: `{crm_stage}`
  - new: `{crm_stage, via: manual|ready|application|legacy_status, branch_id, application_id?}`
- `opportunity.closed`:
  - old: `{outcome, status}`
  - new: `{outcome, close_reason, status, branch_id, via?}`
- `opportunity.reopened`
- `opportunity.assigned`

The actor, time, organization and entity come from `AuditLogService`.

## 2. C-2: an opportunity may be incomplete

**Schema.** Migration `0021_01` makes `opportunities.academic_year_id` and `grade` nullable with `->change()`; it was verified on SQLite and MariaDB. Its `down()` refuses (RuntimeException) while incomplete rows exist, so a rollback can never fail half-way or invent values.

**Validation:**
- Web `POST /leads`, `PATCH /leads/{id}` and API `POST /api/v1/leads`, `PATCH /api/v1/leads/{id}`: year and grade are `nullable`.
- A supplied year must still belong to the organization (`assertAcademicYear` / `exists` scoped by `organization_id`).
- The add-lead dialog says so in its hint.
- `first_name` (the child's first name) stays required (§16).

**Readiness.**
- Mark ready needs a year and a grade (`READY_REQUIRES_ACADEMIC_YEAR` when the year is missing, otherwise `READY_REQUIREMENTS_MISSING`).
- `readinessGaps()` returns the missing fields, and the UI writes them in the disabled reason: *"ممنوع الآن — وسم جاهزًا للتقديم: ناقص قبل الوسم: السنة الدراسية غير محددة …"*.
- **ApplicationService is unchanged**: first save without a year → `CHOOSE_YEAR_FIRST`, and one application per opportunity per year.

**Completeness.** `OpportunityService::completeness()` is the single definition: child first name + grade, from PDF p. 1 ("فرص ببيانات مكتملة … لها طفل وصف"). The web list, the all-columns view, the lead file, the API resource (`completeness`) and the `complete` filter all use it.

**Null safety.** Reports, the dashboard and the resources were checked: `ReportFilter` year filtering simply excludes unknown-year leads, and resources return `null`. Test `test_reports_and_dashboard_handle_null_year_safely` covers every M08 tab plus `campaignResults`, `DashboardService::build`, the web dashboard and the API show.

## 3. C-3: inquiry processing

**Model.** An *inquiry* is the root row: `parent_id IS NULL` and `direction = in`. Follow-ups and replies are children (`parent_id = root`).

| Axis | Where | Values |
|---|---|---|
| Delivery (unchanged) | `inquiries.status` on every message | submitted · delivered · read · failed |
| Processing (new) | `processing_status` on the root only | new · in_progress · replied · closed |
| Waiting (derived, never stored) | `InquiryService::waiting()` / SQL `whereWaiting()` | `us` (last message incoming, **or** last reply failed → `delivery_failed = true`), `guardian` (last message a delivered reply), none (closed) |

New root columns: `assigned_to`, `topic`, `processing_started_at`, `replied_at`, `closed_at`, `closed_by`.

**Backfill** (`0022_01`): incoming roots → `new`, or `replied` when a non-failed outgoing child already exists. Flat legacy rows are **not** re-threaded (that would invent conversations). Outgoing root rows stay `processing_status = null` and are shown as "earlier messages not linked to a conversation".

**Actions** (`InquiryService`):

| Action | Rule | Error code |
|---|---|---|
| assign / assign-me | assignee must be an active member of the org; assign-me never takes another member's inquiry | `ALREADY_ASSIGNED` |
| start | new → in_progress | `INVALID_INQUIRY_TRANSITION` |
| reply | inquiry must be **assigned first**; written as an outgoing child under the author's name | `INQUIRY_ASSIGNMENT_REQUIRED` |
| close | needs a **successful** (non-failed) recorded reply | `INQUIRY_REPLY_REQUIRED` |
| reopen | closed → in_progress on the same row (no second inquiry) | `INVALID_INQUIRY_TRANSITION` |

- **Failed delivery ≠ reply:** a failed reply keeps `in_progress`, waiting stays on "us", and `delivery_failed` is flagged separately in the UI and the API.
- A guardian follow-up on a replied thread keeps "Replied" and flips waiting back to "us" (PDF p. 11).
- `actionStates()` gives each action an allowed flag and a reason, and drives the disabled reasons on pp. 2, 5 and 11.
- **Audit:** `inquiry.created` (now with `parent_id`), `inquiry.assigned`, `inquiry.started`, `inquiry.processing` (→ replied), `inquiry.replied` (`counts_as_reply`), `inquiry.closed`, `inquiry.reopened`.
- The legacy paths (web `POST /leads/{id}/inquiries`, API `POST /api/v1/leads/{id}/inquiries`) now delegate to `InquiryService::addMessage()`. They accept optional `topic` / `parent_id`, and `parent_id` must be a root on the same opportunity. Response shapes are unchanged.

## 4. C-4: tasks

**Table:** `opportunity_tasks` (organization, opportunity, title, notes, `due_at`, status, result, `assigned_to`, `created_by`, started, completed, cancelled and postponed fields with their reasons, `postpone_count`).

**Statuses:** open · in_progress · done · cancelled. No others.

**Rules** (`TaskService`):
- **Assignee = opportunity assignee.** Any `assigned_to` in the input is ignored. Changing the opportunity owner moves active tasks with it (`task.reassigned`). Unassigning an opportunity that has active tasks → `OPPORTUNITY_HAS_OPEN_TASKS`.
- **Create:** refused on a closed opportunity (`OPPORTUNITY_CLOSED`) or an unassigned one (`OPPORTUNITY_UNASSIGNED`).
- **Start:** open → in_progress.
- **Complete:** needs a written result (`TASK_RESULT_REQUIRED`).
- **Postpone:** needs a reason (`TASK_POSTPONE_REASON_REQUIRED`) and a future `due_at` (a validation error otherwise). It increments `postpone_count`.
- **Cancel:** needs a reason (`TASK_CANCEL_REASON_REQUIRED`).
- Done and cancelled tasks are final (`INVALID_TASK_TRANSITION`). **There is no reopen**: neither the PDF nor the existing policy defines one.
- **Buckets** (overdue / today / this_week / later) are derived from `due_at`. They are never stored. `whereBucket()` gives the same answer in SQL. The week start comes from the S01 `week_start` setting (default Sunday).
- **Nothing closes tasks automatically.** Not submitting an application (`test_start_application_from_lead_is_gated_by_ready_and_does_not_close_tasks`), not booking a visit, and not a stage change (`test_no_automatic_task_closing_on_stage_change`).

**`next_follow_up_at` compatibility.**
- The field is **kept and still written** by the existing bulk "follow-up" action and `PATCH` endpoints. It is still read by the M01 dashboard (page 1, outside this phase) and by `nextAction()` as a last fallback.
- Tasks are now the source of follow-up work in M02. Tasks never write `next_follow_up_at`, and nothing is backfilled into tasks from it (that would be fake task data).
- So there are not two competing writers of one fact. The legacy date stays visible in the lead file as "legacy follow-up date (compatibility field)".
- Moving M01 to tasks is a page-1 change, deferred (§17).

**Audit:** `task.created`, `task.started`, `task.completed`, `task.postponed`, `task.cancelled`, `task.reassigned`, each with `opportunity_id`.

## 5. Pages 2–13: implementation status

The **M02 tab bar** follows the PDF: Overview · Leads · Inquiries · Follow-up & tasks · Sources & campaigns. The default tab stays `all` (existing links unchanged). The old stage board stays reachable at `?tab=stages` but is no longer in the bar. `?tab=tasks` still lands on follow-ups. `ReferenceConformanceTest::test_module_tabs_follow_the_reference` was updated accordingly (§14.3).

| Page | Screen | Status | What was built / what is missing |
|---|---|---|---|
| 2 | M02 overview | PARTIAL | **Built:** four KPI cards from `LeadListService::overviewKpis` (new · needs follow-up · upcoming visits · ready), each opening its saved view. "Needs your attention" with four sections (no reply > 24 h, visits to confirm, ready without an application, overdue tasks); every item is a named record with a **real action**: record reply / start / assign (inquiry routes), confirm visit (existing `visits.confirm`, M03 record permission), start application (`leads.application.start`), complete/postpone/cancel task. A done item leaves the list because its cause is gone. **Missing:** the global header button "بدء طلب تقديم" (needs a lead picker). |
| 3 | Leads list | PARTIAL | **Built:** 9 saved views with live counts (all, new, needs follow-up, qualified, visit booked, ready, converted, no reply, overdue); filters inside the chosen view; CRM stage + outcome column; completeness badge; potential-duplicate indicator (no merge); next action from tasks; "Assign to me" and "Start application" with the "ممنوع الآن — …" line; distribution panel (open/closed = total; converted/unassigned are slices); conversion-rule panel; existing bulk, preview and export kept; invalid filters still refused (Phase 1 S-3/S-4) and new `crm_stage`/`outcome`/`complete` validated. **Missing:** entry-date filter; child-unknown leads (`first_name` still required, §16); merge (§16). |
| 4 | All columns | COMPLETE | The same query, views, filters, scope, authorization and 8-per-page pagination (`?cols=all`); 11 columns in a horizontally scrolling region; per-row "Assign to me" / "Start application" with disabled reasons written out. Tested in `M02PagesTest`, plus the N+1 test. |
| 5 | Inquiries | PARTIAL | **Built:** seven view chips with counts (open, new, in progress, replied, closed, waiting on us, waiting on guardian); delivery-status, owner, branch and search filters; columns client, topic, channel, received, last reply, owner, status · waiting; "delivery failed" shown separately from waiting; per-row and selected-panel actions (assign to me, assign, start, record reply, close, reopen) with combined disabled reasons; status panel and "needs action" panel computed by the same rules. **Missing:** header "Export" and "New inquiry" buttons (new inquiries are created from the lead file). |
| 6 | Follow-up & tasks | PARTIAL | **Built:** the real task list with views and counts (open, overdue, today, this week, later, done, cancelled, all); owner and branch filters; columns task, opportunity, due bucket + date, owner ("same as opportunity owner"), status, result; actions start/complete/postpone/cancel with validation; due, full-record and **computed** rules panels; a "create task" dialog limited to open, assigned opportunities. **Missing:** "task type" filter (no task type in the PDF data model, and the PDF marks these filters as inert); export. |
| 7 | Campaign results | PARTIAL / NEEDS_DECISION | **Built:** `ReportService::campaignResults()` (one aggregate query per table, scoped by branch). Draft campaigns are excluded. Columns: package, run status, leads (links to the filtered list), qualified, visits booked/done, drafts/submitted, accepted/enrolled, enrolment rate (`—` when there are no leads), overdue follow-up. Totals, unattributed row, counting-units / attribution / quality panels. **Pending:** attribution model and window stay `[ ]` (only the existing `campaign_id` and config are used); package price stays `[سعر الباقة]`; the PDF's filter row (marked "not built in this version") and export are not built. |
| 8 | Lead file · Application | PARTIAL / NEEDS_DECISION | ApplicationService is unchanged (year before first save, one per year, accept ≠ enrolled, interviews, documents). New "Start application" action from M02 (ready-only, via `createDraft`). "Submit on behalf of guardian `[ ]`" is shown only as the existing pending policy. The document list is still org-level S04 (per-branch × grade × year policy is M04/S04 work). |
| 9 | Lead file · Overview | PARTIAL | **Built:** CRM stage, outcome, close reason (with who/when), readiness state or missing fields, completeness, assignee, branch, source/campaign, year and grade ("غير محدد" when null), next action, journey summary (threads, visits, tasks, application), timestamped authored internal notes (new `opportunity_notes`; the legacy `notes` field shown as "previous note", not deleted). Actions: mark ready, start application, change assignee, close (confirmation dialog with required reason) / reopen, change stage (forward only), add note, create task; disabled reasons written. **Missing:** call logging, preferred language, programs of interest, conversion point, team (no data model, §16/§17). |
| 10 | Lead file · Activity | PARTIAL | The existing real timeline plus every new event: stage changed (from → to), closed with reason, reopened, assignee changed, note added, inquiry assigned/started/replied (failed flagged)/closed/reopened, task created/started/completed/postponed/cancelled/reassigned, application started. All from `audit_logs`, filtered by organization; nothing invented. **Missing:** logged calls with duration; "conversion point not recorded" (no field). The PDF itself marks this page's filters as inert. |
| 11 | Lead file · Inquiries | COMPLETE | Each thread with topic, channel, last message and direction, owner, processing status, waiting side and failed-delivery flag, full message list; actions assign to me / assign / start / record reply / close / reopen and "create follow-up task" (pre-filled title); status-rules panel; legacy unthreaded messages listed separately. |
| 12 | Lead file · Visits | PARTIAL (M03-deferred) | The existing `VisitService` list and booking are unchanged, plus the "visit is optional and doesn't advance the lead" note. M03 rules (attendance only after the appointment, reschedule with history, availability) are Phase-3+ work, as instructed. |
| 13 | Lead file · Tasks | COMPLETE | All of the opportunity's tasks (title, notes, owner, due bucket and date, postponement count and reason, status, result), create task (disabled with reason when closed or unassigned), start/complete/postpone/cancel, completion-rule panel ("submitting the application doesn't close tasks"). |

The shared UI states are present on every page and are rendered through the Phase 1 components (`x-state-empty`, `x-state-filtered-empty`, `x-error-summary`, `x-status-badge`, `x-action-button`, `x-confirmation-dialog`, `x-form-field`, `x-pagination`):
- **empty**
- **filtered-empty**
- **validation error**: a new `m02` error bag; a rule violation returns to the same page with the reason
- **permission denied**: `errors.permission`, 403
- **conflict**: business-rule codes, shown in the error summary and a toast
- **loading**: server-rendered pages; the component skeletons are reused

## 6. Routes added / changed

**Web: added** (all `module:M02` on the route; `m02.record` + organization + branch scope inside `LeadActionController`):

| Method | URI | Name |
|---|---|---|
| PATCH | `/leads/{opportunity}/stage` | `leads.stage` |
| POST | `/leads/{opportunity}/ready` | `leads.ready` |
| POST | `/leads/{opportunity}/close` | `leads.close` |
| POST | `/leads/{opportunity}/reopen` | `leads.reopen` |
| PATCH | `/leads/{opportunity}/assignee` | `leads.assign` |
| POST | `/leads/{opportunity}/assign-me` | `leads.assign_me` |
| POST | `/leads/{opportunity}/notes` | `leads.notes.store` |
| POST | `/leads/{opportunity}/application/start` | `leads.application.start` (`module:M04` + `m04.record`) |
| POST | `/leads/{opportunity}/tasks` | `leads.tasks.store` |
| POST | `/leads/{opportunity}/tasks/{task}/{start\|complete\|postpone\|cancel}` | `leads.tasks.action` |
| POST | `/leads/{opportunity}/inquiries/{inquiry}/{assign-me\|assign\|start\|reply\|close\|reopen}` | `leads.inquiries.action` |

**Web: changed (no URL or name changes):**
- `GET /leads` gained tabs `overview` and the restyled `inquiries`/`followups`/`campaigns`, plus params `view`, `cols`, `crm_stage`, `outcome`, `complete`, `inquiry`.
- `POST /leads`, `PATCH /leads/{id}`, `PATCH /leads/{id}/status`, `POST /leads/{id}/inquiries` and `POST /leads/bulk` now require `m02.record` (§10). Store and update accept a null year/grade; store-inquiry accepts `topic` / `parent_id`.

**API: added** (under the existing `api.module:M02` group):
- `GET /api/v1/leads/overview`
- `GET /api/v1/leads/tasks`
- `GET /api/v1/leads/campaign-results`
- `POST /api/v1/leads/{id}/stage`, `ready`, `close`, `reopen`, `assign`, `assign-me`
- `GET` and `POST /api/v1/leads/{id}/notes`
- `POST /api/v1/leads/{id}/application/start` (+ `api.module:M04`, `m04.record`)
- `GET` and `POST /api/v1/leads/{id}/tasks`
- `POST /api/v1/leads/{id}/tasks/{task}/{start|complete|postpone|cancel}`
- `POST /api/v1/leads/{id}/inquiries/{inquiry}/{assign|assign-me|start|reply|close|reopen}`

**API: changed:** no URL or field removed (§9).

## 7. Migrations

All five are new, additive and reversible. Rollback was verified on SQLite and MariaDB; the backfill was verified on both.

| Migration | Does | Indexes |
|---|---|---|
| `0020_01_00_000000_add_crm_stage_and_outcome_to_opportunities_table` | `crm_stage`, `outcome`, `close_reason`(500), `closed_at`, `closed_by` FK, `status_before_close`, `ready_at`, `ready_by` FK + backfill (§1) | `[organization_id, crm_stage]`, `[organization_id, outcome]`, `[organization_id, assigned_to]` |
| `0021_01_00_000000_make_opportunity_year_and_grade_nullable` | `academic_year_id`, `grade` → nullable (`down()` refuses while incomplete rows exist) | — |
| `0022_01_00_000000_add_processing_to_inquiries_table` | `processing_status`, `assigned_to` FK, `topic`(160), `processing_started_at`, `replied_at`, `closed_at`, `closed_by` FK + backfill (§3) | `[organization_id, processing_status]`; `assigned_to` and `parent_id` only where the driver doesn't already index foreign keys (SQLite) — on MySQL the FK index is reused, and `down()` drops FKs first (a MariaDB rollback failure was found and fixed this way) |
| `0023_01_00_000000_create_opportunity_tasks_table` | `opportunity_tasks` | `[organization_id, status, due_at]`, `[opportunity_id, status]`, `[assigned_to, status]` |
| `0024_01_00_000000_create_opportunity_notes_table` | `opportunity_notes` (organization, opportunity, body, `created_by`) | `[opportunity_id, created_at]` |

No migrations for M03 availability, M05 fee versions or M06 snapshots. No shipped migration was edited.

## 8. Services

**New:**
- **`TaskService`:** vocabulary, buckets (PHP + SQL), branch-scoped query (fail-closed on `[]`), create/start/complete/postpone/cancel, follow the opportunity owner, `allowedActions()`.
- **`InquiryService`:** thread messages, waiting derivation (PHP + SQL), successful reply, `actionStates()`, addMessage/assign/start/recordReply/close/reopen.
- **`LeadListService`:**
  - saved views, view counts, distribution, overview KPIs and attention lists
  - row-action blockers (assign to me, start application, mark ready, close)
  - task counters and the computed rules panel
  - inquiry views and counters

**Changed:**
- **`OpportunityService`:**
  - CRM stage vocabulary and actions (change stage, mark ready, mark converted, close, reopen, assign)
  - readiness gaps, completeness, potential duplicates, notes
  - legacy status → CRM sync
  - `create()` allows an incomplete lead; `update()` routes `assigned_to` through `assign()` (still listed in the `opportunity.updated` audit, for compatibility)
  - `addInquiry()` delegates to `InquiryService`
  - `nextAction()` now considers tasks and readiness; `outcome()` reads the stored outcome
- **`ApplicationService`:** one line, after `createDraft` → `markConverted` (invariants unchanged).
- **`ReportService`:** `campaignResults()` (§5 p. 7).

## 9. Models

- **New:** `OpportunityTask` (bucket, status label/colour, `isActive`) and `OpportunityNote`.
- **`Opportunity`:**
  - fillable and casts for the new fields
  - relations `tasks`, `internalNotes`, `closer`
  - `isClosed()`
  - accessors `crm_stage_label`, `crm_stage_color`, `close_reason_label`
- **`Inquiry`:**
  - processing fields
  - `scopeThreads`, `isThread()`
  - relations `messages`, `assignee`, `parent`
  - accessor `processing_status_label`

## 10. API changes

**Preserved:** every existing URL, method, field and behaviour of `/api/v1`. That includes **`opportunities.status`** (and `status_label`, `status_order`, `is_terminal`, `allowed_transitions`, `next_follow_up_at`), `inquiries.status` as the delivery state, and the legacy tab names and counters on `GET /leads`. It stays on `/api/v1`; there is no v2.

**Added fields:**
- **`OpportunityResource`:** `crm_stage`, `crm_stage_label`, `crm_stage_color`, `crm_stage_order`, `outcome`, `close_reason`, `close_reason_label`, `closed_at`, `closed_by`, `ready_at`, `completeness{complete, missing[]}`, `reference`.
- **`InquiryResource`:** `is_thread`, `processing_status`, `processing_status_label`, `topic`, `assigned_to`; and on threads only `waiting`, `delivery_failed`, `actions{assign_self, start, reply, close, reopen: {allowed, reason}}`.
- **New `TaskResource`:** includes a derived `bucket` and `allowed_actions`.
- **`GET /leads/{id}` adds:** `tasks`, `notes`, `allowed_crm_stages`, `action_blockers` (machine codes), `next_action`.
- **`GET /leads` adds:**
  - params `view`, `crm_stage`, `outcome`, `complete`, `inquiry_view`; an invalid value → 422, never silently ignored
  - meta `view`, `view_counts`, `distribution`, and `inquiry_counters` on the inquiries tab

**Changed behaviour (deliberate, additive or relaxing):**
- **Lead create no longer requires a year or grade (C-2).** A client that always sends them is unaffected.
- **Assignment validation.** Assigning through `PATCH` now checks the assignee is **active** and in the organization (it was "exists in the organization"), and unassigning with open tasks returns 409.
- **Closing via legacy `rejected` is refused while tasks are open.** Setting status `rejected` through the legacy endpoint returns 409 `opportunity_has_open_tasks` when the lead has open tasks; before Phase 2, tasks didn't exist.

**ErrorCode (all for implemented rules):**
- `invalid_stage_transition`
- `opportunity_closed`
- `opportunity_not_closed`
- `close_reason_required` (422)
- `opportunity_has_open_tasks`
- `ready_requires_academic_year`
- `ready_requirements_missing`
- `application_requires_ready`
- `already_assigned`
- `opportunity_unassigned`
- `inquiry_assignment_required`
- `inquiry_reply_required`
- `invalid_inquiry_transition`
- `task_result_required` (422)
- `task_postpone_reason_required` (422)
- `task_cancel_reason_required` (422)
- `invalid_task_transition`

Conflict codes return 409 (`CONFLICT_CODES`). Messages are in `lang/{ar,en}/api.php`. Clients read `errors[].code`; they never need to match Arabic text.

## 11. OpenAPI changes

- Regenerated with `php artisan api:openapi --pretty`; the file's original trailing CRLF was kept. It now covers 122 paths and 151 operations.
- **Additions:** the 18 new operations, plus the new validation rules and params on index, store, update and store-inquiry.
- **Relaxations:** `academic_year_id` and `grade` are no longer required on lead create.
- `php artisan api:openapi --check` → *"العقد مطابق للتطبيق"*, and `OpenApiSpecTest` passes.

## 12. Permissions

- **No new permission was created or granted to any role.** The existing keys are used: `m02.screen` to view, `m02.record` to act; `m04.record` for "start application"; and `m03.record`, checked by the existing `visits.confirm`, for "confirm visit".
- **Web M02 writes now require `m02.record`:**
  - every new action;
  - **and** the existing `POST /leads`, `PATCH /leads/{id}`, `PATCH /leads/{id}/status`, `POST /leads/{id}/inquiries` and `POST /leads/bulk`.
- Before this, a screen-only user could change leads from the web, though not from the API (audit S-5, closed for M02 here; S-5 in other modules remains).
- A view-only user sees the actions disabled, with *"صلاحيتك على الوحدة عرض فقط"*.
- **Fix:** the web record-scope check compared branch IDs strictly against a scope that can be stored as strings. It is now normalized to integers, so branch-scoped users can open their own records.

## 13. Audit events

- **Opportunity:**
  - `opportunity.stage_changed`
  - `opportunity.closed`
  - `opportunity.reopened`
  - `opportunity.assigned`
  - `opportunity.note_added` — the note body is **not** copied into the audit
  - `opportunity.created` — now includes `crm_stage`
- **Inquiry:**
  - `inquiry.created` — now includes `parent_id`
  - `inquiry.assigned`
  - `inquiry.started`
  - `inquiry.processing`
  - `inquiry.replied`
  - `inquiry.closed`
  - `inquiry.reopened`
- **Task:**
  - `task.created`
  - `task.started`
  - `task.completed`
  - `task.postponed`
  - `task.cancelled`
  - `task.reassigned`

All go through `AuditLogService` (no second audit system). The activity timeline (web and API) now includes task-entity events and filters audit rows by organization.

## 14. Tests

### 14.1 New tests (7 files, 48 tests, `tests/Feature/M02/`)

| File | Covers |
|---|---|
| `CrmStageAndOutcomeTest` (13) | C-1 transitions, ready requirements, conversion only through an application, close reason, reopen without duplicates, open-task block, legacy sync both ways, legacy `applied` without an application, cross-org assignee, duplicate indicator, notes not copied into the audit, **a visit doesn't advance the stage** |
| `TaskServiceTest` (6) | creation rules, assignee = opportunity assignee, result/reason rules, start/postpone/complete/final states, derived buckets + SQL equivalence + postpone keeps the total, fail-closed scope, owner follow, no auto-close on stage change |
| `InquiryProcessingTest` (5) | new/waiting, assignment before reply, failed ≠ reply, close needs a successful reply, reopen without duplicates, guardian follow-up, parent from another opportunity refused, action states with reasons |
| `LeadCrmApiTest` (9) | stable legacy fields + new fields, incomplete create/complete through the API, every new endpoint and its ErrorCode, start-application gating, cross-tenant 404, cross-branch 403, screen-only 403 |
| `LeadWebActionsTest` (8) | C-2 list (3 create variants, display, update, application year rule, existing complete leads, null-year reports and dashboard), CRM actions + activity events, start application + "submission doesn't close tasks", inquiry actions, screen-only denial, cross-branch / cross-tenant / foreign-task refusal |
| `M02PagesTest` (6) | every tab and view renders; overview KPIs and attention actions; saved views, duplicates, all-columns disabled reasons; tasks page panels and actions; campaign results units and pending attribution; lead-file tabs |
| `M02QueryCostTest` (1) | the list, all-columns, inquiries and tasks pages don't grow in query count with rows |

### 14.2 Results

See the final report. `php artisan test` → **928 passed**. The full suite also ran on **MariaDB 10.11**: 926/928 passed. The 2 failures are pre-existing **M07/M10** test bugs (`assertDatabaseHas('audit_logs', ['subject_id' => …])` on a column that doesn't exist). SQLite hides them because it treats unknown double-quoted identifiers as strings. They are not M02 and were not changed.

### 14.3 Existing assertions updated (documented, none removed)

- **`LeadsTest::test_store_requires_required_fields_and_valid_branch`:** `grade` is no longer required (C-2). Now asserts there is no `grade` error.
- **`Api\LeadApiTest::test_creating_a_lead_names_every_field_it_found_missing`:** same reason (`academic_year_id`, `grade`).
- **`ReferenceConformanceTest::test_module_tabs_follow_the_reference`:** the M02 bar now follows PDF pp. 2–7 (`overview, all, inquiries, followups, campaigns`). `test_every_lead_and_visit_tab_renders` also renders `overview`; `stages` and `tasks` are still rendered.

## 15. Performance considerations

- **Indexes** (§7) cover:
  - organization + CRM stage
  - organization + outcome
  - organization + assignee
  - inquiry organization + processing status, assignee, parent
  - task organization + status + due, opportunity + status, assignee + status
  - notes by opportunity and time
- **Every list page eager-loads what its rows use:**
  - **Leads list:** branch, year, assignee, campaign, upcoming visits, applications, active tasks, inquiry count.
  - **Inquiries:** opportunity.branch, assignee, messages.
  - **Tasks:** opportunity.branch, assignee.
  - **Duplicates:** one query per page.
  - **Campaign results:** one aggregate query per table.
  - `M02QueryCostTest` pins this.
- **Counters are `COUNT` queries,** not loaded rows:
  - 9 view counts, 7 inquiry views + 4 "needs action", 8 task counters + 4 rules;
  - all bounded and indexed.
- **Waiting is a correlated sub-query** on `inquiries` (verified on MariaDB). At very large volumes, a stored "last message" pointer could replace it; not needed now.
- The activity timeline caches user names per request.

## 16. Unresolved decisions (not invented; documented)

| # | Decision | Current behaviour |
|---|---|---|
| D-1 | **Close-reason vocabulary** (no list in the PDF or settings) | free text, required, max 500 |
| D-2 | **Merge policy** for potential duplicates ("ادمج بصلاحية") and "track as a different opportunity with a written reason" | indicator only, no merge, no delete; matching = organization + branch + grade + phone + child first name (case-insensitive) |
| D-3 | **Child-unknown leads** (PDF p. 3 shows "الطفل غير محدد") | `first_name` stays required; C-2 relaxes only year and grade, as the task asked |
| D-4 | Should the **existing application form** (lead file p. 8, `POST /api/v1/applications`) also require the `ready` stage? | Only the new M02 "start application" action requires `ready` (`application_requires_ready`); ApplicationService and the existing form are unchanged |
| D-5 | **Attribution model and window** `[ ]` | existing `campaign_id` + config only; shown as `[ … — not approved ]` |
| D-6 | **Package price** | `[سعر الباقة]`; not part of M02 calculations |
| D-7 | **Guardian proxy** `[ ]` (p. 8) | the existing pending policy display, no new behaviour |
| D-8 | **Task reopen** | not supported (not defined anywhere) |
| D-9 | Postponement and cancellation **reason vocabularies** ("تُضبط في الإعدادات · قواعد العملاء", M11) | free text required; the settings screen is M11 |
| D-10 | "Postponed in this session" (p. 6 rules panel) | shown as "active tasks postponed at least once" (a session concept isn't defined) |

M03 availability, the M05 reservation policy, M06 decisions and M07–M12 are untouched.

## 17. Intentionally deferred items

- **Call logging** ("تسجيل مكالمة" with duration, p. 9/10). There is no data model; no fake button was added. The existing `tel:` link stays.
- **Lead fields:** preferred language, programs of interest, conversion point and team (p. 9). These need data-model decisions.
- **M01 dashboard (page 1)** still counts `next_follow_up_at` for "overdue tasks". Moving it to `opportunity_tasks` is a page-1 change.
- **Header extras:**
  - global "Start application" on p. 2
  - "New inquiry" and "Export" on p. 5
  - "Export" on p. 6
  - entry-date filter on p. 3
- **The p. 7 filter row:** the PDF says it is not built in this version.
- **M03 rules on the visits tab** (attendance timing, reschedule history, cancel reason). That is Phase 3.
- **S-5 for modules other than M02** (screen-only writes on other web routes).
- **Device rebuild.** New Tailwind classes are used, so run `npm run build` on the device after deploying.
- **Pre-existing M07/M10 test bugs** found on MariaDB (§14.2).
