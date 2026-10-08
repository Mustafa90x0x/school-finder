# Phase 1: Shared security, authorization, validation and UI foundation

**Date:** 2026-10-07
**Implementation map:** `docs/PDF_PAGES_1_26_AUDIT.md` §6 and §8 step 1
**Scope:** S-0, S-1, S-2, S-3/S-4, T-1, the reusable Blade components, and Form Requests for the routes touched here.
**Out of scope (unchanged):** pages 1–26 themselves, C-1 … C-10, and every `[ ]` / NEEDS_DECISION value. No migrations were added.

How it was run: a shell on the developer's machine was unavailable, so the work was done on a byte-for-byte copy of the project. Dependencies came from the project's own `composer.lock` and `package-lock.json`. All commands below ran there. Only the files listed in §2 were written back to the project. Nothing was reset, reverted or deleted.

---

## 1. Implemented changes

### S-0: inactive members can't use the web panel
- **Login:** `LoginRequest::authenticate()` now uses `Auth::attemptWhen()` with an `is_active` callback. The callback runs only after the password is verified, so a wrong password still returns the generic `auth.failed`. The account state is revealed only to someone who knows the password, the same behaviour as `/api/v1/auth/login`. An inactive account gets `messages.auth.account_inactive`. Failed attempts still count toward the existing rate limiter.
- **Existing sessions:** new middleware `EnsureUserIsActive` is appended to the **web** group only. If the session user's `is_active` is explicitly `false`, it logs them out, invalidates the session, regenerates the CSRF token and redirects to `/login` with the Arabic message. JSON requests get a 401.
- **API:** untouched. `/api/v1` has no session and `TokenService` already rejects inactive users.

### S-1: an empty branch selection never widens scope
Meaning of `role_user.branch_scope` is unchanged: `null` = all branches, `[..]` = those branches only. The rules now live in one place, `TeamService::resolveBranchScope()` (it replaces `normalizeBranchScope()`):

| Input | Result |
|---|---|
| explicit "all branches" (`all_branches = true`) | `null` (all branches) |
| explicit "all" **and** a branch list | 422 `branches` (*"لا يجتمع «كل الفروع» مع قائمة فروع محددة"*) |
| non-empty branch list | those IDs, after checking **all** belong to the organization (an unknown or cross-tenant ID → 422 naming the ID; existing behaviour kept) |
| **empty list** | **422 `branches`** (*"حدّد فرعاً واحداً على الأقل، أو اختر «كل الفروع» صراحةً"*) |
| branches **absent on update** | **current scope kept** (changing only the role can no longer widen access) |
| branches absent on create (service level) | 422 |

- **Web** (`POST/PATCH /team/scopes`): new `App\Http\Requests\Team\ScopeAssignmentRequest`. The explicit signal is the existing checkbox `branches[_all]=1`. The form always describes the full desired state, so no branch ticked means an empty list, which is rejected. The `scope_form` error key used by `team/tabs/scope.blade.php` is preserved.
- **API** (`POST/PATCH /api/v1/team/scopes`): see §9 for the contract impact.
- **Seeder:** `DemoDataSeeder` relied on `branches => []` meaning "all" for the demo registrar. It now passes `all_branches => true`, so the seeded data is the same as before.

### S-2: web dashboard behind M01
- `GET /dashboard` now carries `module:M01,first`, the same `m01.screen` key the API checks with `api.module:M01`.
- `EnsureModuleAccess` takes an optional second argument `first`. On a denied **GET** it redirects to the first module the user *can* open (catalog/sidebar order) via the new `PermissionScopeService::firstViewableModule()`. If the user can open no module, the existing "نقص صلاحية" page (403) is shown. Nothing is granted implicitly, no role definition changed, and every other route behaves exactly as before.
- The project had no "first permitted module" mechanism, so this is the smallest addition consistent with the existing denial UX. Login still redirects to `route('dashboard')`, which then forwards users without M01 to a module they hold.

### S-3 / S-4: invalid list filters are rejected, never ignored
New small, module-specific Form Requests under `app/Http/Requests/Filters/`:

| Route(s) | Request | Validated filters |
|---|---|---|
| `GET /leads` (M02) | `LeadIndexRequest` | `status` (opportunity stage, or inquiry status on `tab=inquiries`, exactly as the controller reads it), `source`, `branch` (**in the user's branch scope**), `year` (own org), `assignee` (own org member or `none`), `campaign` (own org or `none`), `grade`, `due`, `search`, `preview` |
| `GET /visits`, `GET /visits/export` (M03) | `VisitIndexRequest` | `branch` (scope), `coordinator` (own member or `none`), `type`, `status` (display status), `search` |
| `GET /applications`, `GET /applications/export` (M04) | `ApplicationIndexRequest` | `status` (`LIST_STATUSES`), `source`, `branch` (scope), `year`, `assignee`, `grade`, `search` |
| `GET /seats` (M05) | `SeatIndexRequest` | `branch` (scope), `year` |

Shared base `ListFilterRequest` (≈100 lines, no business logic):
- Vocabularies come from the **existing** config and services. No new statuses were added (C-1 deferred).
- On failure, a request carrying an invalid value **returns no data**. It redirects to the same screen with **only the rejected keys removed** (so it can't loop) and puts errors in the `filters` bag. JSON callers get the standard 422.
- `<x-error-summary bag="filters">` was added at the top of the four list views, telling the user which filter was rejected.
- Navigation parameters (`tab`, `view`, `when`, `date`) keep their existing fallback on purpose. Their fallback *is* the default view, and `REFERENCE_CONFORMANCE.md` keeps legacy links (`?tab=tasks`, `?tab=ledger` …) working.
- Before this change, `GET /applications/export?status=bogus` exported **every** application in scope. It is now rejected.

**Found and fixed while touching M05 (branch isolation):** the fee-guide query in `SeatController@index` had **no branch scope**. A branch-scoped user saw the fees of every branch in the organization. It now uses the same `$branchScope` as capacities and reservations on that screen. Org-wide users see no change.

### T-1: deterministic tests
`phpunit.xml` now pins test-only values with `force="true"`: `APP_KEY` (a random test key, not a secret), `APP_LOCALE=ar`, `APP_FALLBACK_LOCALE=en`, `SF_ADMIN_EMAIL`, `SF_ADMIN_PASSWORD=password`, `SF_ADMIN_NAME`, `SF_LIMITED_EMAIL`, `SF_LIMITED_NAME`. Verified with a scratch `.env` whose `SF_ADMIN_PASSWORD` has a *different* value (880/880 pass), and with **no `.env` at all** via `vendor/bin/phpunit` (880/880 pass). `.env` / `.env.example` untouched.

---

## 2. Files changed

**Modified (23)**
```
app/Http/Controllers/Api/V1/TeamController.php   S-1 API: all_branches, [] rejected, PATCH keeps scope, Deprecation header
app/Http/Controllers/ApplicationController.php   S-3: index/export use ApplicationIndexRequest
app/Http/Controllers/LeadController.php          S-3: index uses LeadIndexRequest
app/Http/Controllers/SeatController.php          S-3: index uses SeatIndexRequest; fee guide branch-scoped
app/Http/Controllers/TeamController.php          S-1 web: storeScope/updateScope use ScopeAssignmentRequest
app/Http/Controllers/VisitController.php         S-3: index/export use VisitIndexRequest
app/Http/Middleware/EnsureModuleAccess.php       S-2: optional "first" fallback
app/Http/Requests/Auth/LoginRequest.php          S-0: attemptWhen(is_active)
app/Services/PermissionScopeService.php          S-2: firstViewableModule()
app/Services/TeamService.php                     S-1: resolveBranchScope() replaces normalizeBranchScope()
docs/PDF_PAGES_1_26_AUDIT.md                     §6.1 status after Phase 1; migration count corrected (42 → 39)
bootstrap/app.php                                S-0: EnsureUserIsActive appended to the web group
database/seeders/DemoDataSeeder.php              S-1: explicit all_branches for the demo registrar
lang/ar/messages.php, lang/en/messages.php       auth.account_inactive, team.branches_required/_all_conflict, filters.*, ui.*
phpunit.xml                                      T-1
public/openapi.json                              regenerated: +all_branches on team/scopes POST/PATCH (additive)
resources/views/{leads,applications,visits,seats}/index.blade.php   <x-error-summary bag="filters"> (2 lines each)
routes/web.php                                   S-2: dashboard → module:M01,first
tests/Feature/TeamM09Test.php                    see §7 (one fixture adjusted)
```

**Added (22)**
```
app/Http/Middleware/EnsureUserIsActive.php
app/Http/Requests/Team/ScopeAssignmentRequest.php
app/Http/Requests/Filters/{ListFilterRequest,LeadIndexRequest,VisitIndexRequest,ApplicationIndexRequest,SeatIndexRequest}.php
resources/views/components/{data-table,filter-bar,status-badge,action-button,confirmation-dialog,form-field,error-summary,pagination,permission-gate}.blade.php
tests/Feature/Security/{InactiveUserAccessTest,BranchScopeAssignmentTest,DashboardModuleGateTest,ListFilterValidationTest}.php
tests/Feature/Components/UiComponentsTest.php
docs/PHASE_1_IMPLEMENTATION.md
```
No migration, no route added or removed (244 before and after; only the dashboard's middleware changed), no new permission key.

---

## 3. Security findings fixed

| Audit ID | Before | After |
|---|---|---|
| S-0 | Inactive member could sign in on the web; existing sessions kept working | Sign-in refused (after password check); next web request ends the session |
| S-1 | `branches: []` / nothing ticked → **all branches**; API PATCH of role only → **all branches** | Empty → 422; PATCH without branches keeps scope; "all" needs an explicit signal |
| S-2 | `/dashboard` open to any verified user | `m01.screen` required; others forwarded to a permitted module or 403 |
| S-3 | Unknown `status`/`source`/`type`/`year`/`assignee`/`campaign` silently ignored (list *and* export widened) | Rejected; no data returned for the invalid request |
| S-4 | Out-of-scope or cross-tenant `branch` filter silently ignored | Rejected |
| (new) | M05 fee guide not branch-scoped | Branch-scoped like the rest of the screen |
| T-1 | Suite needed `SF_ADMIN_PASSWORD=password` in the developer's `.env` | Pinned in `phpunit.xml` |

## 4. Authorization changes
- One route gate added: `dashboard` → `module:M01,first`.
- `EnsureModuleAccess` gained an optional, opt-in fallback argument. All existing `module:Mxx` usages are unaffected.
- New read helper `PermissionScopeService::firstViewableModule()`. No new permission keys, roles or grants.
- `<x-permission-gate>` and `<x-action-button :permission>` call `PermissionScopeService::can()/canKey()`. They are display aids only; server checks remain authoritative.

## 5. Validation changes
- Form Requests introduced **only** for the routes touched: `ScopeAssignmentRequest` (web team scopes) and the four list-filter requests. The rest of the project keeps its inline validation, as instructed.
- Arabic messages: `messages.filters.*` (with per-filter attribute names), `messages.team.branches_required`, `messages.team.branches_all_conflict`, `messages.auth.account_inactive`. English counterparts were added too.

## 6. New reusable components (`resources/views/components/`)
None existed under these names; existing components (`badge`, `card`, `modal`, `tabs`, `state-*`, `page-header`, `stat-card`, `input-error` …) were reused, not duplicated.

| Component | What it does | Notes |
|---|---|---|
| `x-data-table` | headers, rows (`data_get`) **or** a free `<tr>` slot, optional `row-actions` closure, empty state (`x-state-empty`), loading state (`x-state-loading`), `footer` slot | horizontal scroll inside a focusable `role="region"`; `<th scope="col">`; sr-only caption; RTL alignment |
| `x-filter-bar` | GET search + select filters + apply + reset; `preserve` keeps e.g. `tab` | shows `filters` bag errors (summary + per-field `aria-invalid`) |
| `x-status-badge` | label + tone, or `value` + existing `colors` map + `label-key`, semantic `state`, optional `icon` / `dot` | status is always written as text (not colour-only); unknown tone → gray; **no new statuses** |
| `x-action-button` | button / link / submit, variants, sizes, icon; `disabled` + `reason` → «ممنوع الآن — {action}: {reason}» linked via `aria-describedby`; `permission` / `permission-key` | reason text comes from the caller (server rule), never invented |
| `x-confirmation-dialog` | real form (CSRF + method spoofing), optional reason textarea, `role="alertdialog"`, Escape to close, focus trap, focus returned to trigger | opened with `$dispatch('sf-confirm-open', name)` |
| `x-form-field` | label, input / select / textarea or custom slot, hint, required (visual + sr-only), error from any bag, disabled, `old()` | `aria-invalid` + `aria-describedby` wiring |
| `x-error-summary` | lists one error bag (or selected keys), `role="alert"`, renders nothing when empty | used now on the four list screens |
| `x-pagination` | range «1–8 من N» / simple page, prev/next, optional page numbers with `aria-current` | uses the paginator's own URLs; page size and query semantics unchanged |
| `x-permission-gate` | show if permitted; `denied` slot; `fallback="reason"`; closed when misconfigured | wraps `PermissionScopeService` (no second auth system) |

Apart from the error summary on the four list screens, the components are **not yet applied to pages 1–26**. Phases 2–4 will use them. `npm run build` succeeds and the new utility classes compile into the bundle (see §8).

## 7. Tests added (62 new tests, 5 files)
- `Security/InactiveUserAccessTest` (6): active login OK; inactive login refused; inactive state not revealed on wrong password; live session ended on next request; inactive session can't POST; API login unchanged (201 / 403 `account_inactive` / 401 `invalid_credentials`).
- `Security/BranchScopeAssignmentTest` (17): web and API, covering a specific branch → only that branch; `[]` / nothing ticked → rejected and scope unchanged; explicit all → `null` with correct audit old/new values; all + list → rejected; unknown and cross-org IDs → rejected; API PATCH without branches keeps scope; legacy POST without branches flagged `Deprecation`; explicit flag not flagged.
- `Security/DashboardModuleGateTest` (9): with M01 → 200; super-admin → 200; without M01 → first permitted module; never sees dashboard numbers; no module at all → 403; M01 not implied; login landing; API gate still 403 / 200.
- `Security/ListFilterValidationTest` (20): M02/M03/M04/M05 invalid branch / status / source / type / coordinator / year / assignee / campaign; out-of-scope and cross-org branch; redirect drops only the rejected key; error summary rendered; M04 export with a bad status doesn't export; M05 fee guide branch-scoped; valid filters unchanged.
- `Components/UiComponentsTest` (10): render and accessibility contract of each component.

**One existing test adjusted (not weakened):** `TeamM09Test::test_scope_can_be_updated_with_audit` posted `branches: []` as its way of saying "all branches", which is exactly the S-1 defect. It now posts the explicit `branches[_all]=1`; its intent (role switch + audit row) and assertions are unchanged. Rejection of `[]` is asserted in the new security tests. `TeamApiTest::test_omitting_branches_means_every_branch` was kept unchanged and still passes (legacy contract, §9).

## 8. Test and tool results (actual output)

| Command | Result |
|---|---|
| `php artisan test` | **880 passed (6,242 assertions)**, 0 failed, ≈54 s (818 before + 62 new) |
| `vendor/bin/phpunit` with **no `.env` file** | **OK (880 tests, 6,242 assertions)** |
| `php artisan route:list --except-vendor` | **244 routes**, identical to the pre-phase list; only `dashboard` gained `EnsureModuleAccess:M01,first` |
| `php artisan migrate:status` | **39 / 39 Ran**, 0 pending (no migration added). *The audit's "42" was a miscount and is corrected there.* |
| `php artisan api:openapi --check` | «العقد مطابق للتطبيق (108 مسار، 135 عملية)» |
| `php artisan view:cache` | «Blade templates cached successfully» |
| `npm ci && npm run build` | ✓ built (`app-*.css` 86 kB, `app-*.js` 108 kB); new component utilities present in the CSS |

`public/build` is git-ignored and was **not** written back to the project. Run `npm run build` locally once so the new component classes are in your served CSS. (The local bundle is ~130 kB versus 86 kB here, so the build environments differ; rebuilding locally avoids mixing outputs.)

## 9. API contract impact
The response envelope, error codes and authentication are unchanged. Only `/api/v1/team/scopes` changed:

| Request | Before | After |
|---|---|---|
| `POST` / `PATCH` with `"all_branches": true` | n/a | **new, additive:** all branches (`covers_all_branches: true`) |
| `"branches": [3, 5]` | those branches | unchanged |
| `"branches": []` | **all branches** (silent escalation) | **422**, `errors[0].field = "branches"` |
| `PATCH` without `branches` | **all branches** | current scope kept |
| `POST` without `branches` (and no `all_branches`) | all branches | **unchanged (legacy, deprecated)**: all branches, plus response headers `Deprecation: true` and `X-SF-Deprecation` |
| `all_branches: true` + non-empty `branches` | n/a | 422 `branches` |

Why legacy POST omission was kept: no Flutter client exists in this repository (`API_AUDIT.md` §5), so actual usage of `[]` / omission can't be verified. The existing test `test_omitting_branches_means_every_branch` documents omission as the contract. Only the escalation paths (`[]`, PATCH omission) were closed. **Decision needed:** when the mobile client sends `all_branches`, remove the legacy omission rule (one line in `Api\V1\TeamController::validateScope`).

`public/openapi.json` was regenerated by the project's own `php artisan api:openapi --pretty`. The only diff is the new optional `all_branches` property on the two operations; the file's original trailing CRLF was preserved.

## 10. Remaining decisions (not decided here)
- Removal date for the legacy "POST without branches = all" API rule (§9).
- Everything already listed in audit §5 (attribution model/window, reservation duration, 42 h vs 4 h, timezone, publish ownership, fee and discount values, e-payment, guardian proxy, `[اسم المؤسسة]`, support URL).
- C-9 (M12 in the sidebar) and C-10 (M02 tabs).

## 11. Deferred findings
- **C-1 … C-10:** all deferred to Phases 2–5, untouched.
- **S-5** (writes gated only at screen level) and **S-6** (timezone): not part of Phase 1.
- **M05 audit ledger** in `SeatController@index` (`AuditLog` where `module = M05`, last 50) is organization-wide, not branch-scoped. Audit rows have no branch column, so scoping needs a design decision.
- **Navigation parameters** (`tab`, `view`, `when`, `date`) still fall back to the default view on unknown values (intentional, §1).
- **Test-run quirk (pre-existing):** running a *subset* that starts with a non-seeded class and then a `$seed = true` class can fail, because `RefreshDatabase` migrates and seeds once per process. The full suite and per-file runs are green. Also pre-existing: `php artisan test` (not `vendor/bin/phpunit`) emits a warning per test when **no** `.env` file exists at all; tests still pass.
- `docs/ROUTES.md` / `docs/PERMISSIONS.md` were not regenerated. The only routing change is the dashboard middleware, documented here.
