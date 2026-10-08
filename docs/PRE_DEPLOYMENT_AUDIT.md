# School Finder — Pre-Deployment Full Audit

**Date:** 2026-10-07 · **Target:** https://syntrix-eg.com/schoolfinder (API https://syntrix-eg.com/schoolfinder/api/v1)
**Mode:** AUDIT ONLY. No application code, configuration, schema, dependency or route was changed. This file is the only project modification.
**Source of truth:** `School_Finder___لوحة_المؤسسة.pdf`, pages 1–26 (page 27 out of scope).

**Method.** The audit ran on an exact copy of the project. All 506 files changed since the 2026-10-06 snapshot were written to the device today, and the 142 previously existing files were checked as byte-identical before being overwritten. The user's device was inspected directly for `.env`, `.git`, `public/`, and `public/build`; there is no shell access to it.

Runtime checks ran in throwaway git worktrees, each with its own SQLite database or a throwaway MariaDB 10.11 database (`aud_*`). They were removed afterwards. Five audit streams ran in parallel:
- **SEC:** authentication, authorization, tenancy, security.
- **API:** API contract and Flutter compatibility.
- **DB:** database, models, services, performance, storage.
- **DEP:** deployment, configuration, frontend, documentation.
- **MOD:** M01–M06 modules and PDF conformance.

Duplicate findings were merged under one ID, with the merged IDs noted.

---

# 1 Executive Summary

**Overall status: NOT READY**

| Severity | Count |
|---|---|
| P0 — production blocker / critical security | **3** |
| P1 — must fix before production | **31** |
| P2 — should fix before production | **42** |
| P3 — post-deployment | **30** |

**What is solid:**
- **Tests:** 1,277 pass (11,187 assertions). The production build succeeds, and the OpenAPI route check passes (252 paths, 303 operations).
- **Tenant isolation:** an organization-B attacker was probed against every web and API route that takes an ID, in three modes. 0 reads and 0 writes reached organization A.
- **Migrations:** they run cleanly on MariaDB, including when the server's default engine is MyISAM; all 69 tables are created as InnoDB. The upgrade from the 2026-10-06 baseline applies all 49 new migrations without error.
- **Sidebar placement:** M12 under Settings matches the approved PDF.

**What blocks production:**
1. **SEC-01:** a delegated team manager holding `m09.members.manage` can reset or suspend a super-admin, which means taking over the account.
2. **DEP-01:** `CACHE_STORE=database`, but no migration creates the `cache` table, so login returns 500 on a fresh production database.
3. **DEP-08:** the only existing environment file is a dev one (`APP_DEBUG=true`, `APP_ENV=local`, DB `root` with an empty password, `LOG_LEVEL=debug`), and there is no production template.

**Main P1 themes:**
- **Security:**
  - Older web write routes check only screen permission (M04 decisions, M05 fees and capacity).
  - Token and session revocation gaps.
  - No general API rate limit.
  - Open self-registration.
  - SVG upload allows stored XSS.
  - No security headers.
- **Seat integrity:**
  - Race conditions allow over-enrolment.
  - A full grade blocks all enrolment.
  - Hold rows are written during GET requests.
  - Enrolment is not atomic.
- **Performance:**
  - The M04 queues run about 1,000–2,000 queries per page.
  - The `/leads` "no reply" count is O(N²) across tenants.
- **Flutter-breaking API changes:**
  - Lead `notes` changed from a string to an array.
  - Visit cancellation now requires a reason.
  - Campaign governorate validation changed.
  - Ad package prices are unset.
- **Deployment:**
  - The `intl` PHP extension is required but not declared.
  - Font URLs break under `/schoolfinder`.
  - Mail is set to `log`.
  - Invited users cannot use the API.
  - The demo seeder is not guarded.
- **Timezone:** the app runs in UTC; `APP_TIMEZONE` is ignored.

---

# 2 Environment

| Item | Value |
|---|---|
| Laravel | 12.69.2 |
| PHP | 8.3.6 in the audit environment. `composer.json` requires `^8.2`; the 8.2 runtime was NOT VERIFIED (no 8.2 binary available) |
| Node / npm | 22.22.0 / 10.9.4 |
| Composer | 2.8.12 |
| Vite / Tailwind / Alpine | 6.4.3 / 4.3.3 / 3.17.4 |
| Livewire | 4.4.6 installed in require-dev; **no component uses it** (only a text mention in `modules/placeholder.blade.php`) |
| Breeze | 2.4.2 |
| Database driver (device) | mysql — `school_finder2` @127.0.0.1:3306, user `root`, empty password |
| APP_ENV / APP_DEBUG (device) | local / true |
| APP_URL (device) | http://127.0.0.1:8000 |
| API base (device `.env` `API_BASE_URL`) | http://127.0.0.1:8000/api/v1. This variable is **not read anywhere in the code** |
| Timezone | `.env` `APP_TIMEZONE=Asia/Riyadh`, but `config/app.php:68` hard-codes `'UTC'`, so UTC is effective. The org setting `org_timezone` is a display label only |
| Locale | ar (fallback en) |
| Frontend build | Vite with laravel-vite-plugin and @tailwindcss/vite; inputs `resources/css/app.css` and `resources/js/app.js`. Output `public/build`, which is gitignored. Built on the device 2026-10-07 13:13 local time |
| Deployment model | Not defined in the repository: no deployment guide, no CI, no production `.env` template. DECISION REQUIRED (see §27) |
| Routes | **567** total = **303 API** (`api/*`) + **264 web**. The web count includes 9 Livewire routes that exist only while dev dependencies are installed |
| Migrations | **88** files (0001–0121) |
| Tests | **1,277** (all Feature/Unit, SQLite `:memory:`) |

All secrets are masked. `APP_KEY`, `SF_ADMIN_PASSWORD`, `REDIS_PASSWORD` and `MAIL_PASSWORD` are present on the device and are not reproduced here.

---

# 3 Git / Existing Changes

**Existing uncommitted changes detected. They were preserved and not modified.**

**Device repository** (`C:\wamp64\www\School Finder\.git`):
- Git is present: `HEAD` is `ref: refs/heads/main`, and `index` / `COMMIT_EDITMSG` were last written on 2026-10-01 11:39 UTC. The repository holds a single commit.
- `git status`, `git diff --stat` and `git diff --name-only` **could not be run on the device**, because this session has no shell there (only file-transfer tools).
- Evidence of uncommitted work:
  - Every Phase 1, Phase 2 and design-canvas file was written after that commit: 506 files on 2026-10-07, and earlier write-backs on 2026-10-04 to 10-06.
  - `public/build/manifest.json` was rebuilt on 2026-10-07.
  - `.git/opencode` is dated 2026-10-06.
- Nothing in `.git` was touched.

**Audit copy** (`/home/claude/sf`):
- Working tree clean, 120 commits.
- `81ea3d7` is the snapshot of the device on 2026-10-06; HEAD is the state written to the device today.
- `git diff --stat 43dbc09..HEAD`: 506 files (363 added, 142 modified, 13 deleted on the copy only).
- The 13 deleted files still exist on the device, because it cannot delete files: `resources/views/reports/tabs/*.blade.php` (10), `organization/tabs/_readiness.blade.php`, `organization/tabs/_rowcard.blade.php`, `visits/_dialog.blade.php`.

**Recommendation:** commit the device state on a branch before any repair phase, so the audit baseline is recoverable.

---

# 4 Build Status

| Check | Result |
|---|---|
| `npm run build` | **SUCCESS**. Vite 6.4.3, 60 modules, about 1.3–2 s. Output: `app-*.css` 109 kB (gzip 21.6 kB), `app-*.js` 108 kB (gzip 39.1 kB), 16 font files; `public/build` is 712 KB |
| Warnings | 1: `[esbuild css minify] "file" is not a known CSS property`. Tailwind v4 scans `tests/Feature/FxAdmin/Support/AuditActionScanner.php` and turns the text `[file:line]` into a bogus class (DEP-25) |
| `package-lock.json` | Present (lockfileVersion 3). `package.json` has no `engines` field |
| `npm audit` | 3 issues, all build-time devDependencies: shell-quote (critical, via concurrently), concurrently (critical), source-map-js (high). No runtime impact (DEP-24) |
| `php artisan view:cache` / `route:cache` / `config:cache` | OK |
| Subdirectory build | Font `url()`s in the compiled CSS are root-absolute (`/build/assets/...`) and return 404 under `/schoolfinder` (DEP-03). Building with `ASSET_URL=/schoolfinder` fixes it (verified) |
| `composer install --no-dev` (simulated) | The app boots, login works, and 0 Livewire routes are registered. `api:openapi --check` **fails** in that mode (DEP-17) |

---

# 5 Test Status

| Metric | Value |
|---|---|
| Total | **1,277** |
| Passed | **1,277** |
| Failed / skipped / incomplete | 0 / 0 / 0 |
| Assertions | **11,187** |
| Duration | 99.1 s (SQLite `:memory:`) |
| Previous baseline | 818 tests / 5,993 assertions, now superseded |

**Running the same suite on MariaDB** (DB stream): 1,282 of 1,284 passed. The total includes 7 temporary probe tests. The 2 errors are test defects, not product defects (classification B, DB-22): `CampaignM07Test.php:315-318` and `SubscriptionM10Test.php:384-387` assert on a non-existent column `subject_id`. SQLite treats it as a string literal, so the assertions pass without testing anything.

**Earlier flakiness:** `SettingsPagesWebTest::login_lockout_follows_adopted_setting` was intermittently off by one second. It was fixed today by freezing time, and has been stable in every run since.

---

# 6 Database / Migrations

**Results:**
- `migrate:fresh --seed` on a fresh MariaDB 10.11: **OK**. 88 migrations, 69 tables, all InnoDB, about 7 s. The same holds with `default_storage_engine=MyISAM`.
- **Upgrade path:** seeded at baseline `81ea3d7` (39 migrations), then ran HEAD `migrate`. All 49 new migrations applied; no baseline migration was edited.
- **Rollback**, stepping down one migration at a time over seeded data: 86 of 88 `down()` methods succeed. **0012** fails with error 1553 (index needed by a FK), and **0008** fails with error 1451 because `subscriptions` is dropped before `invoices` (DB-10).

**Schema:**
- 210 foreign keys.
- Every tenant table has `organization_id` with a FK, except `fee_schedule_amounts`, which is reached only through its parent item.
- Statuses are `varchar(20)` with no CHECK constraint (validated in PHP).
- Money is `decimal(12,2)`.
- JSON columns have `json_valid` CHECK constraints.
- Only `organizations` uses soft deletes.
- Cascades are risky but latent: year, branch or opportunity → applications cascades, but there are no delete paths today (DB-26).
- Missing indexes on `audit_logs` and `interviews` (DB-14).
- Missing unique constraints on `role_user`, `seat_holds.number` and pending invitations (DB-19).

## Models
- Every model uses `$fillable`. `organization_id` is fillable, but no request→model mass assignment was found: all writes pass validated, whitelisted arrays.
- There are no global scopes; tenancy is applied manually in each query, and the probes confirmed it holds.
- Casts are correct.
- Orphan risk: `DELETE /profile` can hard-delete the last super-admin (SEC-11).

## Services
- **Transactions:** 54 of 69 service files have no `DB::transaction`. Multi-row writes without one: decisions, draft creation, document upload, settings, enrolment (DB-20, DB-09).
- **Row locks:** only 2 `lockForUpdate` calls exist in the whole app. This allows seat and visit over-allocation (DB-01, DB-08) and a payment race (DB-17).
- **Hidden writes on reads:**
  - The seat-hold sync runs on M04 and M05 screen GETs (DB-03).
  - `CampaignOpsController::overview` expires campaigns during a read.
- **Duplicated rules:** "active / expiring hold" is defined 5 different ways (DB-21).
- **Missing audit context:** audit rows written by `seats:expire` have no organization (DB-11).

---

# 7 Authentication

| Area | Finding |
|---|---|
| Web login | Throttled at 5 attempts per email+IP (configurable 1–50). The session is regenerated on login. Inactive users are refused after the password check. OK |
| Web logout | Invalidates the session and regenerates the CSRF token. OK |
| Registration | **Public and open.** `POST /register` creates a user with no organization and no throttle (SEC-06) |
| Password reset | Standard Breeze flow. It reveals whether an email exists (SEC-17). With `MAIL_MAILER=log` the reset link, including its token, is written to `laravel.log` (DEP-06) |
| Password change / admin reset / forgot-password reset | **Do not revoke API tokens or other web sessions** (SEC-05) |
| Inactive / suspended / revoked users | Web: refused at login, and an existing session ends on its next request (`EnsureUserIsActive`). API: the access token returns 401. **But:** suspension does not revoke tokens, `/auth/refresh` issues tokens to a suspended user, and tokens issued before a suspension work again after reactivation (SEC-05) |
| Bearer API | Tokens are stored as SHA-256 hashes. Access tokens last 15 min; refresh tokens last 30 days and rotate. Email verification and an organization are required |
| Token lifecycle | **Logout revokes only the access token.** The refresh token from the same session keeps working, and there is no detection of refresh-token reuse (SEC-04) |
| Invited users | Created with `email_verified_at = NULL`, while the API requires a verified email, so they get **403 `email_unverified`** in the Flutter app (DEP-07) |
| Roles | `isSuperAdmin()` matches only the role **key**, so an organization role created with key `super-admin` grants a full bypass (SEC-10) |

---

# 8 Authorization

- **Module gate:** all 397 write routes carry `module:MXX` or `api.module:MXX`. The exceptions are auth, profile, the public invitation accept route, and the signed Livewire / storage routes.
- **Screen-only probe:** a user holding only `*.screen` permissions got **403 on 348 of 376 write routes**. The permission log showed the `record`, `export`, `document` or `finance` key being checked before each 403.
- **Write routes still gated only by screen permission** (database changes were observed): web `ApplicationController` store/update/decision/document status/status/interviews, `leads/{id}/application`, web `POST /visits`, and web `SeatController` capacities/fees/register (**SEC-03**). The API equivalents all return 403 correctly.
- **M09:** `DelegationGuard` blocks granting permission keys or branches beyond the actor's own. But **member mutations do not compare the target's rank**, so a holder of `m09.members.manage` can reset or suspend a super-admin (**SEC-01**).
- **M06 publishing:**
  - Web requires super-admin or `m06.publish`. That key is **not seeded**, so only super-admins can publish.
  - The **API publish/unpublish endpoints require only `m06.record`** (**MOD-05**).
- **M01 API:** `/api/v1/dashboard` returns M02/M04/M05/M07 data to a user who has only M01 (**MOD-01**).
- **M05 finance:** the `m05.finance.manage` key is created by migration 0054 but granted to no role, so only super-admins can approve fees and discounts (pending decision).
- **Exports and documents:** all export routes return 403 without `mXX.export`. Document preview and download require `m04.document`.
- **Billing:** a tenant holding `m10.record` can create its own subscription plan at any price and subscribe to it (**SEC-12**, decision required).
- **Saved reports:** `m08.screen` alone allows creating an organization-wide shared report (SEC-19, decision required).

---

# 9 Multi-Tenant Security

**Result: no cross-tenant leak found.**

**What was probed:** acting as an organization-B super-admin against organization A:
- 65 parameterized GET routes.
- 272 write routes, each tried three ways: empty body, validation bypassed, and a generated valid payload.
- Nested parent/child IDs.
- Arrays and filters containing organization A's IDs.
- All 90 unparameterized GET routes, scanned for A's names, emails and phone numbers.

**Results:**
- **0 writes and 0 reads** reached organization A's data. Responses were 404 (196), 403 (116) or 422.
- Route-model binding resolves a model without filtering by organization, but every handler then checks `organization_id`.
- One defect sits on the denial path: some web handlers have a wrong return type, so the denial produces a 500 instead of a 403 (SEC-14). Access is still refused.

**Other cross-tenant items:**
- Payment `(provider, external_id)` uniqueness is global, so a manual payment reference used by one organization is rejected for another. This reveals that the reference exists (DB-17).
- The lead "no reply" count scans every tenant's inquiries. This is a performance problem, not a data leak (DB-05).

---

# 10 Branch Scope

**Meaning of `branch_scope`:**
- `null` means all branches.
- A list means those branches only. IDs are stored as strings.
- **`[]` means no branches**: `coversAllBranches = false`, and the API lists are empty.
- A user with no role assignment also gets no branches.
- **Exception:** the legacy API `POST /team/scopes` **without** `branches` still stores `null` (all branches), with a `Deprecation` header (S-1, partially fixed).

**Out-of-scope branch filters:**
- **Rejected** by the web lists (leads, visits, applications, seats, reports) and by the API visits, applications and seats endpoints.
- **Silently ignored** by the API `/leads` endpoint (also an invalid `status`), web `/leads/export` and `/seats/export` (SEC-13).

**A branch-scoped user acting on another branch's records by ID:** opportunities, applications, visits, campaigns, holds, capacities, fees and discounts all return 403 or 404. Exceptions — these can be changed for other branches (**SEC-08**):
- M11 admission form fields (create, update, delete).
- Toggling or PATCHing an M06 branch.
- Deleting M06 followers.
- Updating M06 reviews.

**Fail-closed bug:** a strict `in_array` compares an integer `branch_id` with string scope values, so branch staff get 403 on their own `/applications/{id}` (**SEC-15**).

---

# 11 API

**Results:**
- **Routes:** all 303 API routes resolve to existing public controller methods. 301 of them require `api.token`; only `POST auth/login` and `POST auth/refresh` are open.
- **Validation:** 193 write operations. The single real validation gap is `PUT /settings/{group}` (**API-01**): `"false"` is stored as true, negative numbers are accepted (the minimum password length becomes 1), and an array value causes a 500.
- **Envelope:** `{data, meta}` on success and `{data:null, meta, errors[]}` on error, on all 110 GET routes crawled. The one exception is binary campaign images, by design. List shapes are inconsistent: some return `data:[]`, others wrap the list as `data.campaigns`, `data.rows` and so on (API-08).
- **Pagination:** one format, `meta.pagination{current_page, per_page, total, last_page, from, to, has_more}`. Several lists are unbounded or silently capped at 100 (API-07).

**Error contract** (captured live):

| Case | Status / code |
|---|---|
| Missing or bad token | 401 `unauthenticated` |
| Wrong credentials | 401 `invalid_credentials` |
| Access token sent to `/auth/refresh` | **400** `token_not_refresh` |
| Login lockout | **400** `rate_limited`, with no `Retry-After` (API-04) |
| Throttled | 429, with no `Retry-After` or `X-RateLimit-*` headers (API-04) |
| Missing permission | 403 with `meta.reason` |
| Not found / other tenant | 404 `not_found` |
| Wrong HTTP method | **405 reported as `malformed_body`** (API-03) |
| Malformed JSON body | Treated as an empty body, so you get 422 "field required" errors (API-03) |
| Validation | 422 `validation_failed` / `invalid_field` |
| Business rule | 409 or 422 |
| Server error | 500 `server_error`, no stack trace |

**Data exposure:**
- **No** passwords, hashes or tokens appear in any response.
- Minor internals are exposed (API-10): storage paths (`logo_path`, media `file_path`), PHP class names in the audit `entity_type`, and raw `DataImport` model fields. On `/activity`, `user` is always null.

**Logging:** every API 4xx is logged at ERROR level with a full stack trace (API-05).

**OpenAPI:**
- `php artisan api:openapi --check`: **OK** (252 paths, 303 operations). This check compares routes only.
- Response-level accuracy is poor (API-02):
  - Every response body is typed as generic `data: any`.
  - The 31 component schemas are never referenced, and `User` lists `password`.
  - 73 POST operations are documented as 201 but return 200.
  - No operation documents 409.
  - At least 18 error codes are missing from the enum.
  - `servers` is `"/"` (DEP-12).

---

# 12 Flutter Compatibility

**Flutter source was not available. Everything below is inferred from the contract and code: baseline `81ea3d7` (2026-10-06) compared with HEAD.**

**What is unchanged:**
- All 135 baseline operations keep the same path, controller, middleware and name.
- No field was removed or renamed in `app/Http/Resources/*`.
- The envelope, pagination format, error format and authentication requirements are unchanged.
- 168 operations were added.

| ID | Class | Change |
|---|---|---|
| API-12 | **BREAKING** | `GET /leads/{id}` `data.notes`: was a string (the free-text note), now an **array** of internal notes. The free text is no longer returned by this endpoint (the list and PATCH responses still return a string) |
| API-13 | **BREAKING** | `governorate` on campaign create/update/filters is now validated against an organization-country list derived from the timezone (Asia/Riyadh → Saudi cities). Egyptian values such as `القاهرة` → 422. Existing campaigns cannot be re-saved unchanged |
| API-14 | **BREAKING** | `PATCH /visits/{id}/cancel` now requires `cancel_reason` (422 `visit_cancel_reason_required`). The spec still marks it nullable |
| API-15 | **BREAKING** (decision) | Ad package prices moved to `SF_ADS_PRICE_*` environment variables, which are unset, so selecting a package returns 422 `price_pending`. Paying no longer marks a campaign paid immediately |
| API-16 | BREAKING for strict Dart models | Opportunity `academic_year_id`, `grade` and `academic_year` can now be null |
| API-17 | Potentially breaking | Team scopes: `branches: []` → 422; PATCH without `branches` now keeps the existing scope; the delegation guard applies |
| API-18 | Breaking for `m09.screen`-only users | The `/team?tab=audit` tab now needs `m09.audit.view` or `m09.record` |
| API-19 | Potentially breaking | New business rules return new 409/422 errors: visit booking availability checks, lead status → `rejected` with open tasks (409), assigning a lead to an inactive user, capacity below committed seats |
| API-20 | Potentially breaking | Campaign and delivery lists are now branch-scoped (404 for a record outside the user's scope) |
| API-21 | Additive (the client must tolerate) | New fields, at least 35 new error codes, new enum values (`crm_stage`, visit `display_status`), the template key `british` → `languages`, and redefined dashboard funnel counts |
| MOD-02 | Wrong data (not a contract change) | Several API dashboard KPI counts are wrong (e.g. `leads_without_next_follow_up` returns 2 where SQL gives 13) |

---

# 13 Frontend

**Results:**
- **Rendering:** `view:cache` OK.
- **Super-admin, 80 screens at 1440 px:** all return 200 with **0 page JavaScript errors**. Console errors appear only on 4 organization screens and come from seeded demo images hosted on `school-finder.example` (DEP-29).
- **Limited user** (`admissions@example.test`): 30 screens return 200 and 50 return 403. The 403s show the styled permission page. No 500s.
- **Accessibility:** exactly one `<h1>` on every screen, 0 inputs without a label, and visible keyboard focus. The only error view that is Arabic and RTL is the permission page; Laravel's built-in 404/419/500/503 pages are English and LTR (DEP-20).
- **Mobile (390 px), 14 screens:** no page-level horizontal overflow. Wide tables scroll inside their containers.
- **Livewire:** installed but unused. With dev dependencies installed it registers 9 routes, including `upload-file` (SEC-18).
- **Non-functional control:** the global search box in the top bar only shows a "pending" toast (MOD-20).

---

# 14 M01 Dashboard

- **Gate:** web uses `module:M01,first`, which is OK. The API is gated, but it returns other modules' sections to users without those modules (MOD-01).
- **Scope:** every query goes through the organization and branch scope; an empty branch scope matches nothing. OK.
- **Filters:**
  - The year filter applies to applications and seats only.
  - The pipeline, sources and campaign cards use "last N days" instead.
  - "Today's work" ignores both filters, and "today" is a UTC day (MOD-06).
- **Numbers:** 5 web values were checked against SQL and all match (pipeline 23/21/17/0, unassigned 0, overdue tasks 2, under review 7, applications breakdown). Defects:
  - The seats card ignores continuing students, so "available" is overstated by about 700 across the organization (MOD-03).
  - Several API KPI counts are wrong (MOD-02).
  - "Awaiting reply" shows 5 here but 8 in M02 (MOD-09).
- **States:** an empty state with a link to the readiness page exists. There is no handled error state; a failure shows the generic 500 page.
- **Performance:** 50 queries per load, constant (no N+1).

---

# 15 M02 CRM / Leads

| Capability | Status |
|---|---|
| Opportunity stages (`crm_stage`, forward-only; `ready` and `converted` set by the system only) | IMPLEMENTED |
| Outcome (open/closed, separate from the stage) | IMPLEMENTED |
| Close reason | PARTIAL. Required on `/close`, but the legacy status `rejected` closes without a written reason (MOD-14). The reason list is a pending decision |
| Academic year / grade (nullable; required for "ready") | IMPLEMENTED |
| Inquiry processing status / delivery status / waiting state (derived) | IMPLEMENTED (M01 uses a different "waiting" definition: MOD-09) |
| Assignment | IMPLEMENTED |
| Tasks | PARTIAL. No task-type field, so the "task type" filter is disabled |
| Notes / calls / activity timeline | IMPLEMENTED |
| Duplicate detection | PARTIAL. Indicator on web only, not in the API (MOD-21). Merging and leads with an unknown child are pending decisions |
| Lead overview / follow-up | IMPLEMENTED |
| Lead file | PARTIAL. All 6 tabs exist; some header actions sit in an «إجراءات» menu; the team field shows `[ ]` |
| Campaign results | PARTIAL. Attribution model and window, and package price, show `[ ]` |

**Performance:** the "no reply" count is a cross-tenant O(N²) query (DB-05). With 3,000 seeded leads and 3,000 inquiries, `/leads` takes 1.5 s.

---

# 16 M03 Visits

| Item | Status |
|---|---|
| Calendar | PARTIAL. No per-day "N من 8" capacity shown. The closed-day chip was added in round 3; the PDF's dedicated column is still absent |
| List / detail / confirmation / cancellation (reason required, who cancelled is recorded) | IMPLEMENTED |
| Availability (weekly hours, exceptions, capacity, coordinators, pause, conflicts) | IMPLEMENTED. Duration, buffer and max-advance show as pending decisions, while the code applies 45 minutes |
| Booking | PARTIAL. **Past dates are accepted.** A branch with no weekly hours set gets no rules at all (MOD-07). No locking, so over-capacity booking is possible (DB-08) |
| Attendance / no-show | **CONFLICT.** The new endpoints enforce the timing rules, but the legacy web and API `complete` endpoint records attendance or no-show at any time, even days early (MOD-04) |
| Rescheduling history | PARTIAL. Only the last previous time is stored in a column; the full history is in the audit log |
| Appointment time / no-show calculation | **CONFLICT.** Local times are compared with UTC `now()` (MOD-06) |
| Organization / branch scope | IMPLEMENTED |

---

# 17 M05 Seats / Financial

| Item | Status |
|---|---|
| Authoritative equation | `available = approved − (continuing + enrolled from admissions) − active holds` (`SeatService.php:48-89`). The matrix was verified against SQL. `ReportService::capacity` leaves out `continuing` (MOD-03) |
| Holds | Full lifecycle: number, extend once (5 days, reason required), release with reason, convert. **But:** rows are written during GETs and duplicates are possible (DB-03); creation and enrolment race (DB-01); a student holding the last seat cannot be enrolled, because the student's own hold is counted against them (DB-02); enrolment is not atomic and a duplicate registration number returns a 500 (DB-09) |
| Expiry | Computed on read, plus the `seats:expire` command scheduled daily at 03:15, which needs cron. Setting `seat_hold_auto_release=false` has no effect on availability (MOD-10). Expiry audit rows have no organization (DB-11) |
| Reservation duration | Default **30 days**; the PDF example shows 10 (DECISION REQUIRED) |
| Fee guide | Versioned (draft → approved → published), immutable once approved, and each application stores the version it saw. The legacy flat-fee write routes are still live (MOD-12) |
| Discounts / scholarships | Rules with versioning and entitlements; values pending |
| Financial permissions | `m05.finance.manage` is enforced but granted to no role (decision). Capacity changes need only `m05.record`. The legacy web fee and capacity writes are screen-only (SEC-03) |
| Immutability | Enforced in the service layer only |

---

# 18 M06 Organization Profile

- **Draft vs published:** each publish writes a JSON snapshot, which can be compared and restored. Edits still go to the live operational tables (C-7 partial).
- **Public visibility:** **no public or unauthenticated route serves profile data**, so unpublished data cannot leak today. Any future public reader must read the snapshot. Unpublished media is stored on the public disk under random file names (MOD-18). Media URLs are stored as absolute URLs built from `APP_URL` (DB-13).
- **Tenant isolation / branch ownership:** guarded. However:
  - M06 still creates and toggles operational branches through web and API (MOD-13; C-8 partial).
  - Branch-scoped users can change other branches' M06 items (SEC-08).
- **Permissions:** API publish/unpublish needs only `m06.record`, and `m06.publish` is not seeded (MOD-05).
- **Audit logging:** `org.*` events are written for all edits.
- **Security:** SVG logo upload is a stored XSS on the public disk (SEC-02).

---

# 19 Security

| Check | Result | Severity |
|---|---|---|
| CSRF | All web writes are protected, with no exclusions | OK |
| XSS (Blade) | 94 free-text columns were seeded with a script payload and 361 pages rendered: 0 unescaped hits. No `x-html`, and no `@json` inside attributes | OK |
| XSS (uploads) | SVG logo served same-origin as `image/svg+xml` with the script intact | **HIGH** (SEC-02) |
| SQL injection | Every raw expression is a constant with bound parameters; sort fields are whitelisted | OK |
| Mass assignment | No `$guarded=[]`; controllers pass only validated data | OK |
| IDOR / broken access control | Cross-tenant: OK. Within the organization: SEC-01 (CRITICAL), SEC-03 (HIGH), MOD-01, MOD-05, SEC-08 | — |
| File uploads / path traversal | Paths are generated by the server; documents are on the private disk behind signed URLs; magic-byte MIME checks. CSV import has no MIME check (LOW) | OK, apart from SEC-02 |
| Session fixation / invalidation | Session regenerated at login. Revocation gaps on suspension and password change (SEC-05) | HIGH |
| Password handling | bcrypt with 12 rounds. Register, reset and own password change use the framework default policy (minimum 8), not the organization's policy (SEC-17). API-01 can lower the minimum to 1 | MEDIUM |
| Token exposure | Hashed at rest. Reset tokens are written to the log when `MAIL_MAILER=log` (DEP-06) | HIGH (config) |
| Debug / exception leakage | API 500s have no stack trace. Web 500s show a trace when `APP_DEBUG=true` (DEP-08), and some denials cause 500s (SEC-14) | CRITICAL (config) |
| Sensitive logging | 4xx stack traces in the log (API-05); exception SQL includes token hashes | MEDIUM |
| CORS | No `config/cors.php`; the default `*` applies to the API, without credentials | LOW (SEC-16) |
| Security headers | No HSTS, X-Frame-Options/CSP, nosniff or Referrer-Policy. `X-Powered-By` is exposed. Cookies are not `Secure`, and `SESSION_PATH=/` on a domain shared with other apps | **HIGH** (SEC-09) |
| Rate limiting | No general API throttle (140 of 140 requests succeeded). `SF_API_RATE_LIMIT` is ignored because of a config-key mismatch. `api-heavy` is unused. `/register` and `/forgot-password` are not throttled | **HIGH** (SEC-07) |
| Self-deletion | `DELETE /profile` lets the last super-admin delete themselves, and audit rows lose their user | MEDIUM (SEC-11) |
| CSV export | Cells are not escaped against formula injection | MEDIUM (DB-16) |

## Known security findings recheck (S-0..S-7)

| ID | Status | Evidence |
|---|---|---|
| S-0 Inactive users / sessions | **FIXED** in its original scope. Residual: SEC-05 | `LoginRequest` uses `attemptWhen(is_active)`; `EnsureUserIsActive` is in the web group; `InactiveUserAccessTest` passes. Tokens are not revoked at suspension, refresh still works for a suspended user, and tokens revive on reactivation |
| S-1 Empty branch selection = all | **PARTIALLY FIXED** | Updating with `branches:[]` returns 422 on web and API. The legacy API `POST /team/scopes` without `branches` still stores `null` (all), with a `Deprecation` header |
| S-2 Missing M01 gate | **FIXED** | `module:M01,first`; `DashboardModuleGateTest` passes. The API dashboard leaks other sections (MOD-01) |
| S-3 Invalid filters silently dropped | **PARTIALLY FIXED** | Web M02–M05 reject them. API `/leads?status=bogus`, `/visits?status=bogus` and `/seats?status=bogus` return 200 unchanged |
| S-4 Out-of-scope branch filter ignored | **PARTIALLY FIXED** | Web lists and the API visits, applications and seats endpoints reject it. API `/leads` and web `/leads/export` and `/seats/export` ignore it |
| S-5 Mutations checked at screen level only | **PARTIALLY FIXED** | M02 web and API, and the API for M03/M04/M05, check record permission. The web M04 `ApplicationController`, web `POST /visits` and web M05 `SeatController` writes are still screen-only (SEC-03) |
| S-6 Timezone configuration | **STILL PRESENT** | `config/app.php:68` hard-codes `'UTC'`, so `APP_TIMEZONE` is ignored (MOD-06) |
| S-7 Tenant isolation | **FIXED / CONFIRMED** | Full probe across all routes and three modes: 0 leaks. `TenantIsolationTest` and the Security suite pass |

---

# 20 Performance

Measured on MariaDB with bulk data: 3,000 leads, 1,500 applications, 7,500 documents, 1,500 visits, 3,000 inquiries, 2,000 tasks, 40,000 audit rows, 5,000 delivery logs.

| Page | Queries | DB ms | Wall ms | Note |
|---|---|---|---|---|
| /dashboard | 51 | 174 | 303 | OK |
| /leads | 41 | **1,305** | **1,503** | DB-05 (O(N²) "no reply" count) |
| /leads/{id} | 43 | 104 | 431 | OK |
| /applications, first load | **1,778** | 1,709 | **2,569** | 700 writes on a GET (DB-03); N+1 (DB-04) |
| /applications, steady / `?tab=enrollment` | 1,078 / 1,078 | 359 / 1,162 | 819 / 1,898 | DB-04 |
| API /m04/queues/enrollment | **2,169** | 954 | **2,249** | DB-04 |
| API /leads | 26 | 1,134 | 1,184 | DB-05 |
| /visits tabs | ≤54 | ≤170 | ≤583 | OK |
| /reports (8 tabs) | ≤48 | ≤191 | ≤658 | OK |
| /seats | 68 | 46 | 136 | 2 queries per capacity row (MOD-16) |
| /team?tab=audit | 26 | 124 | 226 | Needs indexes (DB-14) |
| /applications/export | 16 | 238 | 1,193 | **50 MB** peak for 1,500 rows; no chunking (DB-15) |

**Other findings:**
- 7–13 identical permission queries run per request (DB-23).
- Several API lists are unbounded (API-07).
- The communications screens load every opportunity in the organization (DB-15).

---

# 21 Storage

| Upload | Validation | Disk | Download authorization | Notes |
|---|---|---|---|---|
| Application documents (API) | Extension allowlist, magic-byte MIME check, 10 MB limit, ClamAV scan, 60-minute quarantine | private `local` | `m04.document`, record scope, 10-minute signed URL | **Only files scanned `clean` can be opened** (`DocumentFileService.php:179-189`). Without clamd, documents can never be opened and there is no rescan command (DB-12). The scanner's docblock about release after quarantine is outdated. An infected replacement upload deletes the previous good file (DB-07) |
| Org media / logo (M06) | jpg/png/mp4 (50 MB); logo png/**svg** | **public** | Public by design | SVG allows stored XSS (SEC-02). The absolute URL is stored in the database (DB-13). Requires `storage:link` |
| Campaign image / creatives | jpg/png, 5 MB | private | `canSee` / `guardOwned` | Files are orphaned when a draft is deleted (DB-25) |
| CSV import | csv/txt, size limit, UTF-8, row cap | Rows stored as JSON in the database | — | Imported data is kept indefinitely (retention decision) |

No path traversal was found.

**Server limits:** uploads up to 50 MB need `upload_max_filesize` and `post_max_size` of at least 50M (DB-24, NOT VERIFIED).

---

# 22 Cache / Queue / Mail

| Item | Current | Production needs |
|---|---|---|
| Cache | `database`, but **no migration creates `cache`/`cache_locks`**; login and the API throttle use the cache, so login returns 500 | `CACHE_STORE=file`, or add the cache-table migration (**DEP-01, P0**) |
| Queue | `database`, but there are no `jobs`/`failed_jobs` tables. Nothing is queued today | `QUEUE_CONNECTION=sync` (DEP-32); no worker needed |
| Session | `database` (`sessions` table exists), path `/`, not Secure | `SESSION_PATH=/schoolfinder`, `SESSION_SECURE_COOKIE=true` (SEC-09) |
| Mail | `log`: reset and verification mails are never sent, and tokens end up in the log | SMTP (DEP-06) |
| Scheduler | `seats:expire` is scheduled daily at 03:15 and needs cron `* * * * * php artisan schedule:run`. `ads:expire-campaigns` is **not scheduled**; campaigns expire only when someone opens the list (DEP-10) | Cron, plus scheduling the ads command |
| Redis | Not needed | — |
| Storage link | Required for M06 media | `php artisan storage:link`, or a manual link if `symlink()` is disabled |
| ClamAV | `SF_CLAMAV_HOST` defaults to `127.0.0.1:3310` | clamd, or an explicit decision (DB-12) |

---

# 23 Production Configuration

| Key | Device / example | Production |
|---|---|---|
| APP_ENV / APP_DEBUG | local / true | production / **false** (DEP-08) |
| APP_URL | http://127.0.0.1:8000 | `https://syntrix-eg.com/schoolfinder` |
| APP_KEY | dev key | A new key (never copy the dev key) |
| APP_TIMEZONE | Asia/Riyadh, ignored | Decision, plus a code fix (MOD-06) |
| DB | root with an empty password | A dedicated user with a password; utf8mb4; InnoDB |
| CACHE / QUEUE | database / database | file / sync |
| SESSION | path `/`, not Secure | `/schoolfinder`, Secure |
| MAIL | log | SMTP |
| LOG | single file, debug | daily, warning |
| API_BASE_URL | set | Unused; remove or document |
| SF_* | about 40 variables read in `config/` are undocumented in `.env.example`: `SF_ADS_PRICE_*`, `SF_API_*`, `SF_CLAMAV_*`, `SF_DOCUMENTS_*`, `SF_PUBLIC_HOST` (default `schoolfinder.app`, used to build campaign landing URLs), `SF_PAYMENT_GATEWAY*`, `SF_COMMS_*`, `SF_VISIT_*`, `SF_INVITATION_TTL_HOURS`, `SF_SUPPORT_URL`, `M06_BRANCH_*_RULE`, … | Document them in a production template (DEP-28) |

**Other configuration findings:**
- **Trusted proxies:** none configured, so URLs become `http://` behind a TLS-terminating proxy (DEP-14).
- **CORS:** framework default (SEC-16).
- **`env()` outside config:** only in `DemoDataSeeder`. After `config:cache` the seeder creates `admin@example.test` with the password `changeme123` (DEP-09).
- **Public/unwanted routes:** `/register` (SEC-06), `DELETE /profile` (SEC-11), and the Livewire routes when dev dependencies are installed (SEC-18). `/up` is fine.

## Dependencies
- `composer check-platform-reqs --no-dev`: OK on PHP 8.3.6. Required extensions: ctype, dom, fileinfo, filter, hash, iconv, json, libxml, mbstring, openssl, pcre, session, tokenizer, pdo_mysql, **and intl**. `intl` is **undeclared**: without it, 38 of 80 screens return 500 (DEP-02).
- `composer audit` / `composer outdated`: **NOT VERIFIED** (network blocked). No abandoned flags appear in the lock file.
- No dev dependency is needed at runtime. `app/OpenApi` imports `nikic/php-parser`, which is declared only in require-dev and is reached through tinker (DEP-30). The OpenAPI generator gives a different result under `--no-dev` (DEP-17).
- PHP 8.2: no 8.3-only syntax was found; the runtime was NOT VERIFIED.

## Static analysis
- `pint --test`: 258 of about 556 files fail the style rules (style only; DEP-26).
- PHPStan, Larastan, Psalm, ESLint and TypeScript: not installed or configured, so not run.

## Logging & Errors
- API exceptions are always enveloped. With `APP_DEBUG=false`, web 404/419/500 show generic pages with no trace, SQL or paths.
- Reset tokens are logged when `MAIL_MAILER=log`.
- Every 4xx is logged at ERROR level (API-05).
- `LOG_STACK=single` grows without limit (DEP-22).
- Error pages are English and LTR (DEP-20).

## Documentation
- `README.md` is stale: it describes "Phase 1" with 774 tests, a default password of `password` (the code uses `changeme123`), Livewire as "ready", and an incomplete extensions list (no intl). It has no deployment section.
- `docs/ROUTES.md` still marks M02–M11 as placeholders.
- `docs/ARCHITECTURE.md` describes an `app/Http/Livewire` directory that does not exist.
- `docs/REFERENCE_CONFORMANCE.md` places M12 in the operations nav group; it now sits under M11.
- Missing: a deployment guide, cron documentation, a production `.env` template, and about 40 undocumented environment variables (DEP-27).

---

# 24 /schoolfinder Subdirectory Compatibility

Verified by running the app under a `/schoolfinder` prefix with `APP_URL=…/schoolfinder` and crawling all 80 screens with Playwright.

| Item | Result |
|---|---|
| `@vite` tags, `route()`, form actions, logout, pagination, `back()`, guest and login redirects, logout redirect | OK, all prefixed |
| **Font URLs inside the compiled CSS** | **BROKEN**: `url(/build/assets/*.woff2)` → 12 × 404 on every page (DEP-03). Fix verified: build with `ASSET_URL=/schoolfinder` |
| Password-reset and invitation links | OK (prefixed) |
| **API `Location` headers** | **BROKEN**: hard-coded `/api/v1/...` at `Api/V1/CommsController.php:163,279` and `Api/V1/ReadinessController.php:69` (DEP-11) |
| **OpenAPI `servers`** | `"/"`, so "try it out" calls the domain root (DEP-12) |
| Storage URLs | Correct only if `APP_URL` includes the prefix. M06 media stores absolute URLs, so anything uploaded before the URL is set correctly breaks (DB-13) |
| `fetch()` in Blade | 2 calls, both using server-generated URLs; OK |
| Cookies | `Path=/`, shared with the whole domain (SEC-09) |
| `public/.htaccess` | Present **on the device** but **not in version control** (DEP-04). Trailing-slash behaviour on Apache: NOT VERIFIED |
| Document root | The host must point `/schoolfinder` at `public/`, either with an alias or symlink, or by copying `public/*` and adjusting the paths in `index.php`. DECISION REQUIRED |

---

# 25 PDF Conformance (pages 1–26)

| PDF p. | Screen | Status | Evidence |
|---|---|---|---|
| 1 | M01 Dashboard | PARTIAL | All cards present. The seats card overstates "available" (MOD-03), shows grades instead of stages, and "awaiting reply" ≠ M02 (MOD-09) |
| 2 | M02 Overview | COMPLETE | 4 KPIs + 4 attention sections with working actions |
| 3 | M02 Leads | PARTIAL | No merge (D-2); a lead with an unknown child is not allowed (D-3) |
| 4 | M02 All columns | COMPLETE | `?cols=all` |
| 5 | M02 Inquiries | COMPLETE | Status and waiting axes, actions, export |
| 6 | M02 Follow-up & Tasks | PARTIAL | No task type |
| 7 | M02 Sources & Campaigns | PARTIAL | Attribution and price `[ ]`. The PDF highlights M04 in the sidebar on this page: NOT VERIFIABLE whether that is intended |
| 8 | Lead file › Application | PARTIAL | "Submit on behalf of guardian" is labelled enforced but not applied (MOD-15) |
| 9 | Lead file › Overview | PARTIAL | Some actions are in an «إجراءات» menu; team `[ ]` |
| 10 | Activity | COMPLETE | |
| 11 | Lead file › Inquiries | COMPLETE | |
| 12 | Visits inside Lead File | PARTIAL | The legacy complete endpoint bypasses timing (MOD-04) |
| 13 | Tasks inside Lead File | COMPLETE | |
| 14 | M03 Calendar | PARTIAL | No per-day capacity; UTC times (MOD-06) |
| 15 | M03 Visit List | PARTIAL | UI matches; the legacy endpoint bypasses the rules (MOD-04) |
| 16 | M03 Visit Detail | COMPLETE | Reminder delivery depends on an unconnected provider |
| 17 | M03 Availability | PARTIAL | `[مدة الموعد]` is shown while 45 minutes is applied; branches with no hours set get no rules (MOD-07) |
| 18 | M05 Seat Matrix | COMPLETE | Verified against SQL |
| 19 | M05 Seat Reservations | PARTIAL / DECISION | 30 days vs the PDF's 10; auto-release toggle has no effect (MOD-10) |
| 20 | M05 Fee Guide | PARTIAL | Legacy flat-fee writes remain (MOD-12) |
| 21 | M05 Discounts & Scholarships | COMPLETE (values `[ ]`) | |
| 22 | M06 Overview | COMPLETE (weights `[ ]`) | |
| 23 | M06 Basic Data | PARTIAL | No published-only reader; API publish bypasses approval (MOD-05) |
| 24 | M06 Branches | CONFLICT (residue) | M06 web and API still create operational branches (MOD-13) |
| 25 | M06 Education/Programs | COMPLETE | |
| 26 | M06 Facilities/Services | COMPLETE | |

**Totals: COMPLETE 12 · PARTIAL 13 · CONFLICT 1 · MISSING 0.**

Corrections to the previous audit (`docs/PDF_PAGES_1_26_AUDIT.md`):
- The no-reply threshold on page 2 is **24 hours**, not 42.
- The PDF itself refers to «الإعدادات · التواصل والإشعارات» (pages 5 and 17), so M12 under Settings is consistent with it.

**Note:** the newer 91-page design canvas implemented on 2026-10-07 was **not** used as the reference here. Where it differs from this PDF, the difference is recorded as CONFLICT or PARTIAL above.

---

# 26 Known Conflicts (current state only)

| # | State |
|---|---|
| C-1 Opportunity stages | **FIXED.** `crm_stage` and `outcome` are separate; the legacy `status` is kept and synced. The legacy close needs no reason (MOD-14) |
| C-2 Nullable academic year / grade | **FIXED** (migration 0021; readiness requires both) |
| C-3 Inquiry processing status | **FIXED** (processing, delivery and waiting axes). M01 uses its own definition (MOD-09) |
| C-4 First-class tasks | **FIXED** (`opportunity_tasks` + `TaskService`) |
| C-5 Visit rules | **PARTIALLY FIXED.** Legacy complete bypass, past bookings, UTC times, no locking |
| C-6 Fee versioning | **PARTIALLY FIXED.** Versioning done; legacy flat-fee writes and readers remain |
| C-7 Draft vs published | **PARTIALLY FIXED.** Snapshot per publish and no public reader; edits are live; API publish bypasses approval |
| C-8 Branch ownership | **PARTIALLY FIXED.** M11 registry exists; M06 create/toggle routes are still live |
| C-9 M12 sidebar | **RESOLVED.** M12 sits under Settings, consistent with the PDF; routes and permissions kept |
| C-10 M02 tabs | **FIXED.** The stages board is still reachable at `?tab=stages` |

---

# 27 Pending Decisions

**DECISION REQUIRED — these block or affect production:**

| Decision | Current behaviour | Blocks? |
|---|---|---|
| Timezone (Cairo GMT+3 per the PDF vs Asia/Riyadh in `.env`) | The app runs in UTC; the organization timezone is a label only | **Yes** (MOD-06) |
| Publishing ownership | Web: super-admin only (`m06.publish` not seeded); API: `m06.record` | **Yes** (MOD-05) |
| Reservation duration | 30 days (PDF example: 10) | **Yes** (value must be confirmed) |
| Who receives `m05.finance.manage` | No role | Yes, for M05 approvals by non-super-admins |
| Public self-registration | Open | Yes (SEC-06) |
| ClamAV in production or unscanned documents accepted | Fail-closed: documents cannot be opened | Yes (DB-12) |
| Invited users' email verification | Unverified, so API returns 403 | Yes (DEP-07) |
| Production seeding / first organization bootstrap | Demo seeder only | Yes (DEP-09) |
| Deployment model / document root under `/schoolfinder` | Undefined | Yes |
| Campaign package price (`SF_ADS_PRICE_*`) | Unset; package step blocked | Yes, for paid M07 campaigns only |
| Organization country for campaign geography | Derived from the timezone (Saudi list) | Yes, for M07 (API-13) |
| Tenant-created subscription plans | Allowed | Yes (SEC-12) |

**DECISION REQUIRED — these do not block production; the current state is shown as `[ ]` or disabled:**
- Organization switcher (name only).
- Attribution model and window (`[ ]`).
- Submit on behalf of guardian (labelled enforced but not applied; MOD-15).
- Average first-response display (`[ ]`).
- Verification badge (not grantable).
- Fee amounts and fee scope (organization-entered; demo values come only from the seeder).
- E-payment (no gateway).
- Discount rules and scholarship rules (values `[ ]`).
- Capacity update actor (any `m05.record` user).
- Inquiry no-reply threshold (24 h, UTC day).
- Support URL (unset, shown as `[قرار معلق]`).
- Detailed address (free text).
- M12 (resolved: under Settings).
- C-1 legacy status retirement.
- C-3 inquiry status architecture (implemented as three axes).
- Close-reason vocabulary.
- Duplicate merge policy.
- Child-unknown leads.
- Task reopen and postpone/cancel reasons.
- Visit duration, buffer, max advance and reminder timing.
- M06 completeness weights.
- Seat release on withdrawal.
- Saved-report sharing permission.
- Data retention for CSV imports.

---

# 28 Deployment Blockers

1. **SEC-01:** super-admin account takeover via M09 member management.
2. **DEP-01:** no `cache` table while `CACHE_STORE=database`, so login returns 500.
3. **DEP-08:** no production environment configuration. The dev `.env` has debug on, a root DB user with no password, and debug-level logging.

**P1 items that must be closed before go-live:** see §30, phases 0–3.

---

# 29 Non-Blocking Warnings

- All P2 and P3 items in the issue register below.
- Unverified items:
  - `composer audit` (network blocked).
  - PHP 8.2 runtime.
  - Apache trailing-slash and `.htaccess` behaviour on the real host.
  - Server `php.ini` upload limits.
  - Whether the device database already contains a `cache` table.
  - A concurrent probe for visit capacity (DB-08 was reproduced; MOD-08's seat race was confirmed by DB-01).
- Flutter source was not available, so compatibility was inferred from the contract only.
- 13 obsolete view files are still on the device, because the write-back cannot delete files (§3).

---

# 30 Recommended Repair Plan

**DO NOT START — awaiting explicit approval.**

**Repair Phase 0: Environment / deployment blockers**
- **Issues:** DEP-01, DEP-08, DEP-02, DEP-03, DEP-04, DEP-05, DEP-06, DEP-09, DEP-10, DEP-13 (→SEC-09 config part), DEP-14, DEP-28, DEP-32, DB-12 (decision), DEP-07 (decision).
- **Affected files:** `.env.production.example` (new), `composer.json` (`ext-intl`), `database/migrations/*cache*` (new) or `CACHE_STORE=file`, `public/.htaccess` and `storage/**/.gitignore` placeholders under version control, `bootstrap/app.php` (schedule the ads command, trusted proxies), `database/seeders/DatabaseSeeder.php` (environment guard and a production bootstrap command), `InvitationService` (verification), mail config, README / deployment guide.
- **Migrations:** possibly `create_cache_table` (additive).
- **API / Flutter impact:** none, except DEP-07 (invited users can then use the app).
- **Tests:** boot tests with `CACHE_STORE=database`; seeder guard test; invitation → API login test.
- **Rollback:** configuration only; the migration is reversible.

**Repair Phase 1: Security / tenant isolation**
- **Issues:** SEC-01, SEC-02, SEC-03, SEC-04, SEC-05, SEC-06, SEC-07, SEC-09, API-01, MOD-01, MOD-05, then SEC-08, SEC-10, SEC-11, SEC-12, SEC-13, SEC-14, SEC-15, DB-16, API-05.
- **Affected files:** `Team*Controller`, `Team/MemberLifecycleService`, `TeamService`, `DelegationGuard`, `TokenService`, `Api/V1/AuthController`, `bootstrap/app.php` (throttle, headers, exception reporting), `config/m06.php`, `OrgProfileService`, web `ApplicationController` / `VisitController` / `SeatController` / `LeadController`, `SettingService`, `Api/V1/DashboardController`, `Api/V1/OrganizationController`, `routes/auth.php`, `ProfileController`, `PermissionScopeService` (integer scope), export controllers.
- **Migrations:** seed the `m06.publish` permission (data migration).
- **API impact:** stricter 403/422/429 responses; logout revokes the whole session; dashboard sections can be null.
- **Flutter impact:** handle 429 + Retry-After; nullable dashboard sections.
- **Tests:** one regression test per finding (delegation rank, token revocation, throttle, SVG rejected, record permission on each web route, publish permission).
- **Rollback:** code only; each fix is independent.

**Repair Phase 2: Data integrity / seats / M02 / M04**
- **Issues:** DB-01, DB-02, DB-03, DB-09, DB-07, DB-04, DB-05, DB-17, DB-20, MOD-02, MOD-03, MOD-09, MOD-10, MOD-14, DB-11, DB-21.
- **Affected files:** `SeatService`, `SeatHoldService`, `M04/EnrollmentService`, `DecisionService`, `AdmissionState`, `AdmissionQueueService`, `ApplicationService`, `DocumentFileService`, `InquiryService`, `ReportService`, `DashboardService`, `PaymentService`.
- **Migrations:** unique guard on active seat holds (generated column + unique index); denormalized inquiry last-message columns + index; a backfill command.
- **API impact:** M04 queue payloads unchanged in shape but faster; dashboard counts corrected.
- **Flutter impact:** none in shape; numbers change.
- **Tests:** concurrency tests on MySQL (parallel processes), query-count tests, enrolment-at-capacity test.
- **Rollback:** the migrations are additive; keep the backfill idempotent.

**Repair Phase 3: M03 Visits**
- **Issues:** MOD-04, MOD-06 (after the timezone decision), MOD-07, DB-08, MOD-17.
- **Affected files:** `VisitService`, `VisitAvailabilityService`, `VisitController` (web and API), `config/app.php`, setting consumers.
- **Migrations:** none (maybe an index).
- **API impact:** legacy `complete` starts enforcing timing (409/422); past bookings rejected.
- **Flutter impact:** handle the new errors.
- **Tests:** timing, timezone boundary, lock.
- **Rollback:** code only.

**Repair Phase 4: M05 / M06 residue**
- **Issues:** MOD-12, MOD-13, MOD-15, MOD-18, DB-13, DB-14, DB-15, SEC-08 (M06 part).
- **Affected files:** fee and branch legacy routes (deprecate), `OrgProfileService` (store paths, not URLs), `SettingsPageService` (enforced flags), indexes.
- **Migrations:** audit_logs and interviews indexes; rewrite of media URLs to paths.
- **API impact:** legacy write endpoints deprecated (header, then 410 in a later version).
- **Flutter impact:** move to the versioned fee and M11 branch endpoints.
- **Tests:** deprecation and reader tests.
- **Rollback:** the index migrations are reversible.

**Repair Phase 5: API / Flutter regression**
- **Issues:** API-12, API-13, API-14, API-15, API-16 to API-20, API-02, API-03, API-04, API-06 (→SEC-13), API-07, DEP-11, DEP-12, DEP-17.
- **Affected files:** `Api/V1/LeadController@show` (restore the `notes` string and add `internal_notes`), `CampaignService` geography (decision), `VisitController` cancel (spec plus optional legacy default), OpenAPI generator (response schemas, success codes, 409, error enum, `servers`), exception rendering (405/415/400, 429 headers), hard-coded `Location` headers.
- **Migrations:** none.
- **API impact:** restores backward compatibility; spec becomes accurate.
- **Flutter impact:** publish a change log; Dart models made null- and unknown-enum tolerant.
- **Tests:** contract snapshot tests against the baseline spec for the 135 legacy operations.
- **Rollback:** code only.

**Repair Phase 6: Final production verification**
- Fresh MySQL install with the production `.env` under `/schoolfinder` (Apache).
- Full test suite on MySQL; fix the DB-22 tests.
- Re-run the tenant, branch and permission probes, and the subdirectory crawl.
- Load test of `/leads`, `/applications` and the M04 queues.
- `npm audit` and `composer audit` with network access.
- Flutter smoke test against staging.
- Rollback rehearsal; also fix the down() of migrations 0008 and 0012 (DB-10).

---

# Issue Register

Fields: Severity · Category · Location · Current → Expected · Evidence · Production impact · Recommended fix · Dependencies · Risk of fix · Status.
Merged duplicates are noted as "(= …)".

## P0

**SEC-01**
- **Severity / category:** P0 · AuthZ (M09).
- **Location:** `TeamController@resetMemberPassword:255`; `Api/V1/TeamController@resetMemberPassword:184` and `updateMember`; `Team/TeamActionController@status:36`.
- **Current → Expected:** any holder of `m09.members.manage` or `m09.record` can reset the password of, or suspend, any member, including super-admins → an actor may only act on members within their own delegation, and only a super-admin may act on a super-admin.
- **Evidence:** probe: a super-admin's password was changed through both web and API, and a super-admin was suspended.
- **Production impact:** account takeover of the whole organization.
- **Recommended fix:** add `DelegationGuard::assertCanManageMember` to every member mutation, and revoke the target's tokens and sessions on reset.
- **Dependencies / risk / status:** SEC-05 · Low · OPEN.

**DEP-01**
- **Severity / category:** P0 · Cache / DB.
- **Location:** `.env.example`; device `.env` `CACHE_STORE=database`; migrations.
- **Current → Expected:** there is no `cache` or `cache_locks` table → the cache works.
- **Evidence:** on a fresh database, web and API login returned 500 ("no such table: cache"). The device database was NOT VERIFIED.
- **Production impact:** nobody can log in.
- **Recommended fix:** `CACHE_STORE=file` in production, or add the `cache` table migration.
- **Dependencies / risk / status:** none · Low · OPEN.

**DEP-08** (= SEC-21)
- **Severity / category:** P0 · Config.
- **Location:** device `.env`; no production template exists.
- **Current → Expected:** `APP_DEBUG=true`, `APP_ENV=local`, DB `root` with an empty password, `LOG_LEVEL=debug` → `APP_ENV=production`, `APP_DEBUG=false`, a dedicated DB user with a password, `LOG_LEVEL=warning`.
- **Evidence:** the masked `.env`; web 500 pages show stack traces with debug on.
- **Production impact:** stack-trace, SQL and path leakage; an unsafe database account.
- **Recommended fix:** create `.env.production.example` and a deployment checklist.
- **Dependencies / risk / status:** none · Low · OPEN.

## P1

| ID | Category | Location | Current → Expected | Evidence | Impact | Fix | Deps | Risk | Status |
|---|---|---|---|---|---|---|---|---|---|
| SEC-02 (= DB-06) | Stored XSS | `config/m06.php:53`, `OrgProfileService::store` | An SVG with a script is served same-origin from the public disk → no active content served | curl 200 `image/svg+xml` with the script intact | XSS against admins and other apps on the domain | Drop SVG or sanitize it; CSP sandbox for `/storage` | — | Low | OPEN |
| SEC-03 | AuthZ (S-5) | Web `ApplicationController` 284/449/482/508/532/566; `LeadController@saveApplication`; `VisitController@store`; `SeatController` 130/166/204/234 | Screen-only users write applications, decisions, documents, capacity and fees → require `.record` / finance | Database changes observed in the probe | Privilege escalation inside the organization | Reuse the API checks or FormRequests | — | Low | OPEN |
| SEC-04 | Token lifecycle | `Api/V1/AuthController@logout`, `TokenService::rotate` | Logout leaves the refresh token valid; no reuse detection → revoke the whole session | `refresh_after_logout` 200 | Sessions live up to 30 days after logout | Revoke by `session_uuid`; revoke on reuse | — | Low | OPEN |
| SEC-05 | Session/token invalidation (S-0 residue) | `TokenService::rotate`, `MemberLifecycleService`, `TeamService::resetPassword`, password controllers | Suspension and password changes do not revoke tokens or sessions; refresh works for suspended users → revoke everything | Probe results | Compromised credentials survive a reset | `revokeAll()` + delete sessions; check `is_active` in `rotate` | — | Low | OPEN |
| SEC-06 (= DEP-16) | Registration | `routes/auth.php:15-18` | Public `/register`, no throttle → disabled in production | Probe: user created with no organization | Spam and organization-less accounts | Remove or feature-flag (DECISION) | — | Low | OPEN |
| SEC-07 | Rate limiting | `AppServiceProvider::registerApiRateLimiters`, `bootstrap/app.php` | No general API throttle; env key mismatch; `api-heavy` unused → per-user throttle | 140/140 requests 200 | Scraping, DoS | `throttleApi()`, fix the keys, heavy limiter on reports and exports, throttle register and forgot-password | — | Low | OPEN |
| SEC-09 (= DEP-13) | Headers / cookies | Global middleware, session config, `.env` | No HSTS/CSP/XFO/nosniff; cookies not Secure; `SESSION_PATH=/` → standard headers, Secure cookies, path `/schoolfinder` | curl and grep | Clickjacking; cookies shared with other apps on the domain | SecurityHeaders middleware + production `.env` | — | Low | OPEN |
| API-01 | Validation | `PUT /api/v1/settings/{group}` → `SettingController:169-186`, `SettingService::normalize` | No validation (`"false"`→true, negative numbers, array → 500) → typed, bounded values | Probes on group s11 | Weakened password policy; 500s | Reuse the `SettingsPageService` bounds | — | Low | OPEN |
| API-12 | Flutter compat | `Api/V1/LeadController@show` | `notes` string → array → keep the string; add `internal_notes` | Live response | Lead detail fails to parse in the app | Restore the field | — | Low | OPEN |
| API-13 | Flutter compat / DECISION | `CampaignService.php:100-139`, config `geo_by_country` | Governorate list depends on the timezone-derived country; Egyptian values → 422 | Live 422 | Campaign create/edit fails | Decide the organization's country source; accept or migrate existing values | Timezone decision | Medium | OPEN |
| API-14 | Flutter compat | `VisitService` cancel, `VisitController:167` | `cancel_reason` now required; spec says nullable | Live 422 | Cancelling from the app fails | Document it and update Flutter, or default a legacy reason | — | Low | OPEN |
| API-15 | Flutter compat / DECISION | `config/schoolfinder.php:666-678`, `CampaignService:529,554` | Package prices unset → 422 `price_pending` | Config | Package selection blocked | Set `SF_ADS_PRICE_*` | Pricing decision | Low | OPEN |
| DB-01 (= MOD-08 seats) | Race | `SeatService::register`, `SeatHoldService::create`, `M04/EnrollmentService::hold` | Check then write with no lock → lock the capacity row inside a transaction | Parallel processes: 2 holds and 3 enrolments into 1 seat | Over-enrolment | `DB::transaction` + `lockForUpdate` | DB-02 | Low | OPEN |
| DB-02 | Business logic | `SeatService.php:264`; `ApplicationService:368-381`; `DecisionService:76-82` | A student's own hold counts against them, so a full grade blocks enrolment; acceptance never checks capacity → allow the holder; decide on acceptance | Probe with `approved=1` | Enrolment stops once a grade is full | Add the own hold back to availability (acceptance rule is a DECISION) | DB-01 | Low | OPEN |
| DB-03 (= MOD-11) | Writes on GET | `SeatHoldService::sync` via `SeatScreenService:175` and `AdmissionState::holdRecord` | Rows written during reads; no uniqueness → write only in write paths | 700 writes on one GET; 3 duplicate active holds | Duplicate holds; lock contention | Move the sync into the write paths; unique active-hold index; backfill | DB-04 | Medium | OPEN |
| DB-04 | Performance | `M04/AdmissionQueueService:77,261`; `AdmissionState::holdRecord` | About 1 query per accepted application, loaded in full → SQL counts, eager loading, SQL pagination | 1,078–2,169 queries; 2.2–2.6 s | Timeouts as data grows | `latestSeatHold` relation + SQL pagination | DB-03 | Medium | OPEN |
| DB-05 | Performance | `InquiryService::whereWaiting:104-115` | O(N²) correlated subquery across tenants → indexed denormalized columns | EXPLAIN: DEPENDENT SUBQUERY type ALL; 1.25 s at 3,000 inquiries | `/leads` degrades quadratically | Store last direction/status/time on the root inquiry + index | — | Medium | OPEN |
| DB-07 | Data loss | `DocumentFileService.php:65-75` | An infected replacement deletes the previous good file → scan first, purge after save | Probe: old file gone; download returns 422 | Document loss | Reorder inside a transaction | — | Low | OPEN |
| DB-09 | Transactions | `SeatService.php:271-280`; M05 convert and register endpoints | Status committed before the number; a duplicate number gives 500 and "enrolled" with NULL → atomic + `Rule::unique` | Probe | Inconsistent enrolment records | Transaction + unique validation | DB-01 | Low | OPEN |
| DB-12 (= DEP-19) | Availability / DECISION | `ClamAvDocumentScanner:47-59`, `DocumentFileService:179-189` | Without clamd documents can never be opened; no rescan → working scanning or an explicit policy | Probe: 422 `file_not_scanned` after 30 days | Staff cannot open any applicant document | Provision clamd + rescan command, or a policy flag | Hosting decision | Medium | OPEN |
| DEP-02 | Platform | `composer.json`; README | `ext-intl` used 103× but undeclared → declared and documented | Without intl, 38/80 screens return 500 | Core screens down on hosts without intl | Add `ext-intl` to `require` | — | Low | OPEN |
| DEP-03 | Subdirectory assets | Vite build | Fonts use `/build/...` → prefixed | 12 × 404 per page | Arabic fonts never load | Build with `ASSET_URL=/schoolfinder` | — | Low | OPEN |
| DEP-06 | Mail | `.env` `MAIL_MAILER=log` | Mails never sent; reset tokens written to the log → SMTP | 4 reset URLs found in the log | Password reset unusable; token leak | Configure SMTP | — | Low | OPEN |
| DEP-07 | API flow / DECISION | `InvitationService.php:158`, `EnsureApiToken.php:44` | Invited users are unverified → API 403 → verify on accept, or a verification mail | Probe 403 `email_unverified` | Invited staff cannot use the app | Mark verified on token accept | DEP-06 | Low | OPEN |
| DEP-09 (= MOD-19) | Seeding | `DatabaseSeeder`, `DemoDataSeeder` | Demo data always seeded; under `config:cache` the admin gets `changeme123` → environment guard + production bootstrap | Probe | Demo data and a known password in production | Guard + `app:bootstrap` command | DECISION | Low | OPEN |
| MOD-01 | AuthZ | `Api/V1/DashboardController:31-69` | M01-only users receive M02/M04/M05/M07 data → gate each section | Probe 200 with lead and application data | Data exposure inside the organization | Per-section `can()` checks, null + reason | OpenAPI | Low | OPEN |
| MOD-02 | Data correctness | `Api/V1/DashboardController:97-166` | Grouped builders mutated, so counts are wrong (2 vs 13) → correct counts | API vs SQL | Wrong KPIs in Flutter | Clone before grouping + regression test | — | Low | OPEN |
| MOD-03 | Data correctness | `ReportService.php:352-412` | Ignores `continuing` (+700 seats) → `SeatService` equation | Screenshots + SQL | Misleading availability | Delegate to `SeatService` | — | Low | OPEN |
| MOD-04 | Data integrity (C-5) | `VisitService:188-220`; web and API `complete` | Legacy complete bypasses timing → same rules as `/attend` and `/no-show` | Probe: visits completed 4 days early | Fabricated visit outcomes | Route through `attend`/`noShow` | Flutter | Medium | OPEN |
| MOD-05 | AuthZ | `Api/V1/OrganizationController:442-448` | API publish needs only `m06.record`; `m06.publish` not seeded → same gate on web and API | Probe 200 | Approval bypass | `assertKey('m06.publish')` + seed the key | Publishing decision | Low | OPEN |
| MOD-06 (= DEP-15, S-6) | Time | `config/app.php:68` | App runs in UTC; organization timezone is a label only → one confirmed timezone applied everywhere | grep | Rules off by 3 h; wrong "today" | Decide, then apply `app.timezone` from env/org | Timezone decision | Medium | OPEN |

## P2

| ID | Category | Location | Problem → Expected | Evidence | Impact | Fix | Risk | Status |
|---|---|---|---|---|---|---|---|---|
| SEC-08 | Branch scope | `SettingsPageController` 523-558 (+API); `OrgController@toggleBranch`; `PATCH api/v1/organization/branches/{id}`; followers/reviews | Branch-scoped users change other branches' items → enforce scope | Probe database changes | Cross-branch tampering | Branch checks (organization-wide actions are a DECISION) | Low | OPEN |
| SEC-10 | Roles | `TeamService::createRole:200`, `User::isSuperAdmin` | Organization role key `super-admin` grants bypass → reserved keys; global-only check | Probe | Social-engineered escalation | Reject the key; `whereNull(organization_id)` | Low | OPEN |
| SEC-11 (= DB-18) | Accounts | `ProfileController@destroy:43` | Last super-admin can delete self; audit user set NULL → block | Probe: super-admins 1 → 0 | Organization lockout | Remove the route or guard it | Low | OPEN |
| SEC-12 | Billing / DECISION | `SubscriptionController@storePlan`, `BillingService::subscribe` | Tenant creates its own plan and subscribes → platform-only plans | Probe 201 → 200 | Limit bypass | Restrict to the platform operator | Low | OPEN |
| SEC-13 (= API-06) | Filters (S-3/S-4) | `Api/V1/LeadController:568-579`; leads and seats exports; API visits/seats status | Invalid or out-of-scope filters ignored → 422 | Probe | Wrong data and exports | `filterId` / `filterIn` | Low | OPEN |
| SEC-14 | Errors | `ApplicationController`, `SeatController` denial branches | TypeError 500 instead of 403 | Probe | Traces with debug on | Fix the return types | Low | OPEN |
| SEC-15 | Branch scope | `ApplicationController::canAccessRecord:41` | int vs string strict compare → 403 on own branch | Probe | Branch staff blocked | Normalize the scope to integers | Low | OPEN |
| API-02 | OpenAPI | `BuildOpenApiSpec`, `public/openapi.json` | Generic `data:any`, unused schemas, 201 vs 200, no 409, incomplete enum | Diff of 10 endpoints | Spec unusable for codegen | Schemas from Resources, etc. | Low | OPEN |
| API-03 (= DEP-21) | Error contract | `bootstrap/app.php:110-114` | 405 reported as `malformed_body`; invalid JSON treated as an empty body | Live | Misleading errors | Map by status; JSON parse check | Low | OPEN |
| API-04 | Error contract | `AuthController:51-59`, renderer | Lockout returns 400; 429 has no `Retry-After` | Live | Client can't back off | 429 + headers | Low | OPEN |
| API-05 | Logging | `bootstrap/app.php` | Every 4xx logged at ERROR with a trace | 39 entries in one probe session | Log flooding | `dontReport` client errors | Low | OPEN |
| API-07 | Pagination | Team/directory/holds/saved/notes/credentials/fee-schedules; `limit(100)` on campaigns and transactions | Unbounded or silently truncated | Code | Large payloads; hidden rows | Paginate (coordinate with Flutter) | Medium | OPEN |
| API-16 | Flutter compat | Opportunity resource | Year/grade nullable | Spec diff | Dart null errors | Change log; tolerant models | Low | OPEN |
| API-17 | Flutter compat | Team scopes | `[]`→422; PATCH without branches keeps the scope | Code diff | Behaviour change | Change log | Low | OPEN |
| API-18 | Flutter compat | `/team?tab=audit` | Needs `m09.audit.view` | Code diff | 403 for screen-only users | Change log | Low | OPEN |
| API-19 | Flutter compat | Visits store, lead status, assignee, capacity | New 409/422 rules | Code diff | New errors in old flows | Change log | Low | OPEN |
| API-20 | Flutter compat | Campaigns, deliveries | Now branch-scoped | Code diff | Fewer records for scoped users | Change log | Low | OPEN |
| DB-08 | Race | `VisitService::create/reschedule` | Visits double-booked past capacity | 4 bookings into capacity 1 | Overbooking | Lock the branch settings row | Low | OPEN |
| DB-10 | Rollback | migrations 0012 `down()`, 0008 `down()` | Errors 1553 / 1451 | Step-down rollback | No rollback below 0013 | Fix the `down()` order | Low | OPEN |
| DB-11 | Audit | `SeatService.php:333-340` (`seats:expire`) | Audit rows have NULL organization | Probe | Expiry invisible in the tenant audit trail | Pass the organization | Low | OPEN |
| DB-13 (= DEP-18) | Storage | `OrgProfileService.php:391`, `OrganizationMediaResource` | Absolute `APP_URL`-based media URL stored | Worktree value | Broken images after deploy | Store the path; build the URL on read; rewrite existing rows | Low | OPEN |
| DB-14 | Indexes | `audit_logs`, `interviews` | Missing `(org, created_at)`, `(org, action)`, `(org, scheduled_at)` | 60 ms distinct scans at 40k rows | Slow audit/calendar | Add the indexes | Low | OPEN |
| DB-15 | Memory | `ApplicationController:241`, `VisitController:646`, `CommsController:43`, exports | Unchunked; 50 MB for 1,500 rows | Probe | Memory exhaustion | `lazyById` + streaming | Low | OPEN |
| DB-16 | Exports | All `fputcsv` | No formula escaping | Code | Spreadsheet injection | Prefix `=+-@` cells | Low | OPEN |
| DB-17 | Payments | `PaymentService::recordExternalPayment:41-47` | Check outside a lock; reference unique across tenants | Code | Double payment record; existence leak | Lock the invoice; scope the reference by organization | Low | OPEN |
| DB-20 | Transactions | `ApplicationService` createDraft/recordDecision, `DecisionService::revise`, `DocumentFileService::store`, `SettingService::updateGroup`, … | Multi-row writes without a transaction | Code | Partial state | Wrap in transactions | Low | OPEN |
| DEP-04 | Deployment | `public/.htaccess` | Present on the device but not in version control | git ls-files | A git-based deploy routes nothing | Commit it | Low | OPEN |
| DEP-05 | Deployment | `storage/**`, `bootstrap/cache` | Not tracked; a fresh export fails to boot | Probe | Deploy from git fails | Commit `.gitignore` placeholders | Low | OPEN |
| DEP-10 | Scheduler | `bootstrap/app.php:41-44`, `ExpireAdsCampaigns` | Cron needed; ads command not scheduled | `schedule:list` | Campaigns not expired on time | Schedule it; document cron | Low | OPEN |
| DEP-11 | Subdirectory API | `Api/V1/CommsController:163,279`, `ReadinessController:69` | Hard-coded `Location: /api/v1/...` | Probe | Wrong `Location` | Use `route()` / `url()` | Low | OPEN |
| DEP-12 | OpenAPI | `SpecBuilder.php:214-216` | `servers` is `"/"` | Spec | Generated clients hit the domain root | Production URL | Low | OPEN |
| DEP-14 | HTTPS | `bootstrap/app.php` | No trusted proxies | Code | `http://` URLs behind a proxy | `trustProxies` (verify on the host) | Low | OPEN |
| DEP-17 | Build | OpenAPI generator under `--no-dev` | `--check` fails (security/tags lost) | Simulation | Wrong spec if regenerated on the server | Run only in dev; move the dependency | Low | OPEN |
| DEP-28 | Config / DECISION | `config/schoolfinder.php:644` etc. | `SF_PUBLIC_HOST=schoolfinder.app`; about 40 undocumented variables; `API_BASE_URL` unused | grep | Ads point to the wrong domain | Production template | Low | OPEN |
| DEP-32 | Queue | `.env` | `database` queue with no tables | Migrations | Future jobs fail | `QUEUE_CONNECTION=sync` | Low | OPEN |
| MOD-07 | M03 | `VisitService:126-149`, `VisitAvailabilityService:310-312` | Past bookings accepted; branches without hours have no rules | Probe (visit 19) | Backdated visits | `slot_past` check; decide the default | Low | OPEN |
| MOD-09 | Consistency | `DashboardService.php:70-76` | M01 "awaiting reply" 5 ≠ M02 8 | SQL | Conflicting numbers | Reuse `whereWaiting` | Low | OPEN |
| MOD-10 | M05 rule | `SeatService.php:66-77` vs 309-330 | Auto-release=false has no effect | Code | Setting is a no-op | Respect the setting or remove it | Medium | OPEN |
| MOD-12 | C-6 residue | `routes/web.php:145`, `routes/api.php:166`, `OrgController:607` | Legacy flat-fee writes; M06 reads legacy fees | Code | Unversioned price edits | Deprecate; read the approved version | Medium | OPEN |
| MOD-13 | C-8 residue | `routes/web.php:176-180`; API organization/branches | M06 creates operational branches | Probe 201 | Two owners of branch data | Alias to M11 or deprecate | Low | OPEN |
| MOD-14 | M02 | Legacy `POST /api/v1/leads/{id}/status`, web `PATCH /leads/{id}/status` | `rejected` closes without a reason | Probe | Reasonless closures | Require `close_reason` | Medium | OPEN |
| MOD-15 | M11 UI | `SettingsPageService.php:102,125` | Timezone and guardian proxy labelled "enforced" but not applied | grep | False assurance | Set `enforced=false` | Low | OPEN |

## P3

| ID | Area | Problem | Fix | Status |
|---|---|---|---|---|
| SEC-16 | CORS | `*` on the API | Explicit `config/cors.php` | OPEN |
| SEC-17 | Password reset | Email enumeration; default password policy; mail | Generic message; organization password rules | OPEN |
| SEC-18 (= DEP-23) | Attack surface | Unused Livewire endpoints | Remove the package | OPEN |
| SEC-19 (= API-11) | AuthZ / DECISION | Saved reports shareable with `m08.screen` | Decide | OPEN |
| SEC-20 | Validation | URL fields accept any scheme | `url:https` | OPEN |
| API-08 | Envelope | Mixed list shapes | Document; normalize in v2 | OPEN |
| API-09 | Error codes | `required`/`duplicate` never emitted; raw-code messages | Derive the code from the failed rule | OPEN |
| API-10 | Exposure | Storage paths, class names, raw model fields; `/activity` user null | URLs, morph aliases, eager loading | OPEN |
| API-21 | Flutter | Additive fields, operations and codes | Tolerant client | OPEN |
| DB-19 | Constraints | Missing uniques; races return 500 not 409 | Constraints + catch | OPEN |
| DB-21 | Rules | "Active hold" defined 5 ways; 3-day window hard-coded | Model scopes | OPEN |
| DB-22 | Tests | Two tests pass vacuously on SQLite | Use `entity_id`; CI on MySQL | OPEN |
| DB-23 | Performance | 7–13 duplicate permission queries per request | Memoize | OPEN |
| DB-24 | Storage | 50 MB uploads vs `php.ini` (NOT VERIFIED) | Set limits | OPEN |
| DB-25 | Storage | Orphaned files | Cleanup job | OPEN |
| DB-26 | Cascade | Year/branch/lead → applications CASCADE (latent) | `restrictOnDelete` | OPEN |
| DEP-20 | UI | Default English/LTR error pages | Custom Arabic error views | OPEN |
| DEP-22 | Logging | Single file, debug level | daily / warning | OPEN |
| DEP-24 | Dependencies | npm audit: 2 critical + 1 high (build-time only) | Update devDependencies | OPEN |
| DEP-25 | Build | Tailwind scans `tests/` → CSS warning | `@source not` the tests directory | OPEN |
| DEP-26 | Style | Pint: 258 files fail; no static analysis | Pint + Larastan | OPEN |
| DEP-27 | Docs | README / ROUTES / ARCHITECTURE / CONFORMANCE stale; no deployment guide | Rewrite | OPEN |
| DEP-29 | Demo data | Images at `school-finder.example` | Local placeholders | OPEN |
| DEP-30 | Dependencies | `nikic/php-parser` only in require-dev | Move to `require` or isolate | OPEN |
| DEP-31 | Assets | Empty favicon | Add favicon | OPEN |
| MOD-16 | Performance | Seat matrix: 2 queries per row | Grouped counts | OPEN |
| MOD-17 | Conformance | Seats card by grade; calendar capacity; duration shown `[ ]` while 45 applied | UI | OPEN |
| MOD-18 | Privacy | Unpublished media on the public disk | Private disk + signed URLs | OPEN |
| MOD-20 | Shell | Global search is a stub | Implement or hide | OPEN |
| MOD-21 | M02 | Duplicate flag web-only | Expose in the API | OPEN |

---

# Final Priority Matrix

| ID | Severity | Area | Problem | Production Impact | Recommended Phase |
|---|---|---|---|---|---|
| SEC-01 | P0 | M09 AuthZ | Delegated manager can reset or suspend a super-admin | Account takeover | 1 |
| DEP-01 | P0 | Cache | No cache table with `CACHE_STORE=database` | Login 500 | 0 |
| DEP-08 | P0 | Config | Dev `.env` (debug, root DB, no template) | Leakage, unsafe DB | 0 |
| SEC-02 | P1 | Upload | SVG stored XSS | XSS on the shared domain | 1 |
| SEC-03 | P1 | AuthZ | Web M03/M04/M05 writes are screen-only | Escalation inside the organization | 1 |
| SEC-04 | P1 | Tokens | Logout keeps the refresh token | 30-day stale sessions | 1 |
| SEC-05 | P1 | Tokens | No revocation on suspension or password change | Compromised credentials survive | 1 |
| SEC-06 | P1 | Auth | Open `/register` | Spam accounts | 1 |
| SEC-07 | P1 | Rate limit | No API throttle | DoS / scraping | 1 |
| SEC-09 | P1 | Headers | No security headers; insecure cookies | Clickjacking, cookie exposure | 1 (+0 config) |
| API-01 | P1 | API | Settings PUT unvalidated | Weakened policy, 500s | 1 |
| API-12 | P1 | Flutter | Lead `notes` string → array | App parse failure | 5 |
| API-13 | P1 | Flutter / DECISION | Governorate depends on the derived country | Campaign create/edit fails | 5 |
| API-14 | P1 | Flutter | Cancel requires a reason | Cancel fails in the app | 5 |
| API-15 | P1 | Flutter / DECISION | Package prices unset | Paid campaigns blocked | 0 / 5 |
| DB-01 | P1 | Seats | Race over-allocation | Over-enrolment | 2 |
| DB-02 | P1 | Seats | Own hold blocks enrolment | Enrolment stops when a grade is full | 2 |
| DB-03 | P1 | Seats | Writes on GET; duplicate holds | Duplicates, contention | 2 |
| DB-04 | P1 | Performance | M04 N+1 (about 2k queries) | Timeouts | 2 |
| DB-05 | P1 | Performance | O(N²) "no reply" query | `/leads` slow | 2 |
| DB-07 | P1 | Storage | Infected replacement deletes the good file | Document loss | 2 |
| DB-09 | P1 | Seats | Non-atomic enrolment | Inconsistent records | 2 |
| DB-12 | P1 | Storage / DECISION | No ClamAV → documents locked | Documents unusable | 0 |
| DEP-02 | P1 | Platform | `intl` undeclared | 38 screens 500 | 0 |
| DEP-03 | P1 | Subdirectory | Font URLs ignore the prefix | Fonts missing | 0 |
| DEP-06 | P1 | Mail | Mail set to log | Reset unusable; token leak | 0 |
| DEP-07 | P1 | Invitations / DECISION | Invited users unverified | App login blocked | 0 |
| DEP-09 | P1 | Seeding | Demo seeder unguarded | Demo data / default password | 0 |
| MOD-01 | P1 | M01 API | Cross-module data to M01-only users | Exposure inside the organization | 1 |
| MOD-02 | P1 | M01 API | Wrong KPI counts | Wrong app KPIs | 2 |
| MOD-03 | P1 | M01/M08 | Capacity ignores continuing students | Overstated availability | 2 |
| MOD-04 | P1 | M03 | Legacy complete bypasses timing | Fake outcomes | 3 |
| MOD-05 | P1 | M06 | API publish bypasses approval | Approval bypass | 1 |
| MOD-06 | P1 | Time / DECISION | App runs in UTC | Time rules shifted | 3 |
| SEC-08 | P2 | Branch | Cross-branch M06/M11 edits | Tampering | 1 |
| SEC-10 | P2 | Roles | `super-admin` key creatable | Escalation | 1 |
| SEC-11 | P2 | Accounts | Last admin self-delete | Lockout | 1 |
| SEC-12 | P2 | Billing / DECISION | Tenant-made plans | Limit bypass | 1 |
| SEC-13 | P2 | Filters | Invalid or out-of-scope filters ignored | Wrong data | 1 |
| SEC-14 | P2 | Errors | 500 instead of 403 | Traces | 1 |
| SEC-15 | P2 | Branch | int/string scope mismatch | Staff blocked | 1 |
| API-02 | P2 | OpenAPI | Inaccurate spec | No codegen | 5 |
| API-03 | P2 | Errors | 405 / bad-JSON mapping | Misleading | 5 |
| API-04 | P2 | Errors | 429 contract | Bad backoff | 5 |
| API-05 | P2 | Logging | 4xx logged as errors | Log flood | 1 |
| API-07 | P2 | Pagination | Unbounded lists | Large payloads | 5 |
| API-16 | P2 | Flutter | Nullable year/grade | Null errors | 5 |
| API-17 | P2 | Flutter | Scope semantics | Behaviour change | 5 |
| API-18 | P2 | Flutter | Audit tab permission | 403 | 5 |
| API-19 | P2 | Flutter | New business-rule errors | New 409/422 | 5 |
| API-20 | P2 | Flutter | Branch-scoped lists | Fewer rows | 5 |
| DB-08 | P2 | M03 | Visit booking race | Overbooking | 3 |
| DB-10 | P2 | Migrations | Two failing `down()` methods | No rollback | 6 |
| DB-11 | P2 | Audit | Expiry audit has no organization | Invisible audit | 2 |
| DB-13 | P2 | Storage | Absolute media URLs | Broken images | 4 |
| DB-14 | P2 | Indexes | Missing audit/interview indexes | Slow | 4 |
| DB-15 | P2 | Memory | Unchunked exports | Memory exhaustion | 4 |
| DB-16 | P2 | Exports | CSV injection | Spreadsheet attack | 1 |
| DB-17 | P2 | Payments | Lock / reference scope | Double record | 2 |
| DB-20 | P2 | Transactions | Multi-row writes without a transaction | Partial state | 2 |
| DEP-04 | P2 | Deploy | `.htaccess` untracked | Routing broken on git deploy | 0 |
| DEP-05 | P2 | Deploy | Storage directories untracked | Boot fails | 0 |
| DEP-10 | P2 | Scheduler | Cron / ads command not scheduled | Late expiry | 0 |
| DEP-11 | P2 | Subdirectory | Hard-coded `Location` | Wrong URL | 5 |
| DEP-12 | P2 | OpenAPI | `servers "/"` | Wrong base | 5 |
| DEP-14 | P2 | HTTPS | No trusted proxies | http URLs | 0 |
| DEP-17 | P2 | Build | OpenAPI under `--no-dev` | Wrong spec | 5 |
| DEP-28 | P2 | Config | `SF_PUBLIC_HOST`, undocumented variables | Wrong ad domain | 0 |
| DEP-32 | P2 | Queue | `database` queue without tables | Future failure | 0 |
| MOD-07 | P2 | M03 | Past bookings | Backdated visits | 3 |
| MOD-09 | P2 | M01/M02 | Waiting count mismatch | Conflicting numbers | 2 |
| MOD-10 | P2 | M05 | Auto-release no-op | Ineffective setting | 2 |
| MOD-12 | P2 | M05 | Legacy fees | Unversioned edits | 4 |
| MOD-13 | P2 | M06/M11 | Two branch owners | Inconsistency | 4 |
| MOD-14 | P2 | M02 | Reasonless legacy close | Data quality | 2 |
| MOD-15 | P2 | M11 | "Enforced" labels false | False assurance | 4 |
| SEC-16 | P3 | CORS | `*` origin | Minor | Post |
| SEC-17 | P3 | Reset | Enumeration / policy | Minor | Post |
| SEC-18 | P3 | Dependencies | Livewire unused | Surface | Post |
| SEC-19 | P3 | AuthZ | Saved-report sharing | Minor | Post |
| SEC-20 | P3 | Validation | URL schemes | Phishing links | Post |
| API-08 | P3 | Envelope | List shapes | Complexity | Post |
| API-09 | P3 | Errors | Coarse codes | Client handling | Post |
| API-10 | P3 | Exposure | Internals in payloads | Minor | Post |
| API-21 | P3 | Flutter | Additive changes | Tolerance | 5 |
| DB-19 | P3 | Constraints | Missing uniques | Duplicates | Post |
| DB-21 | P3 | Rules | Duplicated definitions | Inconsistency | Post |
| DB-22 | P3 | Tests | Vacuous tests | False confidence | 6 |
| DB-23 | P3 | Performance | Duplicate permission queries | Overhead | Post |
| DB-24 | P3 | Storage | `php.ini` limits | Failed uploads | 0 |
| DB-25 | P3 | Storage | Orphaned files | Disk use | Post |
| DB-26 | P3 | Cascade | Latent cascades | Future data loss | Post |
| DEP-20 | P3 | UI | English error pages | UX | Post |
| DEP-22 | P3 | Logging | Single / debug log | Growth | 0 |
| DEP-24 | P3 | Dependencies | npm audit (dev) | None at runtime | Post |
| DEP-25 | P3 | Build | CSS warning | Cosmetic | Post |
| DEP-26 | P3 | Style | Pint / no static analysis | Maintainability | Post |
| DEP-27 | P3 | Docs | Stale docs, no deployment guide | Operator error | 0 |
| DEP-29 | P3 | Demo | External demo images | Demo only | Post |
| DEP-30 | P3 | Dependencies | php-parser in dev only | Fragile | Post |
| DEP-31 | P3 | Assets | Favicon | Noise | Post |
| MOD-16 | P3 | Performance | Seat matrix queries | Scale | Post |
| MOD-17 | P3 | Conformance | Minor UI gaps | Cosmetic | Post |
| MOD-18 | P3 | Privacy | Public unpublished media | Low | Post |
| MOD-20 | P3 | Shell | Search stub | Dead control | Post |
| MOD-21 | P3 | M02 | Duplicate flag web-only | Gap | Post |

**STOP.** No issue has been fixed. The repair phases above start only after explicit approval.
