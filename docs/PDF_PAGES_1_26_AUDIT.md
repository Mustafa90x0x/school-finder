# PDF Pages 1–26 Audit: «School Finder — لوحة المؤسسة» vs. current Laravel 12 project

**Phase:** 0, read-only audit. No application code, migration, test or config was changed.
**Date:** 2026-10-06
**Source of truth:** `School_Finder___لوحة_المؤسسة.pdf` as attached to the task (27 pages, 36.6 MB). Page 27 is the marketing landing page and is out of scope.
**Project:** `C:\wamp64\www\School Finder`

> ⚠️ **Reference-version warning.** The project root holds `School Finder — لوحة المؤسسة.pdf` at **757 KB**. The attached source of truth is **36.6 MB**, so they are different files. Earlier conformance work (`docs/REFERENCE_CONFORMANCE.md`) followed the root copy plus `لوحة المؤسسة — ملف التسليم للمطوّر.pdf` (the developer handoff). Several conflicts below come from that difference. **Decision needed:** confirm the attached PDF overrides both older references wherever they disagree.

---

## 0. How this audit was run

| Step | Result |
|---|---|
| Shell on the user's machine | Unavailable (the Cowork VM failed to start). All **425 source files** (`app`, `bootstrap`, `config`, `database`, `lang`, `resources`, `routes`, `tests`, `docs`, `composer.lock`, `public/build/manifest.json`) were copied byte-for-byte into an isolated scratch workspace. `composer install` was run there from the project's own `composer.lock`. |
| `.env` | **Not copied** because it holds secrets. A scratch `.env` was built from `.env.example` with SQLite. |
| `php artisan about` | Laravel **12.69.2**, PHP 8.3.6, Livewire 4.4.6, locale `ar`, **timezone `UTC`** (see S-6) |
| `php artisan route:list --except-vendor` | **244 routes**: 135 under `/api/v1` and 109 web routes (including auth) |
| `php artisan migrate` + `migrate:status` | **All 39 migrations ran** on a fresh SQLite database (batch 1). None pending, none failing. *(Corrected in Phase 1: an earlier version of this audit said 42.)* |
| `php artisan view:cache` | ✅ All Blade templates compile |
| `php artisan api:openapi --check` | ✅ "العقد مطابق للتطبيق (108 مسار، 135 عملية)", so the OpenAPI contract matches |
| `php artisan test` | ✅ **818 passed (5,993 assertions)**, 0 failed, 49.5 s. *Caveat:* the first run had **397 failures**, all `401` at `POST /api/v1/auth/login`. The API tests log in as the seeded admin with password `password`, but the seeder reads `SF_ADMIN_PASSWORD` from `.env` (default `changeme123`). The suite only passes when the local `.env` sets `SF_ADMIN_PASSWORD=password`. `phpunit.xml` does not pin it, so the tests depend on the environment (see T-1). |
| Git | `.git/logs/HEAD` shows **a single commit**: `1cd87c0 "Baseline: existing project state before Phase 1 (subscription warnings)"`. Most files have modification times after it, so there are substantial **uncommitted changes**. `git status`/`git diff` could not be run without a shell on the machine. **Nothing was reset, checked out or overwritten.** |
| Behaviour probes | 5 throwaway feature tests ran **only in the scratch copy** to confirm suspected defects (results in §6). They were deleted afterwards and never reached the project. |

---

## 1. What pages 1–26 actually cover

| Pages | Module | Screens |
|---|---|---|
| 1 | **M01** | Dashboard |
| 2–7 | **M02** | Overview · Leads list · All columns · Inquiries · Follow-up & tasks · Campaign results |
| 8–13 | **M02 lead file** | Application tab · Overview · Activity · Inquiries · Visits · Tasks |
| 14–17 | **M03** | Calendar · Visit list · Visit detail · Availability |
| 18–21 | **M05** | Seat matrix · Seat reservations · Fee guide · Discounts & scholarships |
| 22–26 | **M06** | Overview · Basic data · Branches · Education & programs · Facilities & services |

**Not represented by any screen in pages 1–26:**
- **M04** standalone screens. M04 appears only as the "new application" tab inside the lead file (p. 8) and as dashboard and cross-module counters.
- M06 tabs Media · Preview & publish · Reviews · Followers · Publish history. They appear only as tab labels.
- **M07, M08, M09, M10, M11, M12** have no screens. They appear only as sidebar entries, dashboard cards, the M02 campaign-results screen (p. 7), and "who owns what" cross-references.

➡️ Sections 14–19 of the task brief (M07–M12) have **no PDF pages 1–26 to implement against**. This audit lists only the cross-module dependencies those pages create (attribution version, settings consumers, permissions, branch registry). **NEEDS_DECISION:** should M07–M12 stay out of this task's scope, or is there another reference for them?

Every page also shares a **shell**: a sidebar with 11 modules in 3 groups, an "[اسم المؤسسة]" organisation switcher and "المساعدة والدعم"; plus a top bar with breadcrumb, global search ("ابحث بالاسم أو الهاتف أو رقم الطلب أو الحملة") and the academic-year switcher.

---

## 2. Current architecture (as found)

- **Stack:** Laravel 12, Breeze (web auth) with a custom bearer-token API (`api_tokens`, `TokenService`, `EnsureApiToken`), Blade + Tailwind + Alpine, Livewire installed. Vite assets: IBM Plex Sans Arabic + Readex Pro.
- **Layering:** Controller → (inline `Validator::make`) → Service → Model → `AuditLogService`. **There are no Form Requests in `app/Http/Requests`** apart from Breeze's `LoginRequest`/`ProfileUpdateRequest`. Validation lives inline in controllers.
- **Domain errors:** `DomainRuleViolation extends ValidationException` with a stable `ErrorCode`. The web layer redirects back with errors, and the API maps it to an `ApiEnvelope` error (409 by default).
- **Module gate:** `module:Mxx` middleware → `PermissionScopeService::canViewModule()` (key `mNN.screen`). Five levels are seeded per module: `screen · record · link · export · document`. Extra keys: `m09.roles.manage`, `m09.members.manage`, `m09.scope.manage`, `m09.audit.view`, `m11.settings.manage`.
- **Tenant/branch scope:** `organization_id` on every domain table. Branch scope lives in `role_user.branch_scope` (JSON), where **`null` means all branches**. Web controllers each carry their own `canAccessRecord()` + `scopeBranches()`. The API uses the `ResolvesScope` concern.
- **Catalog:** `config/schoolfinder.php`: 12 modules, 3 groups, stage/status vocabularies, and pending values held in `[ ]` comments.
- **Services (19):** Application, AuditLog, Billing, Campaign, ClamAv*, Comms, Currency, Dashboard, DocumentFile/Scanner, Opportunity, OrgDraft, Org, PermissionScope, Report, Seat, Setting, SubscriptionLimitWarning, Team, Token, Visit.
- **API:** `/api/v1` (135 operations, OpenAPI spec at `public/openapi.json`, consumed by Flutter). M01 is gated by `api.module:M01`.

### Web routes relevant to pages 1–26

| Module | Routes |
|---|---|
| M01 | `GET /dashboard` (**auth + verified only; no `module:M01`**) |
| M02 | `GET/POST /leads`, `GET /leads/export`, `POST /leads/bulk`, `GET/PATCH /leads/{opportunity}`, `PATCH /leads/{opportunity}/status`, `POST /leads/{opportunity}/inquiries`, `POST /leads/{opportunity}/application` (module:M04) |
| M03 | `GET /visits`, `GET /visits/export`, `POST /visits`, `PATCH /visits/{visit}/confirm`, `/complete`, `/cancel` |
| M04 | `/applications` index/export/store/show/update/status/decision/interviews/documents/register |
| M05 | `GET /seats`, `POST /seats/capacities`, `PATCH /seats/capacities/{capacity}`, `POST /seats/fees` |
| M06 | `GET /organization`, profile/draft/publish/unpublish/submit-review, branches store/toggle, programs store/toggle, facilities store/toggle, media, reviews, followers |

### Views relevant to pages 1–26
`dashboard.blade.php`; `leads/index` (tabs: all · inquiries · followups · campaigns · stages), `leads/show` (tabs: overview · activity · inquiries · visits · tasks · application); `visits/index` + `_calendar`, `_list`, `_availability`, `_book`, `_dialog`; `seats/index` (capacity · reservations · fees · discounts); `organization/index` + 10 tab partials.
Components that already exist: `page-header`, `stat-card`, `tabs`, `badge`, `card`, `modal`, `breadcrumbs`, `state-empty`, `state-filtered-empty`, `state-error`, `state-loading`, `state-permission`, `state-conflict`, `toast`, `unsaved-bar`, `skeleton`, `icon`, `sidebar(-nav)`, `topbar`, `mobile-nav`. **Missing:** DataTable, FilterBar, StatusBadge (only a generic `badge`), ActionButton-with-disabled-reason, ConfirmationDialog, FormField, ErrorSummary, Pagination, PermissionGate.

### Database support (tables relevant to pages 1–26)
`organizations` (+profile columns, `is_published`, `published_rev`, `review_requested_*`), `branches`, `academic_years`, `opportunities` (+`campaign_id`), `inquiries`, `applications` (+decision, `seat_hold_until`, `registration_number`, `registered_at`, `hold_expired_at`), `application_documents`, `interviews`, `visits` (+`type`, `confirmed_at`), `capacities`, `fees`, `organization_programs/facilities/media/reviews/followers/publish_logs`, `ads_campaigns` (+targeting, package, payment), `organization_settings`, `readiness_steps`, `audit_logs`, `role_user.branch_scope`.

**No table exists for:** tasks · lead activities/notes/calls (activity is rebuilt from `audit_logs` + inquiries + visits) · inquiry assignment/topic/processing status · lead close reason · visit reschedule history · branch working hours / coordinators / excluded periods / booking pause · seat reservation entity (number, extension) · fee versions / approval / fee items metadata · discount & scholarship rules / entitlements · published profile snapshot · branch public profile · program curriculum/languages/branches · facility branch scope · transport lines · attribution definition versions.

---

## 3. Page-by-page audit table

Status legend: **COMPLETE** · **PARTIAL** · **MISSING** · **CONFLICT** · **NEEDS_DECISION**. No page qualifies as COMPLETE under the task's 10-point definition.

| PDF Page | Screen | Existing Route | Existing Controller | Existing View | Existing Service | DB Support | Status | Gap |
|---|---|---|---|---|---|---|---|---|
| 1 | M01 Dashboard (الرئيسية) | `dashboard` | `DashboardController@index` | `dashboard.blade.php` | `DashboardService` (+`ReportService::campaigns`) | opportunities, inquiries, applications, visits, capacities, ads_campaigns | **PARTIAL** | Real, scoped numbers ✅. **No `module:M01` gate on web** (probe: 200 without `m01.screen`; the API *is* gated). No "جودة التشغيل" card. "مهام متأخرة" counts `next_follow_up_at`, not tasks. "إنشاء مهمة" only links to the follow-ups list (no task can be created). Pipeline buckets (new/contacted/applied/closed=rejected) don't match the PDF's CRM stages and "أُغلقت مع سبب". No branch selector (scope label only). Global search is a toast stub. |
| 2 | M02 Overview (نظرة عامة) | — (`leads.index` has no overview tab) | — | — | — | partial | **MISSING** | No overview tab. The 4 KPI cards (new / needs follow-up / upcoming visits / ready to apply) and the 14-item "يحتاج انتباهك" action list with inline actions (record reply, confirm visit, start application, complete task) don't exist. "Ready to apply" has no stage. |
| 3 | M02 Leads list (العملاء المحتملون) | `leads.index?tab=all` | `LeadController@index` | `leads/index` | `OpportunityService` | opportunities | **PARTIAL** | List, search, filters, 8/page pagination, quick preview and bulk ✅. Saved views (new · needs follow-up · **qualified** · visit booked · **ready** · **converted** · **no reply** · overdue) don't exist. CRM stage and outcome (open/closed-with-reason) are not separate. No "تطابق محتمل" duplicate detection or merge. No data-completeness column. **Invalid `branch`/`status`/`source` filters are silently dropped** (probe: `?branch=999999&status=bogus` returns the full first page). No `per_page`. |
| 4 | M02 All columns (كل الأعمدة) | — | — | — | — | opportunities | **MISSING** | No 11-column, horizontally scrolling view on the same records, views and filters. No "إسناد لي" row action or disabled-reason line ("ممنوع الآن — …"). |
| 5 | M02 Inquiries (الاستفسارات) | `leads.index?tab=inquiries`, `POST leads.inquiries.store` | `LeadController@index/@storeInquiry` | `leads/index` | `OpportunityService::addInquiry` | inquiries (channel, direction, status, content, sent_by, sent_at, parent_id) | **CONFLICT** | `inquiries.status` holds **delivery** states (submitted/delivered/read/failed). The PDF needs **processing** states (جديد/قيد المعالجة/تم الرد/مغلق) plus a *derived* waiting axis. Missing: per-inquiry assignee ("مسؤول الرد"), topic, assign / start processing / record reply / close / reopen actions, the rules "no close without recorded reply", "assign before reply" and "failed delivery ≠ reply", and the status / needs-action side panels. |
| 6 | M02 Follow-up & tasks (المتابعة والمهام) | `leads.index?tab=followups` (`tasks` redirects here) | `LeadController@index` | `leads/index` | — | **none** | **MISSING** (+CONFLICT) | **No task entity.** Earlier work deliberately merged "tasks" into `next_follow_up_at`. The PDF needs tasks with an opportunity, assignee = opportunity assignee, due bucket (overdue/today/this week/later), status (open/in progress/done/cancelled), required result, postpone with reason, cancel with reason, history, and computed rule counters. |
| 7 | M02 Campaign results (المصادر والحملات) | `leads.index?tab=campaigns` | `LeadController@index` | `leads/index` | `CampaignService`, `ReportService` | ads_campaigns (+package), opportunities.campaign_id | **PARTIAL** / **NEEDS_DECISION** | Leads per campaign from `campaign_id` ✅. Missing columns: qualified, visits booked/done, drafts/submitted, accepted/enrolled, enrollment rate, overdue follow-up, and the counting-units legend. Draft and failed campaigns are not excluded explicitly. **Attribution model and window `[ ]` have no versioned, effective-dated store** (only env/config `definition_version`). |
| 8 | Lead file › Application tab (التقديم) | `POST leads.application.save` (module:M04) | `LeadController@saveApplication` | `leads/show` (tab application) | `ApplicationService::createDraft` | applications (unique opportunity+year) | **PARTIAL** | ✅ Academic year required before first save (`CHOOSE_YEAR_FIRST`). ✅ One application per opportunity per year. ✅ Number shown as `A-YYYY-NNNN`, derived from id. Gaps: document list comes from org-level S04 settings, not "policy per branch × grade × year". The readiness checklist (4 missing items) needs checking against the PDF. "الإرسال نيابة عن ولي الأمر [ ]" is pending. |
| 9 | Lead file › Overview (نظرة عامة) | `leads.show`, `PATCH leads.update`, `PATCH leads.status` | `LeadController@show/@update/@status` | `leads/show` | `OpportunityService` | opportunities | **PARTIAL** / **CONFLICT** | Header actions "وسم جاهزًا للتقديم", "إغلاق الفرصة" (with reason) and "تغيير المسؤول" are missing as distinct, audited actions. **`opportunities.academic_year_id` and `grade` are NOT NULL**, but the PDF allows an opportunity *without* a year or child ("السجل يُسمح بأن يكون ناقصًا") and blocks only the readiness transition. Missing fields: preferred language, programs of interest, conversion point, team. Internal notes are one text column, not a timestamped, authored list. |
| 10 | Lead file › Activity (النشاط) | `leads.show?tab=activity` | `LeadController@show` (`activityEvents`) | `leads/show` | — (audit + inquiries + visits) | audit_logs, inquiries, visits | **PARTIAL** | The timeline is built from real events ✅. Missing: logged calls with duration, internal notes as events, stage-change events in PDF wording, and "conversion point not recorded" handling. (The PDF itself says this screen's filters don't filter "in this version".) |
| 11 | Lead file › Inquiries | `leads.show?tab=inquiries` | `LeadController@show` | `leads/show` | `OpportunityService` | inquiries | **CONFLICT** | Same status-model conflict as p. 5. Missing: close / reopen (no duplicate on reopen), assign, create follow-up task, and the "status rules" panel. |
| 12 | Lead file › Visits | `leads.show?tab=visits`, `POST visits.store` | `LeadController@show`, `VisitController@store` | `leads/show`, `visits/_book` | `VisitService` | visits | **PARTIAL** | Booking, confirm and cancel ✅. **Attendance can be recorded before the appointment** (probe: a visit >1 day in the future was completed as *attended*). No reschedule (with preserved history). "Visit is optional" text and rules exist. |
| 13 | Lead file › Tasks | `leads.show?tab=tasks` | `LeadController@show` | `leads/show` | — | **none** | **MISSING** | The tab shows only `next_follow_up_at`. No task list, create, complete-with-result, or the rule "submitting an application doesn't auto-close tasks". |
| 14 | M03 Calendar (التقويم) | `visits.index?tab=calendar` | `VisitController@index` | `visits/_calendar` | `VisitService` | visits, settings `work_days`/`closed_dates` | **PARTIAL** | Week/day/month views and status written inside each slot ✅ (`display_statuses`). Missing: per-day "N من 8" capacity, per-branch closed day ("إجازة الفرع") (closed dates are org-wide), working filters (the PDF says filters are inert here too). Timezone label "توقيت القاهرة GMT+3" vs. app `UTC` (S-6). |
| 15 | M03 Visit list (قائمة الزيارات) | `visits.index?tab=list`, confirm/complete/cancel | `VisitController` | `visits/_list` | `VisitService` | visits | **PARTIAL** | Time views (all/today/upcoming/past/no-show/cancelled), confirm-only-booked ✅. **Missing server rules:** attendance not before the appointment day/time, no-show only after the appointment ends, **cancel requires a reason** (probe: cancel without reason succeeds), reschedule as a dated edit (not a new visit). Missing: per-row disabled reasons, "impact on pipeline" panel (visits preceding applications / applications without visit). |
| 16 | M03 Visit detail (تفاصيل الزيارة) | — (no `visits.show`; `_dialog` modal only) | — | `visits/_dialog` | `VisitService` | visits | **PARTIAL** / **MISSING** | No detail route or page. Missing: expected attendees, reminder block (channel, lead time, delivery status), change history (reschedule from→to). `V-YYYY-NNNNN` reference needs checking. |
| 17 | M03 Availability (التوافر) | `visits.index?tab=availability` (read-only) | `VisitController@index` | `visits/_availability` | `SettingService` (S01/S05) | org-level `working_hours` text, `work_days`, `closed_dates` | **MISSING** | Only a read-only day view of booked slots and gaps. Missing: **per-branch** weekly hours, close/reopen day (blocked when visits exist), default duration / buffer / max advance booking, **branch concurrent capacity** (floor = max existing overlap), **excluded periods with time ranges**, coordinators with capacity and "accept new" toggle, **branch booking pause**, computed conflict panel. `VisitService::create` checks only org-wide closed dates (no hours, capacity, buffer or advance-window checks). |
| 18 | M05 Seat matrix (مصفوفة المقاعد) | `seats.index?tab=capacity`, capacities store/update | `SeatController` | `seats/index` | **`SeatService` (authoritative)** | capacities, applications | **PARTIAL** | ✅ `available = approved − registered − active holds` derived in `SeatService`. ✅ Capacity can't drop below committed (`CAPACITY_BELOW_COMMITTED`). Gaps: grouping by stage with subtotals, per-row floor explanation, occupancy alerts, "last capacity update", ± stepper UI. Any user with `m05.screen` can change capacity (S-5). |
| 19 | M05 Seat reservations (حجوزات المقاعد) | `seats.index?tab=reservations` | `SeatController` | `seats/index` | `SeatService::expireOverdueHolds` (daily 03:15) | `applications.seat_hold_until / hold_expired_at / registered_at` | **PARTIAL** / **NEEDS_DECISION** | A hold exists as columns on the application; there's **no reservation entity or number (`S-…`)**. Missing: **extend once with reason**, explicit **release**, statuses (active / near expiry / converted / expired / cancelled), "from where these rows come" panel. Duration: PDF example 10 days + 5-day extension vs. settings `seat_hold_days` = 30 and config env default 30. |
| 20 | M05 Fee guide (دليل الرسوم) | `seats.index?tab=fees`, `POST seats.fees.store` | `SeatController` | `seats/index` | `SeatService::createFee` | `fees` (flat, `active` flag) | **CONFLICT** | `fees` is a flat, editable table. The PDF needs **versions** (draft → approved → available for publishing), "copy to draft", approver and date, history, periodicity, mandatory/optional, effective date, scope (all grades / branch × grade / by route), and **applications snapshotting the fee version used**. Approval needs a financial permission. Payment collection "[ ]" stays out of scope. |
| 21 | M05 Discounts & scholarships (الخصومات والمنح) | `seats.index?tab=discounts` | `SeatController` | `seats/index` (empty-state placeholder) | — | **none** | **MISSING** | No rules (type, value `[ ]`, eligibility, usage limits, approval state), no entitlement linking to applications (with verification result / awaiting proof), no financial permission, no "approved rule is replaced by a new version" behaviour. |
| 22 | M06 Overview | `organization.index?tab=overview` | `OrgController@index` | `organization/tabs/overview` | `OrgService`, `OrgDraftService` | organizations, publish_logs, audit_logs | **PARTIAL** | Unpublished-changes list (from the audit log since last `org.published`) and published rev ✅. Missing: weighted completeness with required/optional items per PDF, "items needing review" (expiring accreditation), cross-module read-only numbers (M05 / M03 / M11). "من يملك النشر [ ]" is pending, and `m06.publish` is checked in code but **not seeded**, so only super-admin can publish. |
| 23 | M06 Basic data (البيانات الأساسية) | `POST organization.profile.update`, `POST organization.draft` | `OrgController` | `organization/tabs/basic` | `OrgService` | organizations | **CONFLICT** | **No draft/published separation.** Edits write straight to `organizations`. "Unpublished" is only an audit-log diff, so a public reader of `organizations` would see unpublished edits. (No public surface exists yet.) Missing fields: display vs. legal name, display languages, social links, city, map location. |
| 24 | M06 Branches (الفروع) | `POST organization.branches.store`, `…/toggle` | `OrgController` | `organization/tabs/branches` | `OrgService` | branches (operational only) | **CONFLICT** | M06 **creates operational branches**. The PDF says branches are created in the **shared branch registry in M11 settings**, and M06 edits only the public branch page. No M11 branch registry exists. Missing per-branch public fields: description, cover image, reception hours, branch-specific facilities, draft/published state; visit availability read from M03. |
| 25 | M06 Education & programs (التعليم والبرامج) | `POST organization.programs.store`, `…/toggle` | `OrgController` | `organization/tabs/programs` | `OrgService` | organization_programs (name, stage, description, active, sort) | **PARTIAL** | Missing: curriculum, languages, grade range, application status (open vs. **future program that opens no application**), branch links, link to actual application programs/grades, published admission-policy text, counts (stages / grades open / described-only), seat-matrix link. |
| 26 | M06 Facilities & services (المرافق والخدمات) | `POST organization.facilities.store`, `…/toggle` | `OrgController` | `organization/tabs/facilities` | `OrgService` | organization_facilities (name, type, capacity, status active/maintenance, notes) | **PARTIAL** | Missing: **availability scope per branch**, facility vs. service vs. digital service type, statuses available / by route / unavailable, transport lines (count, coverage) with fees *read* from M05, virtual-tour status with "no impact on completeness". |

**Shell (all pages): PARTIAL.** Sidebar groups ✅, breadcrumb ✅, year switcher ✅ (`?year=`). **Global search is a stub** (it only shows a "pending" toast). "[اسم المؤسسة]" switcher is pending. **M12 appears in the sidebar but not in the PDF** (CONFLICT C-9).

**Score against the task's definition of COMPLETE: 0 / 26.** Primary status: **15 PARTIAL** (p. 9 also CONFLICT; pp. 7 and 19 also NEEDS_DECISION), **6 MISSING** (pp. 2, 4, 6, 13, 17, 21), **5 CONFLICT** (pp. 5, 11, 20, 23, 24). Pages 6, 13 and 21 lack the underlying entity altogether, and p. 17 lacks the availability model.


### 3.1 Status after Phase 2 (2026-10-07): pages 2–13 (M02)

The rows for pages 2–13 above describe the state **before** Phase 2. Verified results after Phase 2 are below. Details, files and test evidence: `docs/PHASE_2_M02_IMPLEMENTATION.md` §5 and §14. Statuses use the 10-point rule; a page with any gap stays PARTIAL.

| PDF Page | Screen | Status | Verified evidence (tests) | Remaining gap |
|---|---|---|---|---|
| 2 | M02 Overview | **PARTIAL** | 4 KPIs from `LeadListService::overviewKpis`; "needs attention" items carry real actions (record reply, confirm visit, start application, complete task). `M02PagesTest::test_overview_kpis_come_from_queries_and_attention_items_carry_real_actions` | Global header "بدء طلب تقديم" (needs a lead picker) |
| 3 | Leads list | **PARTIAL** (merge **NEEDS_DECISION**) | 9 saved views with counts, CRM stage + outcome, completeness, duplicate indicator, row actions with reasons, distribution panel; new filters validated. `M02PagesTest`, `ListFilterValidationTest`, `M02QueryCostTest` | Entry-date filter; child-unknown leads; merge policy |
| 4 | All columns | **COMPLETE** | Same query, views, filters, scope and pagination (`?cols=all`), 11 columns with horizontal scroll, "إسناد لي" / "بدء طلب تقديم" with "ممنوع الآن — …". `M02PagesTest::test_list_saved_views_duplicates_and_all_columns_disabled_reasons`, `M02QueryCostTest` | — |
| 5 | Inquiries | **PARTIAL** | Processing / delivery / waiting are separate axes; assign · start · reply · close · reopen with reasons; status and needs-action panels. `InquiryProcessingTest`, `LeadWebActionsTest::test_inquiry_actions_from_the_inquiries_page`, `LeadCrmApiTest::test_inquiry_processing_endpoints` | Header "Export" and "New inquiry" |
| 6 | Follow-up & tasks | **PARTIAL** | Real `opportunity_tasks`; derived buckets; create/start/complete/postpone/cancel; computed rules panel. `TaskServiceTest`, `M02PagesTest::test_tasks_page_shows_buckets_rules_and_actions` | Task-type filter (no task type in the model); export |
| 7 | Campaign results | **PARTIAL / NEEDS_DECISION** | `ReportService::campaignResults()` with every PDF metric, draft campaigns excluded, branch-scoped. `M02PagesTest::test_campaign_results_show_counting_units_and_pending_attribution`, `LeadCrmApiTest` | Attribution model and window `[ ]`; package price `[ ]`; the filter row (not built in the PDF version either); export |
| 8 | Lead file · Application | **PARTIAL / NEEDS_DECISION** | ApplicationService invariants unchanged (`CHOOSE_YEAR_FIRST`, one per year); new ready-gated "start application" marks `converted`. `LeadWebActionsTest` | Guardian proxy `[ ]`; documents per branch × grade × year policy; whether the existing form must also require `ready` |
| 9 | Lead file · Overview | **PARTIAL** | CRM stage, outcome, close reason, readiness, completeness, assignment, journey, authored notes; actions mark ready / close (reason) / reopen / change assignee / change stage / start application. `LeadWebActionsTest::test_crm_actions_from_the_lead_file`, `M02PagesTest` | Call logging; preferred language, programs, conversion point, team (no data model) |
| 10 | Lead file · Activity | **PARTIAL** | All new M02 events from `audit_logs`, organization-filtered (web and API). `LeadWebActionsTest` | Logged calls; conversion point |
| 11 | Lead file · Inquiries | **COMPLETE** | Threads with status, waiting, failed-delivery flag, actions incl. reopen without duplicate and "create follow-up task"; status-rules panel. `M02PagesTest::test_lead_file_tabs_show_crm_actions_tasks_and_threads`, `InquiryProcessingTest` | — |
| 12 | Lead file · Visits | **PARTIAL** (M03, deferred) | Existing VisitService list; a visit never advances the CRM stage (`CrmStageAndOutcomeTest::test_completed_visit_does_not_advance_crm_stage`) | M03 attendance timing, reschedule history, cancel reason (Phase 3+) |
| 13 | Lead file · Tasks | **COMPLETE** | Task table, create (with reason when blocked), start/complete/postpone/cancel, completion-rule panel; submitting an application doesn't close tasks. `LeadWebActionsTest::test_start_application_from_lead_is_gated_by_ready_and_does_not_close_tasks`, `TaskServiceTest` | — |

**Pages 2–13 after Phase 2:** 3 COMPLETE (pp. 4, 11, 13) and 9 PARTIAL (pp. 7 and 8 also NEEDS_DECISION). Pages 1 and 14–26 are unchanged by Phase 2.

**Conflicts C-1 … C-4 and C-10 (§4):** **RESOLVED** in Phase 2 with additive schema, legacy compatibility kept, and the final mappings documented in `docs/PHASE_2_M02_IMPLEMENTATION.md` §1–§5. C-10: the tab bar now follows the PDF, and the stage board stays reachable at `?tab=stages`.

---

## 4. Conflicts between the PDF and the current implementation

| # | Topic | Existing behaviour | PDF behaviour | Impact | Proposed change (smallest safe) | Affected files | Tests |
|---|---|---|---|---|---|---|---|
| C-1 | **Opportunity stages** | `new → contacted → visit → applied → decision → enrolled`, `rejected` terminal (one axis). `VisitService::complete` pushes the stage to `visit`. | CRM stage (جديد · تم التواصل · مؤهل · زيارة محجوزة · جاهز للتقديم · تم التحويل للتقديم) **separate from** outcome (مفتوحة / مغلقة بسبب). Readiness is a human decision, blocked when the year is missing. A visit never auto-advances to readiness. | Counters, views, dashboard pipeline, API `status` values (Flutter) | Add `qualified`, `ready` and `converted` semantics plus a separate outcome/close-reason, **mapping legacy values** rather than renaming. Keep the API `status` field stable and add new fields. **NEEDS_DECISION** on the mapping. | `config/schoolfinder.php`, `OpportunityService`, `LeadController`, Api `LeadController`, `DashboardService`, `ReportService`, `lang/*` | LeadsTest, LeadApiTest, DashboardM01Test, ReportApiTest |
| C-2 | **Opportunity may lack year/child** | `academic_year_id` and `grade` are NOT NULL. Store validation requires them. | The record may be incomplete; only "mark ready" and the application's first save require the year. | Leads from forms/ads without a year can't be stored | Reversible migration making both nullable, plus readiness validation in `OpportunityService`. Check every `->academicYear->` / `grade` consumer, the API resources, and reports that group by year. | migration, `OpportunityService`, `LeadController`, Api `LeadController`, `OpportunityResource`, `ReportService` | new + LeadApiTest |
| C-3 | **Inquiry status axis** | `status` ∈ submitted/delivered/read/failed (delivery), with `direction` in/out and `parent_id` replies | Processing status ∈ new/in progress/replied/closed; waiting axis **derived** from last message direction; failed delivery ≠ reply | Inquiries list, dashboard "awaiting reply", API, M12 delivery logs | Keep delivery state (rename *semantically*, not the column) and add a processing status, `assigned_to` and `topic`. Derive "waiting" (don't store it). **NEEDS_DECISION** on whether delivery state moves to the outbound message row only. | migration, `Inquiry`, `OpportunityService`, `CommsService`, both `LeadController`s, `InquiryResource` | CommsApiTest, LeadApiTest, new |
| C-4 | **Tasks** | Merged into `opportunities.next_follow_up_at` (REFERENCE_CONFORMANCE §2) | First-class tasks with status, result, buckets, postpone/cancel reasons, history | Pages 2, 6, 13 and the dashboard can't be built | New `opportunity_tasks` table + `TaskService`. Keep `next_follow_up_at` as a derived or legacy field. | new | new |
| C-5 | **Visit rules** | `complete()` any time. `cancel_reason` optional. No reschedule. Only org-wide closed dates checked. | Attendance from appointment time; no-show after it ends; cancel needs a reason; reschedule keeps history; hours / capacity / closed days / excluded periods enforced | Data integrity of the "visits done" KPI | Add rules in `VisitService` (server-side). New reschedule action + history (audit + `rescheduled_from` or a history table). Note that the API `complete` changes behaviour too, so add API tests. | `VisitService`, both `VisitController`s, migration | VisitsTest, VisitApiTest, VisitsCalendarTest |
| C-6 | **Fees** | Flat `fees`, editable in place | Versioned, approved versions immutable, application snapshots its version | Silent change of past offers | New `fee_versions` (+ items) and FK from `fees` or a replacement, plus a snapshot column on `applications`. Approval behind a new financial permission. | migration, `SeatService` (or new `FeeService`), `SeatController`, Api `SeatController`, `FeeResource` | SeatsTest, SeatApiTest |
| C-7 | **Profile draft vs. published** | Live edits; draft = audit diff | Drafts never visible publicly before publish | Any future public page or API would leak drafts | Published snapshot (JSON per rev) written by `publish()`. Public readers read the snapshot only. | migration, `OrgService`, `OrgDraftService` | OrgM06Test, OrganizationApiTest |
| C-8 | **Branch ownership** | M06 creates and toggles operational branches | Operational registry in M11; M06 = public branch page only | Duplicate ownership | Add M11 branch registry, move create/toggle there, and keep the M06 routes as deprecated aliases (API too). **NEEDS_DECISION** on timing. | OrgController, Api OrganizationController, SettingsController | OrgM06Test, OrganizationApiTest |
| C-9 | **Sidebar M12** | M12 "التواصل والإشعارات" listed under التشغيل (per handoff file) | PDF sidebar lists M01–M11 only | Visual only | **NEEDS_DECISION.** The two references disagree. | `config/schoolfinder.php` | ReferenceConformanceTest |
| C-10 | **M02 tabs** | all · inquiries · followups · campaigns · **stages** | **overview** · leads · inquiries · follow-up & tasks · sources & campaigns | Navigation | Add overview. Keep the stages board reachable (or retire it). **NEEDS_DECISION.** | `leads/index`, `LeadController` | ReferenceConformanceTest |

---

## 5. Pending business decisions (bracketed `[ ]` values in pages 1–26). Do not invent these.

| Item | Where in PDF | Current project handling |
|---|---|---|
| `[اسم المؤسسة]` organisation switcher | shell | Name shown; switching not built |
| Attribution **model** `[ ]` and **window** `[ ]`, definition version v2 · 1 Sep 2026 | p. 1, p. 7 | `config schoolfinder.attribution` (`window_days` env 30, `model_codified=false`, `definition_version` env/null). **No versioned store.** |
| Campaign package price `[ ]` | p. 7 | Not priced by the org ✅ (comes from the ads product) |
| Submit on behalf of guardian `[ ]` | p. 8 | `s04.guardianship_proxy_allowed` toggle exists. Behaviour pending. |
| Avg. first-response time display `[ ]` | p. 1 | Not computed |
| Who owns publishing `[ ]` | p. 22 | `m06.publish` checked, not seeded |
| Platform verification badge / party | p. 22 | Not built |
| Fee amounts (shown as `000`), fee scope per route `[ ]`, e-payment `[ ]` | p. 20 | Out of scope (no provider) |
| Discount values, eligibility, limits `[ ]`; staff discount and scholarship proof `[ ]`; financial impact `[ ]` | p. 21 | Not built |
| Last capacity update actor `[ ]` | p. 18 | Not shown |
| Reservation duration (10 days + one 5-day extension in the PDF example) | p. 19 | `seat_hold_days` default 30. **Confirm the value.** |
| Inquiry "no reply for > 42 h" threshold (p. 2) vs. `first_response_hours` = 4 | p. 2 | Two different numbers. **Confirm.** |
| Help & support URL | shell | `SF_SUPPORT_URL` empty, shows `[ قرار معلق ]` ✅ |
| Detailed address `[العنوان التفصيلي]` | M06 | Free text only |
| Timezone of record (PDF: Cairo GMT+3; app: UTC; org setting default Asia/Riyadh) | p. 14 | **Confirm.** Visit timing rules depend on it. |

---

## 6. Security, tenant and authorization findings

| # | Finding | Evidence | Severity | Proposed fix (Phase 1) |
|---|---|---|---|---|
| S-0 | **Deactivated members can still sign in on the web.** `LoginRequest` calls `Auth::attempt(email, password)` with no `is_active` check, and no middleware ends existing sessions. The API login *does* check `is_active`. (`API_AUDIT.md` D3, still open on web.) | Probe: `is_active=false` user → web login authenticated, and an existing session still loads `/leads` (200) | **High** | Add `is_active` to the login attempt plus a middleware that logs out inactive users mid-session. Regression tests. |
| S-1 | **Empty branch selection silently becomes "all branches".** `TeamService::normalizeBranchScope()` returns `null` (= all) for an empty list. The web `TeamController` strips `_all` before validating. `Api\V1\TeamController::validateScope()` turns an omitted or empty `branches` into `[]`, which also becomes `null`. (This is the unfixed half of `API_AUDIT.md` D2; the invalid-ID half *was* fixed.) | Probe: a scope of `["1"]` updated with `branches: []` became `null` (covers all branches). The existing test `test_scope_can_be_updated_with_audit` posts `branches: []` and expects success. | **High** (privilege escalation by omission) | Require an explicit "all branches" signal (`_all` on web; an explicit flag on the API) and reject an empty list with an Arabic error. **API contract impact:** check whether the Flutter client sends `[]` to mean "all" before changing, then add the explicit flag with a deprecation path. Add web + API regression tests. |
| S-2 | **Web dashboard not gated by M01.** `GET /dashboard` = `auth, verified` only. The API is gated by `api.module:M01`. | Probe: user stripped of `m01.screen` → 200 | Medium | Add `module:M01`. Handle the login redirect for users without M01 (land on the first permitted module). |
| S-3 | **Invalid filters fall back to unfiltered results** (M02, and likely M03/M04/M05 with the same `->when(in_array(...))` pattern). Not cross-tenant, since the base query is scoped. | Probe: `/leads?branch=999999&status=bogus` → full first page | Medium (correctness) | Validate filters in a Form Request. Out-of-scope or unknown values → 422 / error banner, never a widened result. |
| S-4 | **Out-of-scope branch filter** is ignored rather than rejected (`in_array((int) $f['branch'], $branchIds)` guard) | Code review | Low | Same as S-3 |
| S-5 | **Mutations are gated only at screen level.** Web writes in M02/M03/M05/M06 check `mNN.screen` + branch scope. No `record`-level or action permission (capacity change, fee approval, merge, publish except `m06.publish`). | Code review: no `can(..., 'record')` in web mutation paths | Medium | Reuse the existing `record` level for writes. Add only the action keys the PDF requires (financial approval, merge, publish), seeded in `RolesAndPermissionsSeeder`. |
| S-6 | **Timezone.** `config/app.php` hard-codes `'UTC'` (the `APP_TIMEZONE` env is ignored). The org setting `org_timezone` defaults to `Asia/Riyadh`. The PDF shows Cairo GMT+3. | `php artisan about` | Medium (time rules) | Decide the org timezone and evaluate "appointment day/time" rules in it |
| S-7 | Tenant isolation on record routes looks correct. Every web record action checks `organization_id` then branch scope. The API has `TenantIsolationTest`, `ReportBranchScopeTest` and `ModuleGateApiTest`. | Code review + green tests | ✅ | Keep |
| T-1 | **Test suite depends on the local `.env`** (`SF_ADMIN_PASSWORD=password`) | 397 failures without it | Low (CI risk) | Pin `SF_ADMIN_PASSWORD` in `phpunit.xml` `<php>` (test-only). |

### 6.1 Status after Phase 1 (2026-10-07)

Details, files and test evidence: `docs/PHASE_1_IMPLEMENTATION.md`.

| # | Status |
|---|---|
| S-0 | **FIXED.** Web login refuses inactive accounts; `EnsureUserIsActive` ends existing web sessions. API unchanged. |
| S-1 | **FIXED.** Empty selection → 422 on web and API; API PATCH without `branches` keeps the scope; "all branches" needs `branches[_all]` (web) or `all_branches: true` (API). Legacy API *POST without `branches`* = all is kept and flagged `Deprecation` (removal = pending decision). |
| S-2 | **FIXED.** `/dashboard` → `module:M01,first`; users without M01 are forwarded to their first permitted module, or 403. |
| S-3 | **FIXED** for M02 `/leads`, M03 `/visits` (+export), M04 `/applications` (+export), M05 `/seats` via `App\Http\Requests\Filters\*`. Invalid values are rejected, never ignored. Navigation params (`tab`/`view`/`when`/`date`) keep their default-view fallback by design. |
| S-4 | **FIXED** on the same routes: out-of-scope or cross-tenant `branch` (and `year` / `assignee` / `campaign` / `coordinator` outside the organization) → rejected. Also fixed: the M05 fee guide was not branch-scoped. |
| S-5 | **FIXED for M02 in Phase 2.** Every web M02 write (new actions + existing store/update/status/inquiry/bulk) requires `m02.record`; "start application" requires `m04.record`. Other modules: open. See `docs/PHASE_2_M02_IMPLEMENTATION.md` §12. |
| S-6 | Open (timezone, pending decision). |
| T-1 | **FIXED.** Test-only values pinned in `phpunit.xml`; 880/880 pass without relying on the local `.env`. |

Historical ReportService concerns from the brief were checked: the academic-year date-column mismatch and branch scope are **already handled** (comments at `ReportService.php:242`, `ReportFilter` scoping, `ReportBranchScopeTest` and `ReportParametersTest` green). **Do not reapply.**

---

## 7. Existing strengths to preserve (don't rewrite)

- `SeatService` is the single source of the seat equation, with the capacity floor enforced and a daily expiry job.
- `ApplicationService`: year-before-first-save, one application per opportunity per year, accept ≠ enrol, interview-required rule, document sync, decision audit.
- `AuditLogService` used across modules. Activity timelines are already built on it.
- `SubscriptionLimitWarning` (warning-based limits), not touched by pages 1–26.
- Visit display statuses (محجوزة/مؤكدة/تمت/لم يحضر/ملغاة) derived from `status + confirmed_at + result`, with status written in each slot.
- Stable API error contract (`ErrorCode`, `ApiEnvelope`), OpenAPI check, 818 green tests.

---

## 8. Recommended implementation order

1. **Phase 1, shared foundation (small, high value):** fix S-0 (inactive web login), S-1 (branch scope) and S-2 (M01 gate) with regression tests. Pin the test env (T-1). Add a filter Form Request base that rejects invalid values (S-3/S-4). Add the missing reusable components (DataTable, FilterBar, StatusBadge, ActionButton with disabled reason, ConfirmationDialog, FormField, ErrorSummary, Pagination). Introduce Form Requests for the routes touched in Phases 2–4 only.
2. **Decisions gate:** resolve C-1, C-2, C-3, C-9, C-10 and the reservation/fee/timezone values in §5 before the schema work.
3. **Phase 2, M02 data model:** nullable year/grade (C-2), CRM stage + outcome/close reason (C-1), inquiry processing status/assignee/topic (C-3), **tasks entity** (C-4), notes/calls. Then pages 3 → 4 → 5 → 6 → 9–13 → 2 (overview last, since it aggregates the rest) → 1 (dashboard re-wire, quality card).
4. **Phase 3, M03:** visit timing and cancel-reason rules + reschedule history (C-5), then the availability model (branch hours, coordinators, excluded periods, booking pause, concurrency) → pages 15, 16, 12, 14, 17. M04 standalone screens are not in pages 1–26, so touch them only where pages 8 and 19 need it.
5. **Phase 4, M05 + M06:** reservation entity (number, extend once, release) → p. 19. Fee versions + application snapshot (C-6) → p. 20. Discounts & entitlements → p. 21. Matrix polish → p. 18. Published snapshot (C-7) → pp. 22–23. Branch public profile + M11 registry decision (C-8) → p. 24. Programs → p. 25. Facilities → p. 26.
6. **Phase 5:** attribution definition versioning (store only; the model stays `[ ]`) for p. 7 and dashboard campaign card.
7. **Phase 7, regression:** `php artisan test`, `route:list`, `migrate:status`, `api:openapi --check`, `npm run build`. Every API-visible change gets both web and API tests.

M07–M12 implementation is **out of pages 1–26** and is not planned here pending the scope decision in §1.
