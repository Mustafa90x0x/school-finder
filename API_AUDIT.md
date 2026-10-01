# School Finder — Laravel API Audit

**Report type:** Read-only pre-integration audit
**Date:** 2026-09-27
**Backend audited:** `C:\wamp64\www\School Finder` (Laravel 12)
**Client audited:** see Section 5 — no matching Flutter project is currently present on disk
**Verification basis:** `php artisan route:list --json` (111 routes), full source read of `routes/`, `app/`, `config/`, `database/`
**Code modified during audit:** none

> This report records what the backend actually implements today. It does not invent endpoints.
> Every endpoint listed as "proposed" is a recommendation, not an existing contract.

---

## 1. Executive Summary

School Finder has **no API**. It is a server-rendered Laravel 12 monolith that returns Blade HTML
and `302` redirects. There is no `routes/api.php`, no token authentication, no JSON serialization
layer, no API resources, and no policies.

Consequences for a Flutter integration:

- A Flutter client **cannot** consume this application today without backend work.
- Authentication is cookie/session based; there is no way to obtain, refresh, or revoke a token.
- Error signalling is HTML (`403`) or a redirect with flashed session errors — not machine-readable.
- 79 of the 111 routes are module-permission gated, and that gate is Blade-specific.

The domain logic, however, is substantial and well-factored: 14 services, 34 models, 28 migrations,
a 65-permission catalogue, a 12-module catalog, audited state machines for opportunities and
applications, and an authoritative seat-capacity equation. The gap is the **delivery layer**
(routing, auth, serialization, error contract), not the domain layer.

The recommended path is to add a versioned JSON API (`/api/v1`) that wraps the existing services,
rather than to rewrite the domain layer.

---

## 2. Scope, Method & Constraints

**In scope**

- Actual route inventory and middleware.
- Actual authentication and authorization behaviour.
- Domain services, models, migrations, seeders.
- Request validation rules and response behaviour.
- Pagination, filtering, search, sorting.
- Entities the client would need, and whether they exist.
- Defects and risks discovered during the read.

**Out of scope (not performed, per instruction)**

- No Phase 1 implementation.
- No Laravel/Flutter/database/UI/auth modification.
- No test execution, no migration run, no seed run.
- No new endpoints, resources, or mock data.

**Method**

| Step | Command / action |
|---|---|
| Route enumeration | `php artisan route:list --json` → 111 route records |
| Route grouping | Parsed JSON by `EnsureModuleAccess:<code>` middleware parameter |
| Source review | Read of `routes/web.php`, `routes/auth.php`, `bootstrap/app.php`, `config/`, `app/` |
| Schema review | Read of all 28 migrations in `database/migrations` |
| Catalogue review | `config/schoolfinder.php`, `database/seeders/RolesAndPermissionsSeeder.php` |
| Client review | Filesystem search for a Flutter project; see Section 5 |

**Verification note.** Counts in this report are derived from the route JSON, not from source
introspection, so they reflect the *registered* application, not what the source appears to
declare.

---

## 3. Project Identification & Path Disambiguation

Three distinct codebases are present on this machine. Only one is the School Finder backend.

| Path | Identity | Relevance |
|---|---|---|
| `C:\wamp64\www\School Finder` | Laravel 12 + Breeze + Livewire 4 institution panel (M01–M12) | **Audit target** |
| `C:\wamp64\www\syntrix-web-dashbord` | Syntrix CMS/AI dashboard | Unrelated. It has a real `routes/api.php` with `/api/v1` and Sanctum. **Not** a School Finder backend — do not point a client at it. |
| `C:\wamp64\www\syntrix-web-new` | Second Syntrix project | Unrelated. |

The Syntrix projects are the reason a naive search for "the School Finder API" produces a false
positive: `syntrix-web-dashbord\routes\api.php` genuinely contains `/api/v1` routes with Sanctum
token auth. That is a different application with a different domain (CRM/marketing/AI) and a
different schema. It is **not** evidence that School Finder has an API.

The School Finder backend is confirmed to have **no** `api` route prefix, **no**
`routes/api.php`, and **no** Sanctum/Passport/JWT entry in `composer.json` or `composer.lock`.

---

## 4. Backend Architecture

### 4.1 Framework and toolchain

| Item | Value | Source |
|---|---|---|
| PHP | `^8.2` | `composer.json` |
| Laravel | `^12.0` | `composer.json` |
| Auth scaffolding | `laravel/breeze ^2.4` (dev requirement) | `composer.json` |
| Frontend interactivity | `livewire/livewire ^4.4` (dev requirement) | `composer.json` |
| Server-rendered views | Blade + Tailwind component set (`x-app-layout`, `x-card`, `x-stat-card`) | `resources/views` |
| Asset build | Vite | `vite.config.js` |
| Session driver | `database` (env-overridable) | `config/session.php` |
| Session lifetime | `120` minutes | `config/session.php` |
| Session cookie SameSite | `lax` | `config/session.php` |

Note that Breeze and Livewire are declared in `require-dev`, not `require`. For a production
deployment that matters: `composer install --no-dev` would omit them. This is a packaging concern
for the operator, not an API concern, but it is recorded here because it affects whether the
existing app boots at all.

### 4.2 Routing configuration

`bootstrap/app.php` registers exactly one route file:

```php
->withRouting(
    web: __DIR__.'/../routes/web.php',
    commands: __DIR__.'/../routes/console.php',
    health: '/up',
)
```

No `api:` key is passed. Therefore the `api` middleware group and the `/api` prefix are never
applied, and `routes/api.php` would be ignored even if it existed.

The only custom middleware alias is:

```php
$middleware->alias(['module' => EnsureModuleAccess::class]);
```

### 4.3 Application layering

```
app/
├── Http/
│   ├── Controllers/        13 controllers (+ 9 Breeze Auth controllers)
│   ├── Middleware/         1 custom middleware (EnsureModuleAccess)
│   └── Requests/           2 form requests (ProfileUpdateRequest, LoginRequest)
├── Models/                 34 Eloquent models
├── Services/               14 domain services
├── Support/                1 (ModuleCatalog)
└── View/Components/        Blade components
```

The separation is deliberate and healthy: controllers do validation and scoping, services own
workflow rules, and the audit trail is centralised in `AuditLogService`. Most services write an
`audit_logs` row for every state change.

**No `app/Policies` directory exists.** Authorization is implemented ad hoc inside controllers and
the module middleware, not as policies.

**No `app/Http/Resources` directory exists.** Nothing serializes models to a response shape.

### 4.4 Services (14)

`ApplicationService`, `AuditLogService`, `BillingService`, `CampaignService`, `CommsService`,
`CurrencyService`, `OpportunityService`, `OrgService`, `PermissionScopeService`, `ReportService`,
`SeatService`, `SettingService`, `TeamService`, `VisitService`.

This service layer is the primary asset for the API work: it is already transport-agnostic and
audited, so a JSON API can be a thin controller layer over it.

### 4.5 Notable absence: a "current user" concept

There is no endpoint or action that returns the authenticated user's identity, organization,
branch scope, or granted permissions. `AppServiceProvider` registers Gates
(`canViewModule`, `can`, `canKey`), but a client has no way to discover what it is allowed to do.
The Blade layout recomputes this server-side on every page render.

Any API client will need an initial "session/me + capabilities" endpoint before it can build a
navigation model.

---

## 5. Client Architecture Status

### 5.1 Current state: no client project on disk

A drive-wide search was performed during this audit:

| Search | Result |
|---|---|
| `pubspec.yaml` outside the Flutter SDK | none |
| `main.dart` outside the Flutter SDK | none |
| `welcome_screen.dart` | none |
| `C:\Users\SASA\Desktop\folder\new-app` | **does not exist** |
| `C:\Users\SASA\Desktop\folder\app-2` | exists but is **empty** (0 files) |

An earlier inspection in this engagement had covered a minimal scaffold at
`C:\Users\SASA\Desktop\folder\new-app` containing only four files:

```
pubspec.yaml
lib/main.dart
lib/constants/colors.dart
lib/screens/welcome_screen.dart
```

That project is no longer present. **Those paths are unverified at report time and must not be
treated as authoritative.** No conclusion in this report depends on them.

### 5.2 The archived `eduspark-app.zip` is a different product

`C:\Users\SASA\Desktop\eduspark-app.zip` (18,455 entries) contains a complete, production-grade
Flutter application. It is **not** a School Finder client:

- `pubspec.yaml` → `name: eduspark`, description *"EduSpark - discover educational publishers,
  programs and webinars."*
- Domain is publisher/program/webinar discovery, not institution admissions.
- Architecture: Riverpod + Bloc, `go_router`, `dio` + `retrofit`, `freezed`,
  `flutter_secure_storage`, `easy_localization`.

It is architecturally instructive but **must not** be wired to this backend: its
`lib/core/constants/api_endpoints.dart` and `features/authentication/data/api/auth_api.dart`
target a different API surface.

### 5.3 Client-side requirements implied by this backend

Regardless of which client is used, the following are required before a Flutter app can talk to
this backend:

| Requirement | Reason |
|---|---|
| Token issuance + refresh | Backend has no token endpoints at all |
| CSRF handling | Current mutations require the `web` group CSRF token |
| JSON content negotiation | Backend never emits JSON |
| Machine-readable errors | Errors are HTML `403` or flashed session data |
| Capability discovery | No "who am I / what can I do" endpoint |
| Pagination contract | Only 3 endpoints paginate, hardcoded to 12 |
| RTL/Arabic | Backend lang files and views are Arabic-first |

---

## 6. Complete Route Inventory

111 routes registered. Grouped by the `EnsureModuleAccess` middleware parameter.

### 6.1 Counts

| Group | Count |
|---|---|
| Module-gated (`module:M02` … `module:M12`) | **79** |
| Authenticated, non-module (Breeze auth 15 + profile 3 + dashboard 1) | **19** |
| Public / framework (root, health, Livewire assets, local storage) | **13** |
| **Total** | **111** |
| Routes under `api` prefix | **0** |

### 6.2 Module breakdown

| Module | Key | Middleware | Routes | Screens declared in config | Coverage |
|---|---|---|---|---|---|
| M01 | dashboard | *(none)* | 1 | 1 | Closure → `view('dashboard')`; KPIs are hardcoded placeholders |
| M02 | leads | `module:M02` | 6 | 12 | Real service logic; list + detail |
| M03 | visits | `module:M03` | 4 | 4 | Real service logic |
| M04 | applications | `module:M04` | 8 | 9 | Real service logic; most complete module |
| M05 | seats | `module:M05` | 5 | 4 | Real service logic |
| M06 | organization | `module:M06` | 16 | 10 | Real service logic; most routes |
| M07 | campaigns | `module:M07` | 9 | 7 | Real service logic |
| M08 | reports | `module:M08` | 1 | 8 | **Single GET, no filters, no pagination** |
| M09 | team | `module:M09` | 12 | 4 | Real service logic |
| M10 | subscription | `module:M10` | 9 | 5 | Real service logic |
| M11 | settings | `module:M11` | 3 | 14 | **3 routes for 14 declared screens** |
| M12 | communications | `module:M12` | 6 | 3 | Real service logic |
| | | | **79 + 1** | **81** | |

M01 is gated by `auth` + `verified` only. It has no `module:M01` middleware, even though
`m01.screen` is a seeded permission key. The dashboard is therefore reachable by any verified user
regardless of role grants.

### 6.3 Module-gated routes (verbatim)

**M02 — Leads (6)**
```
GET    /leads                                          leads.index
POST   /leads                                          leads.store
GET    /leads/{opportunity}                            leads.show
PATCH  /leads/{opportunity}                            leads.update
PATCH  /leads/{opportunity}/status                     leads.status
POST   /leads/{opportunity}/inquiries                  leads.inquiries.store
```

**M03 — Visits (4)**
```
GET    /visits                                         visits.index
POST   /visits                                         visits.store
PATCH  /visits/{visit}/cancel                          visits.cancel
PATCH  /visits/{visit}/complete                        visits.complete
```

**M04 — Applications (8)**
```
GET    /applications                                   applications.index
POST   /applications                                   applications.store
GET    /applications/{application}                     applications.show
PATCH  /applications/{application}                     applications.update
PATCH  /applications/{application}/status              applications.status
POST   /applications/{application}/decision            applications.decision
POST   /applications/{application}/interviews          applications.interviews.store
PATCH  /applications/{application}/documents/{document} applications.documents.update
```

**M05 — Seats (5)**
```
GET    /seats                                          seats.index
POST   /seats/capacities                               seats.capacities.store
PATCH  /seats/capacities/{capacity}                    seats.capacities.update
POST   /seats/fees                                     seats.fees.store
POST   /seats/register/{application}                   seats.register
```

**M06 — Organization (16)**
```
GET    /organization                                   organization.index
POST   /organization/profile                           organization.profile.update
POST   /organization/branches                          organization.branches.store
POST   /organization/branches/{branch}/toggle          organization.branches.toggle
POST   /organization/programs                          organization.programs.store
POST   /organization/programs/{program}/toggle         organization.programs.toggle
POST   /organization/facilities                        organization.facilities.store
POST   /organization/facilities/{facility}/toggle      organization.facilities.toggle
POST   /organization/media                             organization.media.store
DELETE /organization/media/{media}                     organization.media.destroy
POST   /organization/reviews                           organization.reviews.store
PATCH  /organization/reviews/{review}                  organization.reviews.status
POST   /organization/followers                         organization.followers.store
DELETE /organization/followers/{follower}              organization.followers.destroy
POST   /organization/publish                           organization.publish
POST   /organization/unpublish                         organization.unpublish
```

**M07 — Campaigns (9)**
```
GET    /campaigns                                      campaigns.index
GET    /campaigns/new/{step}                           campaigns.create
POST   /campaigns/new/{step}                           campaigns.step.store
GET    /campaigns/{campaign}                           campaigns.show
PATCH  /campaigns/{campaign}/settings                  campaigns.settings.update
POST   /campaigns/{campaign}/status/{action}           campaigns.status
DELETE /campaigns/{campaign}                           campaigns.destroy
POST   /campaigns/{campaign}/attribute                 campaigns.attribute
POST   /campaigns/{campaign}/unattribute               campaigns.unattribute
```

**M08 — Reports (1)**
```
GET    /reports                                        reports.index
```

**M09 — Team (12)**
```
GET    /team                                           team.index
POST   /team/members                                   team.members.store
PATCH  /team/members/{member}                          team.members.update
POST   /team/members/{member}/toggle                   team.members.toggle
POST   /team/members/{member}/password                 team.members.password
POST   /team/roles                                     team.roles.store
PATCH  /team/roles/{role}                              team.roles.update
DELETE /team/roles/{role}                              team.roles.destroy
POST   /team/roles/{role}/permissions                  team.roles.permissions
POST   /team/scopes                                    team.scopes.store
PATCH  /team/scopes/{assignment}                       team.scopes.update
DELETE /team/scopes/{assignment}                       team.scopes.destroy
```

**M10 — Subscription (9)**
```
GET    /subscription                                   subscription.index
POST   /subscription/plans                             subscription.plans.store
PATCH  /subscription/plans/{plan}                      subscription.plans.update
DELETE /subscription/plans/{plan}                      subscription.plans.destroy
POST   /subscription/change                            subscription.change
POST   /subscription/invoices/{invoice}/pay            subscription.invoices.pay
POST   /subscription/methods                           subscription.methods.store
POST   /subscription/methods/{method}/default          subscription.methods.default
DELETE /subscription/methods/{method}                  subscription.methods.destroy
```

**M11 — Settings (3)**
```
GET    /settings                                       settings.index
PATCH  /settings/{group}                               settings.update
POST   /settings/readiness/{step}                      settings.readiness
```

**M12 — Communications (6)**
```
GET    /communications                                 communications.index
POST   /communications/channels/{channel}              communications.channels.toggle
POST   /communications/templates                       communications.templates.store
POST   /communications/templates/{template}/approve    communications.templates.approve
POST   /communications/send                            communications.send
PATCH  /communications/deliveries/{delivery}           communications.deliveries.status
```

### 6.4 Non-module routes

**Dashboard (1)**
```
GET    /dashboard                                      dashboard   (auth + verified)
```

**Profile (3, `auth` only — not `verified`)**
```
GET    /profile                                        profile.edit
PATCH  /profile                                        profile.update
DELETE /profile                                        profile.destroy
```

**Breeze authentication (15)**
```
GET    /login                                          login
POST   /login
POST   /logout                                         logout
GET    /register                                       register
POST   /register
GET    /forgot-password                                password.request
POST   /forgot-password                                password.email
GET    /reset-password/{token}                         password.reset
POST   /reset-password                                 password.store
GET    /confirm-password                               password.confirm
POST   /confirm-password
POST   /email/verification-notification                verification.send
GET    /verify-email                                   verification.notice
GET    /verify-email/{id}/{hash}                       verification.verify
```

**Public / framework (13)**
```
GET    /                                               → 302 redirect to /dashboard
GET    /up                                             health check
GET    /storage/{path}                                 storage.local
PUT    /storage/{path}                                 storage.local.upload  (auth)
GET    /livewire-*/livewire.js, livewire.min.js, livewire.min.js.map,
       livewire.csp.min.js.map, css/{component}.css,
       css/{component}.global.css, js/{component}.js
POST   /livewire-*/update                              default-livewire.update
POST   /livewire-*/upload-file                         livewire.upload-file
GET    /livewire-*/preview-file/{filename}             livewire.preview-file
```

### 6.5 What the inventory does not contain

There are **no** routes for any of the following. Each is a real gap, not an omission from this
report:

- Token issuance, refresh, revocation, logout-as-token
- `GET /me` / current user / capability discovery
- File upload, download, preview, or signed URLs
- Bulk / batch operations
- Search-as-a-service or global search
- Sorting or filtering on any endpoint other than the three list screens
- Reports with parameters, date ranges, or exports
- Webhooks, notifications feed, or activity feed as a first-class resource
- Public marketing pages (the organization profile is staff-only, behind M06)

---

## 7. API Surface Assessment

### 7.1 What exists

| Capability | Status |
|---|---|
| JSON response envelope | **Absent** |
| `routes/api.php` | **Absent** |
| `api` middleware group | **Never applied** (`bootstrap/app.php` passes no `api:` key) |
| API Resources / DTOs | **Absent** |
| Form Requests for module endpoints | **Absent** — validation is inline in controllers |
| Policies | **Absent** — no `app/Policies` directory |
| Versioning (`/api/v1`) | **Absent** |
| Rate limiting | **Absent** — no `throttle` middleware on any route |
| OpenAPI / contract file | **Absent** |
| API feature tests | **Absent** |

**The web test suite, by contrast, is substantial** — 23 feature tests and 4 unit tests, covering
every module: `ApplicationsTest`, `CampaignM07Test`, `CommsTest`, `LeadsTest`, `OrgM06Test`,
`PanelAccessTest`, `ReportM08Test`, `SeatsTest`, `SettingsM11Test`, `SubscriptionM10Test`,
`TeamM09Test`, `VisitsTest`, `AuditLogServiceTest`, plus the five Breeze auth tests, and
`ModuleCatalogTest` / `PermissionScopeServiceTest` in `Unit`. Any new API layer should be able to
reuse this fixture base rather than starting from nothing. (Not executed during this audit.)

Only two Form Request classes exist: `LoginRequest` and `ProfileUpdateRequest`. All 79 module
routes validate inline.

### 7.2 What is available to build on

The correct read of this codebase is: **the domain layer is API-ready, the delivery layer is not.**

Every business rule a client would need already lives in a service that takes a `User` plus plain
arrays and returns an Eloquent model or throws `ValidationException`:

| Domain | Service | Already implemented |
|---|---|---|
| Lead pipeline | `OpportunityService` | create, update, transition, inquiry logging |
| Visits | `VisitService` | schedule, complete (with result), cancel |
| Applications | `ApplicationService` | draft creation, update, transition, decision, documents, interviews |
| Seats & fees | `SeatService` | capacity equation, capacity change, fee creation, registration, hold expiry |
| Organization | `OrgService` | profile, branches, programs, facilities, media, reviews, followers, publish |
| Team & permissions | `TeamService` | members, roles, role-permission sync, branch scopes, last-admin guard |
| Communications | `CommsService` | channels, templates, send, delivery status |
| Campaigns | `CampaignService` | wizard steps, settings, status, attribution |
| Billing | `BillingService` | plans, subscription change, invoice payment, payment methods |
| Settings | `SettingService` | 11 setting groups, defaults, readiness steps |
| Reports | `ReportService` | 8 report tabs |
| Audit | `AuditLogService` | centralized change logging |
| Currency | `CurrencyService` | 8 supported currencies, symbol formatting |

A JSON API can therefore be introduced as a thin adapter over these services with minimal domain
rewriting. The work is transport, authentication, serialization, and error mapping.

### 7.3 Request parsing expectation

`OpportunityController`-style implicit binding is used throughout: route parameters
`{opportunity}`, `{application}`, `{visit}`, `{capacity}`, `{campaign}`, `{member}`, `{role}`,
`{assignment}`, `{document}`, `{channel}`, `{template}`, `{delivery}`, `{plan}`, `{method}`,
`{invoice}`, `{group}`, `{step}`, `{action}`, `{branch}`, `{program}`, `{facility}`,
`{media}`, `{review}`, `{follower}`.

For an API this matters: model binding resolves by primary key **without** tenant filtering.
Tenant and branch checks happen *after* binding, inside each controller. A 404/403 for another
tenant's record is therefore produced by a hand-written check, not by the framework. This pattern
must be preserved deliberately in any API layer — a naive port would leak existence of records.

---

## 8. Authentication

### 8.1 Current mechanism

| Aspect | Implementation |
|---|---|
| Guard | `web` (session), configured in `config/auth.php` |
| Provider | Eloquent, `users` table |
| Driver | `database` sessions |
| Lifetime | 120 minutes |
| Renewal | Laravel default |
| CSRF | Required on all `web` mutations |
| Verification | `verified` middleware on all module routes and the dashboard |
| Logout | `POST /logout`, session invalidation only |

### 8.2 What is missing for a mobile client

| Requirement | Status |
|---|---|
| Access token issuance | **Absent** |
| Refresh token + rotation | **Absent** |
| Token revocation / logout-all | **Absent** |
| Token scope narrowing | **Absent** |
| Rate-limited login attempts | **Absent** — no `throttle` on `POST /login` |
| Multi-device session listing/revocation | **Absent** |
| Social login (Google/Apple) | **Absent** |
| OTP / passwordless | **Absent** |
| Device registration | **Absent** |
| `users.is_active` enforcement at login | **Absent** (see 9.4) |

### 8.3 Self-registration creates an unusable account

`RegisteredUserController::store()` creates a user with only `name`, `email`, `password`, then
logs them in and redirects to the dashboard. It does **not**:

- assign `organization_id`
- attach any role
- verify the email before issuing the session

A self-registered user therefore has `organization_id = null` and no permissions. Every module
route returns `403` via `EnsureModuleAccess`, because `canViewModule` finds no role grants.
Only `/dashboard` is reachable, and it renders hardcoded `—` placeholders.

This is a design gap rather than a bug — the institution panel is intended to be staff-only — but
`/register` being publicly reachable means the app offers an onboarding path that cannot succeed.
An API must not replicate this route.

---

## 9. Authorization, Permissions & Scoping

### 9.1 The three enforcement layers that actually run

1. **Route middleware** — `auth`, `verified` on all module routes; `auth` only on profile.
2. **Module screen permission** — `EnsureModuleAccess` renders a `403` Blade view when
   `PermissionScopeService::canViewModule()` is false.
3. **Per-record branch scope** — each controller's private `canAccessRecord()` / `scopeBranches()`
   checks `organization_id` equality and branch membership, returning the same `403` view.

### 9.2 The permission catalogue

`RolesAndPermissionsSeeder` generates **65 permissions**:

- 12 modules × 5 levels (`screen`, `record`, `link`, `export`, `document`) = **60**
- 5 administrative keys: `m09.roles.manage`, `m09.members.manage`, `m09.scope.manage`,
  `m09.audit.view`, `m11.settings.manage`

Key format is `m{nn}.{level}` — e.g. `m04.screen`, `m05.record`.

Two system roles are seeded:

| Role key | Name | Grants |
|---|---|---|
| `super-admin` | مدير عام | All 65 permissions; `is_system = true` |
| `admissions-manager` | مدير القبول | `m01`–`m05` screen/record subset; `is_system = true` |

`config('schoolfinder.team.protected_role_keys')` prevents editing or deleting these two.

### 9.3 Only 1 of 3 permission levels is enforced

`AppServiceProvider` registers three Gates. A source-wide search for their use:

| Gate | Registered | Enforced |
|---|---|---|
| `canViewModule` (`m{nn}.screen`) | Yes | **Yes** — via `module:` middleware |
| `can` (`m{nn}.record` / `.link` / `.export` / `.document`) | Yes | **No** |
| `canKey` (e.g. `m11.settings.manage`) | Yes | **No** |

`PermissionScopeService::can()` and `::canKey()` are never called from any controller or view.
Consequences:

- `m11.settings.manage` is seeded and displayed in the roles screen, but **any user with
  `m11.screen` can PATCH any settings group**.
- The `.export` and `.document` levels are inert. There is no export feature and no document
  upload, so nothing is currently gated by them, but the UI implies they are enforced.
- `.link` level is unused.

The per-record `403` in `LeadController`/`ApplicationController`/`SeatController` mentions
`m02.record` / `m04.record` / `m05.record` in the `requiredPermission` view variable, but the
check itself is purely a **branch-scope** check, not a permission check. The message shown to the
user is therefore inaccurate: the real reason for denial is usually "branch outside your scope",
not "you lack `m0X.record`".

### 9.4 `users.is_active` is not enforced at authentication

`users.is_active` exists and is toggled by `TeamService` (`POST /team/members/{member}/toggle`).
Its only other uses are *selectors* — e.g. `TeamService` filters assignable/interviewer lists by
`is_active = true`, and `LeadController` filters the assignee dropdown.

Neither `AuthenticatedSessionController` nor `RegisteredUserController` checks `is_active`.
**A deactivated staff member can still log in with valid credentials and, if their role grants
persist, still pass `EnsureModuleAccess`.** Deactivation is a UI convenience, not a security
control.

### 9.5 Branch scoping: the escalation path

`PermissionScopeService::branchScope()` collects `branch_scope` from `role_users` rows. The
semantics are:

- `branch_scope = null` → **all branches in the organization**
- `branch_scope = [...]` → only those branch IDs

`TeamService::normalizeBranchScope()` produces that value:

```php
private function normalizeBranchScope(int $organizationId, array $branchInput): ?array
{
    if ((bool) Arr::pull($branchInput, '_all')) {
        return null;                       // explicit "all branches"
    }

    $branchIds = array_keys($branchInput);

    if (empty($branchIds)) {
        return null;                       // empty input → ALL BRANCHES
    }

    $valid = Branch::where('organization_id', $organizationId)
        ->whereIn('id', $branchIds)->pluck('id')->map(fn ($id) => (string) $id)->values()->all();

    return $valid ?: null;                 // no valid IDs → ALL BRANCHES
}
```

**Three separate inputs silently escalate to organization-wide access:** `_all`, an empty
selection, and a selection containing only invalid/cross-tenant branch IDs. The last is the most
serious — a user assigned a branch ID from another organization receives `null`, i.e. full
read/write on every branch of their own organization.

Any API must either preserve this behaviour knowingly or fix it. It should be fixed.

### 9.6 The M01 gap

`m01.screen` is a seeded permission, but `/dashboard` carries no `module:M01` middleware. Every
other module screen is gated; the dashboard is not. It is also the only screen whose data is
entirely hardcoded, so the practical exposure today is low, but the inconsistency will become
real once the dashboard is populated.

---

## 10. Response & Error Contract

### 10.1 What a client receives today

| Route class | Status | Body | Location |
|---|---|---|---|
| `GET` list | `200` | Rendered Blade HTML | — |
| `GET` detail | `200` | Rendered Blade HTML | — |
| Any mutation (success) | `302` | — | `Location` header, or previous page |
| Validation failure | `302` | — | Back, with errors in **session** |
| `EnsureModuleAccess` denial | `403` | `errors.permission` **HTML view** | — |
| Record outside tenant/scope | `403` | `errors.permission` **HTML view** | — |
| Missing / mismatched model | `404` | Laravel error page | — |
| Guest on a protected route | `302` | — | `login` |

Success messages are flashed as a session key, not returned in the response:

```php
->with('sf_toast', ['type' => 'success', 'message' => __('messages.leads.count') . ' «' . ... . '»'])
```

Several controllers also append a synthetic form-level error key, e.g. `capacity_form`,
`fee_form`, `decision_form`, `document_form`, `interview_form`, `inquiry_form`,
`registration_form`, joined with `' • '`.

### 10.2 The five specific incompatibilities

1. **`403` carries HTML.** A mobile client cannot distinguish "you lack permission" from "this
   branch is out of your scope" from "your record is in another organization", because all three
   return the same rendered page.
2. **Validation errors are in the session.** A client that does not follow the redirect and hold a
   cookie jar receives an empty body. There is no machine-readable error list.
3. **Guests are redirected, not `401`.** `302 → /login` is indistinguishable from a legitimate
   navigation redirect.
4. **No `409 Conflict` anywhere.** Business conflicts are all expressed as validation errors:
   capacity exhausted, no available seat, registration requires accept, invalid transition,
   one application per opportunity per year, invalid decision type, invalid document status.
5. **Success and failure are the same status code** (`302`) for most mutations. Only the session
   payload distinguishes them.

### 10.3 Mutation method conventions are inconsistent

The same logical operation uses different verbs and paths depending on module:

| Operation | Convention used | Example |
|---|---|---|
| Lead create | `POST /leads` | consistent REST |
| Application decision | `POST .../decision` | RPC-style |
| Document status | `PATCH .../documents/{document}` | REST-ish |
| Capacity create | `POST /seats/capacities` | noun collection |
| Capacity update | `PATCH /seats/capacities/{capacity}` | REST-ish |
| Fee create | `POST /seats/fees` | noun collection |
| Registration | `POST /seats/register/{application}` | **RPC, verb in path** |
| Campaign status | `POST /campaigns/{campaign}/status/{action}` | **verb in path** |
| Campaign wizard | `GET`/`POST /campaigns/new/{step}` | **step in path** |
| Publish / unpublish | `POST /organization/publish`, `POST /organization/unpublish` | **two ops, two endpoints** |
| Channel toggle | `POST /communications/channels/{channel}` | **toggle = state inversion** |
| Media delete | `DELETE /organization/media/{media}` | REST |
| Readiness step | `POST /settings/readiness/{step}` | RPC |
| Settings group update | `PATCH /settings/{group}` | REST-ish |

Toggle semantics (`channels/{channel}`) and RPC paths must be redesigned, not mirrored, in a
client-facing API.

---

## 11. Entities & Data Model

### 11.1 Tables

34 models; 28 migrations. The meaningful domain tables are:

**Tenancy & people** — `organizations`, `branches`, `users`, `roles`, `permissions`,
`role_users` (branch scope lives here), `audit_logs`

**Academic** — `academic_years`

**Admissions** — `opportunities`, `inquiries`, `applications`, `application_documents`,
`interviews`, `visits`, `capacities`, `fees`

**Organization profile** — `organization_programs`, `organization_facilities`,
`organization_media`, `organization_reviews`, `organization_followers`,
`organization_publish_logs`

**Growth** — `ads_campaigns` (+ `campaign_id` on `opportunities`)

**Communications** — `comms_channels`, `message_templates`, `delivery_logs`

**Billing** — `subscription_plans`, `subscriptions`, `subscription_limits`, `payment_methods`,
`invoices`

**Settings** — `organization_settings`, `readiness_steps`

Framework: `sessions`, `cache`, `jobs`.

### 11.2 Entities the domain needs but that do NOT exist

This is the most consequential finding for client modelling. The reference domain describes
Decision, Seat Reservation, and Enrollment as first-class concepts. The implementation represents
all three as **columns on `applications`**:

| Domain concept | Implemented as | Columns |
|---|---|---|
| Decision | `applications` columns | `decision_type` (`accept`/`waitlist`/`reject`), `decided_at`, `decided_by` |
| Seat hold | `applications` column | `seat_hold_until`, `hold_expired_at` |
| Enrollment | `applications` columns | `registration_number` (unique), `registered_at` |
| Conversation / Message | `inquiries` row | `direction`, `channel`, `content`, `status` |
| Task / follow-up | `opportunities` columns | `next_follow_up_at` (a timestamp, not a task) |
| Notification | **absent** — no table, no model, no route |
| Activity feed | derived from `audit_logs` at render time, per screen |

Practical impact for a client:

- A decision has **no identity, no history, and no notes**. Overwriting `decision_type` erases
  the previous value; the audit log is the only record.
- A hold cannot be listed, extended, or released individually. Holds are only queryable as
  `applications WHERE status='decision' AND decision_type='accept' AND seat_hold_until > now()`.
- Enrollment cannot be reversed. `ApplicationService::canTransition()` returns `false` from
  `enrolled` to anything else, and the schema has no unenrollment field.
- There is no tasks or notifications resource to sync. The "tasks" tab on the lead detail screen
  is not backed by a table.

### 11.3 Scoping model

Every admissions table carries `organization_id`; most also carry `branch_id`. Tenant isolation is
enforced by hand-written `organization_id` equality checks in controllers, not by global scopes or
policies. A client must therefore never assume that a `404` means "does not exist" — the current
code returns `403` for cross-tenant records in some paths and would return `404` from model binding
in others.

### 11.4 Data integrity highlights

- `applications`: `unique(opportunity_id, academic_year_id)` — one application per opportunity per
  year, enforced in the database *and* checked in `createDraft()`.
- `application_documents`: `unique` per application+key via `syncDocuments()` skip logic.
- `registration_number` is `unique` — but nullable-unique, so multiple unenrolled rows are fine.
- `role_users.branch_scope` is a JSON column; `null` means "all branches" (see 9.5).
- `capacities` uniqueness is enforced in code only, via `Capacity::firstOrCreate()` in
  `SeatController::storeCapacity()` — not by a database constraint.

---

## 12. Workflows & State Machines

### 12.1 Opportunity (lead) pipeline — M02

Source: `config('schoolfinder.opportunity.stages')`

| Stage | Order | Color | Terminal |
|---|---|---|---|
| `new` | 1 | gray | No |
| `contacted` | 2 | blue | No |
| `visit` | 3 | amber | No |
| `applied` | 4 | teal | No |
| `decision` | 5 | primary | No |
| `enrolled` | 6 | green | **Yes** |
| `rejected` | 99 | red | **Yes** |

Transition rules (`OpportunityService::canTransition()`):

- Target must be a known stage, else invalid.
- `enrolled` is terminal: from `enrolled`, only `enrolled` is allowed **except** `rejected`, which
  the code explicitly permits (`$from !== 'rejected' && $from !== $to`). This is deliberate —
  a withdrawal after enrollment is expressed as `rejected`.
- `rejected` → only `rejected`.
- `→ enrolled` requires `$from === 'decision'`.
- `→ decision` requires `$from ∈ {applied, visit, contacted, new}`.
- `→ rejected` from `enrolled` is blocked here (belt-and-braces with the rule above).
- Otherwise forward-only: `order($to) >= order($from)`. **Step-skipping is allowed** (e.g.
  `new → applied` is legal), and visits are optional by design.

`rejected` has order 99 while `enrolled` has order 6. The forward-only check is short-circuited by
the terminal check, so the 99 does not permit `enrolled → rejected` via ordering — it is permitted
only by the explicit terminal exception.

Sources: `whatsapp`, `sms`, `phone`, `chat`, `email`, `form`, `other`.
Inquiry delivery statuses: `submitted`, `delivered`, `read`, `failed`.

### 12.2 Application pipeline — M04

Source: `config('schoolfinder.application.statuses')`

| Status | Order | Terminal |
|---|---|---|
| `draft` | 0 | No |
| `submitted` | 1 | No |
| `docs_review` | 2 | No |
| `evaluation` | 3 | No |
| `interview` | 4 | No |
| `decision` | 5 | No |
| `enrolled` | 6 | **Yes** |
| `withdrawn` | 99 | **Yes** |

Transition rules (`ApplicationService::canTransition()`):

- Terminal states never change.
- `→ enrolled` requires `$from === 'decision'`.
- `withdrawn → enrolled` blocked.
- Otherwise forward-only with step-skipping allowed.

Decision types: `accept`, `waitlist`, `reject`.

**Documented invariants that are actually enforced in code:**

| Invariant | Enforced by |
|---|---|
| Academic year must be chosen before any save | `createDraft()` throws if `academic_year_id` is null |
| One application per opportunity per year | Unique index + explicit check in `createDraft()` |
| Decision is **not** derived from documents or evaluation | Decision requires an explicit `POST .../decision` with a `decision_type` |
| Decision ≠ hold ≠ enrollment | Three separate, independently-triggered operations |
| Terminal states are final | `canTransition()` |
| Enrollment happens only after `accept` | `SeatService::register()` checks `decision_type === 'accept'` |

A quirk worth noting: `ApplicationService::transition()` contains a no-op branch when moving to
`decision`:

```php
if ($to === 'decision' && $application->decision_type === null) {
    $application->update(['decision_type' => null]);
}
```

This writes `null` over `null`. It is a leftover from an earlier intent and has no effect, but it
generates an extra UPDATE and an extra `updated_at` bump on every move to `decision`.

### 12.3 Application → opportunity synchronization

`ApplicationService::syncOpportunityStage()` maps application status to lead stage:

| Application status | Lead stage |
|---|---|
| `submitted`, `docs_review`, `evaluation`, `interview` | `applied` |
| `decision` | `decision` |
| `enrolled` | `enrolled` |
| `withdrawn` *(only if lead is `applied` or `decision`)* | `rejected` |

The sync is forward-only: it applies only if
`OpportunityService::stageOrder($target) >= stageOrder($current)`. A lead is never dragged
backwards by an application change.

Note the asymmetry: `ApplicationService::transition()` triggers the sync, but
`SeatService::register()` calls `$this->applications->transition(...)` internally — so enrollment
does synchronize. But `recordDecision()` sets `status = 'decision'` **directly** on the model via
`$application->update([...])` rather than through `transition()`, and then calls
`syncOpportunityStage()` explicitly. That works, but the duplication is a maintenance hazard: any
new status rule must be added in two places.

### 12.4 Visit — M03

Statuses: `scheduled` (order 1), `completed` (order 2, terminal), `cancelled` (order 3, terminal).
Results on completion: `attended`, `no_show`.

Reference rules that exist in config: visit is **optional** in the lead journey, carries a time, a
place, and an optional responsible person, and must not be conflated with opportunity counters.
`visit_reminder_hours` (24), `visit_cancellation_hours` (24), and `visit_duration_minutes` (45)
are configurable. The duration default is stored in **two** places (see 17.4).

### 12.5 Campaign — M07

Status: `draft`, `active`, `paused`, `ended`, `archived`; terminals are `ended` and `archived`.
Objectives: `awareness`, `leads`, `enrollment`, `events`.
Channels: `google`, `meta`, `whatsapp`, `sms`, `radio`, `billboard`, `other`.
Wizard: 4 steps; launch requires `basics`, `audience`, `channels`.

Attribution invariant: unattributed leads stay "غير منسوب" and are **never** auto-distributed to
campaigns. `schoolfinder.attribution.model_codified` is `false` — the model is not yet codified.

---

## 13. The Capacity Equation (authoritative)

`SeatService` is the single source of truth. The equation, as stated in
`config('schoolfinder.admissions')` and implemented in `SeatService`:

```
available = approved − enrolled − active_holds
```

Implementation, per capacity row (organization + branch + academic year + grade):

| Term | Query |
|---|---|
| `approved` | `capacities.approved` column |
| `registered` | `applications` where `status = 'enrolled'` |
| `holds` | `applications` where `status = 'decision'` **and** `decision_type = 'accept'` **and** `seat_hold_until > now()` |
| `committed` | `registered + holds` |
| `available` | `approved − committed` |

The seat is consumed exactly once: an application cannot be both an enrolled and an active hold,
because `activeHoldsFor()` requires `status = 'decision'` and an enrolled application has
`status = 'enrolled'`. `SeatService::register()` nulls `seat_hold_until` on enrollment to make
this explicit.

Supporting behaviours:

- **Hold expiry** — `expireOverdueHolds()` stamps `hold_expired_at` on overdue accepted decisions
  and writes a `seat.hold_expired` audit row. The seat returns to availability **through the
  equation** (`seat_hold_until < now()` stops matching), not by mutating capacity. The decision is
  **not** cancelled.
- **Capacity reduction guard** — `updateCapacity()` refuses `approved < committed` unless a
  non-empty `exception_note` is supplied, in which case it allows the change and writes a
  `capacity.changed_exception` audit row. A negative `available` is possible and is documented as
  a conflict requiring resolution.
- **Registration guard** — `register()` blocks enrollment if a capacity row exists and
  `available <= 0`, unless the application is already `enrolled`.
- **Registration number** — generated as `SF-{year}-{application id padded to 4}`; a caller may
  supply their own (max 40 chars), and the column is `unique`.

`SeatService` is called from `SeatController` and from `ReportService::capacity()`. A third,
**divergent** implementation exists in `ReportService::capacity()`:

```php
$holds = Application::where('organization_id', $orgId)
    ->where('seat_hold_until', '>', now())   // ← no status filter, no decision_type filter
```

This counts *any* application with a future `seat_hold_until`, regardless of status or decision
type, and it also ignores `academic_year_id` (grouping only by branch + grade). The M08 capacity
report can therefore disagree with the M05 seat ledger. This is a real defect; see 17.3.

---

## 14. Validation Catalogue

Validation is inline in controllers and services. The rules a client must satisfy, verbatim.

### 14.1 Lead create/update — `LeadController`

| Field | Rules |
|---|---|
| `branch_id` | `required`, `integer`, must be in the caller's scoped branch list |
| `academic_year_id` | `required`, `integer`, must exist for the caller's organization |
| `grade` | `required`, `string`, `max:40` |
| `first_name` | `required`, `string`, `max:60` |
| `last_name` | `nullable`, `string`, `max:60` |
| `english_name` | `nullable`, `string`, `max:80` |
| `birth_date` | `nullable`, `date` |
| `phone` | `required`, `string`, `max:20` |
| `email` | `nullable`, `email`, `max:120` |
| `guardian_name` | `nullable`, `string`, `max:80` |
| `guardian_relation` | `nullable`, `string`, `max:40` |
| `source` | `required`, one of `whatsapp`, `sms`, `phone`, `chat`, `email`, `form`, `other` |
| `notes` | `nullable`, `string` |
| `assigned_to` (update only) | `nullable`, `integer`, must exist in `users` **within the same organization** |

### 14.2 Inquiry — `LeadController::storeInquiry`

| Field | Rules |
|---|---|
| `channel` | `required`, one of the 7 channels |
| `direction` | `required`, `in` or `out` |
| `content` | `required`, `string`, `min:1`, `max:2000` |
| `status` | `nullable`, one of `submitted`, `delivered`, `read`, `failed` |

### 14.3 Application — `ApplicationController`

| Operation | Rules |
|---|---|
| `store` | `opportunity_id` `required` `integer` (must exist in org **and** in scope); `academic_year_id` `required` `integer` (must exist in org) |
| `update` | `grade` `nullable max:40`; `first_name` `required max:60`; `phone` `required max:20`; `email` `nullable email max:120`; `notes` `nullable string`; `assigned_to` `nullable integer`, same-organization `users` |
| `status` | `required`, one of the 8 statuses; legality checked by `canTransition()` |
| `decision` | `decision_type` `required`, one of `accept`, `waitlist`, `reject` |
| `storeInterview` | `scheduled_at` `required date after:now`; `duration_minutes` `nullable integer 5..480`; `location` `nullable string max:120`; `interviewer_id` `nullable integer`, same-organization `users`; `notes` `nullable string` |
| `setDocument` | `status` `required`, one of `missing`, `submitted`, `approved`; document must belong to the application or `404` |

Note the interview default duration is **30 minutes** in
`ApplicationService::scheduleInterview()`, while the global `visit_duration_minutes` default is
**45**. Two different defaults for two different concepts (interview vs visit) — not a conflict,
but easy to confuse.

### 14.4 Seats — `SeatController`

| Operation | Rules |
|---|---|
| `storeCapacity` | `branch_id` `required integer` (scoped); `academic_year_id` `required integer` (org); `grade` `required string max:80`; `approved` `required integer min:0` |
| `updateCapacity` | `approved` `required integer min:0`; `exception_note` `nullable string max:500` |
| `storeFee` | `branch_id` `required integer` (scoped); `academic_year_id` `required integer` (org); `name` `required string max:120`; `kind` `required`, one of `admission`, `registration`, `installment`; `grade` `nullable string max:80`; `amount` `required numeric 0..999999`; `notes` `nullable string` |
| `register` | `registration_number` `nullable string max:40` |

Inconsistency worth flagging: capacity and fee use `grade` `max:80`, while lead and application use
`max:40` for the same logical field.

### 14.5 Business conflicts expressed as validation errors

These are the messages a client would need to map to `409` or a typed error code:

| Trigger | Message key |
|---|---|
| `approved < committed` with no note | `messages.seats.capacity_below_committed` |
| Registering without `accept` | `messages.seats.registration_requires_accept` |
| Registering with no available seat | `messages.seats.no_available_seat` |
| Illegal application transition | `messages.applications.invalid_transition` |
| Invalid decision type | `messages.applications.invalid_decision` |
| Duplicate application for opportunity+year | `messages.applications.one_per_opportunity_per_year` |
| No academic year selected | `messages.applications.choose_year_first` |
| Invalid document status | `messages.applications.invalid_document_status` |

Each is a `ValidationException` with a single message key on a field name. A client cannot
distinguish "capacity exhausted" from "typo in a number" without parsing Arabic message strings —
this is the strongest argument for a machine-readable error code layer.

---

## 15. Pagination, Filtering, Search & Sorting

### 15.1 Only 3 of 111 routes paginate

| Route | Page size | Query string | Sort |
|---|---|---|---|
| `GET /leads` | **12** (hardcoded) | `withQueryString()` | `last_activity_at DESC` (fixed) |
| `GET /visits` | 12 | `withQueryString()` | see `VisitController` |
| `GET /applications` | **12** (hardcoded) | `withQueryString()` | `last_activity_at DESC` (fixed) |

`->paginate(12)` is a literal in both `LeadController::index()` and `ApplicationController::index()`.
There is **no** `per_page`, `page_size`, or `limit` parameter anywhere, and no `Request::perPage()`
helper. Every other list endpoint returns an unpaginated collection:

| Endpoint | Bounding |
|---|---|
| `GET /seats` capacities | `.get()` — all capacity rows |
| `GET /seats` fees | `.get()` — all fee rows |
| `GET /seats` ledger | `.limit(50)` — hardcoded, no page control |
| `GET /reports` | `.get()` on every aggregate (see 15.4) |
| Lead `?tab=inquiries` | `.limit(25)` — hardcoded |
| Lead `?tab=stages` board | `.limit(6)` **per stage** — hardcoded |
| Activity timelines (lead, application) | `.limit(30)` on audit logs |
| Team members, roles, scopes | unpaginated |
| Comm channels, templates, deliveries | unpaginated |
| Subscription plans, methods, invoices | unpaginated |
| Organization programs, facilities, media, reviews, followers | unpaginated |

### 15.2 Supported filter parameters

| Route | Parameters |
|---|---|
| `GET /leads` | `tab` (`all`\|`active`\|`followups`\|`stages`\|`inquiries`), `search`, `branch`, `status`, `year` |
| `GET /applications` | `tab` (`all`\|`active`\|`documents`\|`interviews`\|`decisions`\|`enrolled`), `search`, `branch`, `status`, `year` |
| `GET /leads/{id}` | `tab` (`overview`\|`activity`\|`inquiries`\|`visits`\|`tasks`\|`application`) |
| `GET /applications/{id}` | `tab` (`overview`\|`documents`\|`evaluation`\|`interviews`\|`decision`) |
| `GET /seats` | `tab` (`capacity`\|`fees`\|`ledger`), `year`, `branch` |
| `GET /reports` | `tab` (8 values) — **no other parameters** |

Unknown `tab` values silently fall back to a default rather than erroring, e.g. in
`LeadController::index()`: `$activeTab = in_array($tab, ['all','followups','stages'], true) ? 'active' : $tab;`.
A client that mistypes a tab gets plausible-looking wrong data instead of a `400`.

### 15.3 Search behaviour

- `GET /leads` `search` → `LIKE %term%` against `first_name`, `last_name`, `phone`.
- `GET /leads?tab=inquiries` `search` → `LIKE` against `inquiries.content`.
- `GET /leads?tab=stages` `search` → `first_name`, `last_name`, `phone` per stage column.
- `GET /applications` `search` → `first_name`, `last_name`, `phone`, `guardian_name`.

Properties a client must know: the search is **unindexed substring matching** (`LIKE '%…%'` cannot
use a B-tree index), it is **not** case-normalised, it is **not** diacritic/Arabic-normalised
(so `أ` vs `إ` vs `ا` will not match), and the term is interpolated into the query builder via
parameter binding (safe from injection, but a wildcard-laden term like `%%%` is accepted).

Filters `branch` and `status` are **silently ignored** when the value is not valid — the query
uses `->when($status && in_array($status, validStages(), true), ...)` and
`->when($branchId && in_array($branchId, $branchIds, true), ...)`. There is no error, and the
`hasFilters` flag is computed from the raw presence of the parameter, not from whether it applied.
The UI will show "filter active" while showing unfiltered data.

### 15.4 Reporting: no parameters at all

`ReportController` exposes a single `GET /reports` route with a `tab` parameter selecting one of
eight aggregations: `overview`, `funnel`, `sources`, `opportunities`, `applications`, `visits`,
`capacity`, `campaigns`.

`ReportService` accepts only an `int $orgId` — there is **no** date range, no branch filter, no
year filter, no campaign filter, no group-by, and no comparison period. `overview()` counts
opportunities with `whereIn('status', array_slice(OpportunityService::validStages(), 3))` — an
offset-based slice of the stage array, which silently changes meaning if the stage list is
reordered.

Every report method loads full result sets into PHP and aggregates in memory
(`.get()` then `->groupBy()`), so report cost grows linearly with tenant data size.

Report methods also **do not apply branch scope**. `ReportService` filters by `organization_id`
only, so a user restricted to one branch sees organization-wide aggregates. The Blade view may
compensate, but the service does not.

---

## 16. File & Document Handling

### 16.1 Application documents carry no file

`application_documents` columns are exactly: `id`, `organization_id`, `application_id`, `key`,
`name`, `required`, `status`, `submitted_at`, `approved_at`, `timestamps`. Unique on
`(application_id, key)`.

There is **no** `path`, `disk`, `mime_type`, `size`, `checksum`, `original_name`, or
`uploaded_by` column. The only document operation is
`PATCH /applications/{application}/documents/{document}` with a `status` of `missing`,
`submitted`, or `approved`.

So an application document is a **checklist row**, not a file. `syncDocuments()` seeds the five
configured keys (`birth_certificate`, `guardian_id`, `medical_report`, `transcript`, `photos`) on
every application creation, and `setDocumentStatus()` flips the status. Nothing uploads anything.

The reference domain treats a document as "تابع" (a dependent of the application, not an
independent entity) — which the schema honours — but a mobile client still has nowhere to put a
scanned file.

### 16.2 The three file routes that do exist

| Route | Source | Middleware | Purpose |
|---|---|---|---|
| `POST /livewire-474328bc/upload-file` | Livewire `FileUploadController@handle` | `web` + `throttle:60,1` | Livewire temporary signed upload |
| `GET /livewire-474328bc/preview-file/{filename}` | Livewire `FilePreviewController@handle` | `web` | Livewire temporary preview |
| `GET /storage/{path}` → `storage.local` | `Illuminate\Filesystem\FilesystemServiceProvider:98` | **none** | Serve a file from the `local` disk |
| `PUT /storage/{path}` → `storage.local.upload` | `Illuminate\Filesystem\FilesystemServiceProvider:106` | **none** | Write a file to the `local` disk |

Observations:

1. The `livewire-474328bc` prefix is a **build hash**. It changes whenever Livewire's asset build
   changes. A client must not hardcode it — but equally, a client cannot discover it without
   scraping HTML. There is no JSON route that returns it.
2. `POST /livewire-*/upload-file` carries `ThrottleRequests:60,1`. It is the **only** throttled
   route in the entire application.
3. `GET`/`PUT /storage/{path}` are registered by Laravel itself for any disk where
   `driver === 'local' && serve === true`. The `local` disk here is
   `root => storage_path('app/private')` with `serve => true`. The routes have **no session
   middleware**, but they are not open: `ServeFile::hasValidSignature()` and
   `ReceiveFile::hasValidSignature()` both require
   `$request->hasValidRelativeSignature()` because the disk's visibility defaults to `private`.
   GET additionally rejects `?upload=1`; PUT requires it.
4. **The application never generates those signed URLs.** `Storage::temporaryUrl()` and
   `URL::temporarySignedRoute()` appear nowhere in `app/`. The mechanism is available and unused,
   so no file can currently be served or received through it.
5. `config('filesystems.default')` is `env('FILESYSTEM_DISK', 'local')`, i.e. the **private** disk
   is the application default. Any `Storage::put()` without an explicit disk therefore writes into
   `storage/app/private`.

### 16.3 Organization media

`organization_media` and the M06 media routes are the only other file-adjacent surface. Per the
route inventory, `POST /organization/media` stores a media row and `DELETE` removes it; `OrgService`
handles `logo`/`photo`/`video`/`brochure` types. These are database records for the organization
profile, not applicant documents, and they sit behind M06 (staff-only, no public profile page).

### 16.4 Net conclusion on files

There is **no document upload, download, preview, or signed-URL capability in the application
domain**, for applicant documents or otherwise. A Phase 1 that promises file handling must add:
storage columns or a media table, an upload endpoint, a signed-URL endpoint, MIME/size
validation, and a virus-scan or quarantine step. None of that exists.

---

## 17. Gaps, Defects & Risks

Consolidated, most severe first. Severity is the audit's judgement.

### Blocking for a mobile client

| # | Severity | Finding | Evidence |
|---|---|---|---|
| B1 | **Critical** | No API exists. Zero routes under any `api` prefix; `bootstrap/app.php` registers no `api:` routing key. | `bootstrap/app.php`; `route:list` → 0 `api*` routes |
| B2 | **Critical** | No token authentication. No access token, refresh token, revocation, or device model. Only database sessions with a 120-minute lifetime. | `config/auth.php`, `config/session.php` |
| B3 | **Critical** | No JSON serialization layer. No `app/Http/Resources`, no API Resources, no response envelope. | Directory listing of `app/Http` |
| B4 | **Critical** | No machine-readable error contract. Errors are HTML `403`, `302` + flashed session, or Laravel's HTML `422`. | Section 10 |
| B5 | **High** | No "current user" or capability-discovery endpoint. A client cannot learn its identity, tenant, branch scope, or permission grants. | Section 4.5 |
| B6 | **High** | No rate limiting on any application route. `POST /livewire-*/upload-file` (`throttle:60,1`) is the only throttled route; `POST /login` is not. | `route:list` middleware arrays |
| B7 | **High** | No file upload/download/preview capability. `application_documents` has no file columns at all. | Section 16 |

### Correctness defects

| # | Severity | Finding | Evidence |
|---|---|---|---|
| D1 | **High** | `ReportService::applications()` orders by a column that does not exist. `AcademicYear` has `starts_at`; the query uses `start_date`. Any request to `GET /reports?tab=applications` raises a SQL error. | `ReportService.php:171` vs `0003_01_00_000000_create_academic_years_table.php` (`$table->date('starts_at')`) |
| D2 | **High** | `TeamService::normalizeBranchScope()` returns `null` (= **all branches**) when the submitted branch selection is empty **or contains no valid IDs**. A cross-tenant or stale branch ID grants organization-wide read/write. | `TeamService::normalizeBranchScope()`; see 9.5 |
| D3 | **High** | `users.is_active` is not checked at login. A deactivated member can still authenticate. `TeamService` toggles the flag; `AuthenticatedSessionController` ignores it. | `is_active` appears only in `TeamService`, `BillingService`, `CommsService`, `OrgService`, and `User` fillable/casts |
| D4 | **High** | `ReportService::capacity()` computes holds as *any* application with `seat_hold_until > now()` — no `status` filter, no `decision_type` filter, no `academic_year_id` grouping. It disagrees with `SeatService::availableFor()`, so the M08 report and the M05 ledger can report different availability. | `ReportService.php:250-254` vs `SeatService::activeHoldsFor()` |
| D5 | **Medium** | `ReportService` ignores branch scope. All 8 report tabs filter by `organization_id` only, so a branch-restricted user sees organization-wide aggregates. | `ReportService.php` — every method takes only `int $orgId` |
| D6 | **Medium** | Only the `screen` permission level is enforced. `record`, `link`, `export`, and `document` Gates are registered in `AppServiceProvider` and never checked, so `m11.settings.manage` is inert. | `AppServiceProvider::registerModuleGates()`; no caller of `PermissionScopeService::can()` / `::canKey()` |
| D7 | **Medium** | `403` responses carry a `requiredPermission` such as `m02.record`, but the check that produced them is a **branch-scope** check, not a permission check. The error message misdescribes the cause. | `LeadController::denyRecord()`, `ApplicationController::denyRecord()`, `SeatController::denyRecord()` |
| D8 | **Medium** | Seat-hold duration has two sources of truth. `ApplicationService::recordDecision()` uses `config('schoolfinder.admissions.reservation_duration')` (default **30** days); `SettingService` defines an `organization_settings` key `seat_hold_days` (default **3**) that is never read. An administrator editing M11 S06 would have no effect. | `ApplicationService.php:280`, `config/schoolfinder.php:145`, `SettingService.php:68` |
| D9 | **Medium** | `/dashboard` has no `module:M01` middleware even though `m01.screen` is a seeded permission. Every other module screen is gated. | `routes/web.php:15` |
| D10 | **Medium** | Invalid `branch` and `status` filter values are silently ignored, while the `hasFilters` flag is still reported as true — the UI shows a filter as active over unfiltered data. | `LeadController.php:106-108`, `ApplicationController.php:109-111` |
| D11 | **Medium** | Invalid `tab` values silently fall back to a default instead of erroring. | `LeadController.php:96`, `ApplicationController.php:98`, `ReportController::index()` |
| D12 | **Low** | `capacities` uniqueness is enforced only in application code via `Capacity::firstOrCreate()`; there is no database unique index, so concurrent inserts can duplicate a capacity row. | `SeatController.php:161` |
| D13 | **Low** | `ApplicationService::transition()` has a dead branch that writes `decision_type => null` over `null` on every move to `decision`, causing an extra UPDATE and an `updated_at` bump. | `ApplicationService.php:232-234` |
| D14 | **Low** | `ReportService::overview()` derives the "applied" count via `array_slice(validStages(), 3)` — a positional slice of the stage array. Reordering or inserting a stage silently changes the metric. | `ReportService.php:40-42` |
| D15 | **Low** | `seats:expire` is a manual Artisan command. `bootstrap/app.php` registers no schedule, so overdue holds are only released if an operator or cron runs it. Availability is still computed correctly by the equation, so impact is limited to `hold_expired_at` audit bookkeeping. | `routes/console.php:11`; no `withSchedule()` |
| D16 | **Low** | `grade` length is inconsistent for the same logical field: `max:40` on leads and applications, `max:80` on capacities and fees. | `LeadController.php:182`, `ApplicationController.php:280`, `SeatController.php:151,208` |

### Design and maintainability

| # | Severity | Finding |
|---|---|---|
| M1 | Medium | Decision, SeatReservation, Enrollment, and Conversation have **no identity**. They are columns on `applications` and rows in `inquiries`. A client cannot list, page, filter, or audit them as resources. |
| M2 | Medium | No `Task` or `Notification` entity, yet the lead detail screen offers a `tasks` tab and M12 is titled "communications and notifications". |
| M3 | Medium | 108 of 111 routes are unpaginated or use hardcoded limits (12/25/30/50/60/80/100/200). No `per_page` parameter exists. |
| M4 | Medium | Search is `LIKE '%term%'` on unindexed columns, with no Arabic text normalization — `أ`/`إ`/`ا` and diacritics will not match. |
| M5 | Medium | Mutations mix REST, RPC-in-path, and toggle semantics inconsistently (14 distinct patterns). Mirroring them into an API would propagate the inconsistency. |
| M6 | Low | Validation is inline in controllers; only 2 Form Request classes exist. 79 module routes have no dedicated request objects, so rules cannot be introspected or reused. |
| M7 | Low | Tenant isolation is hand-written per controller instead of enforced by policies or global scopes. Model binding resolves by primary key with no tenant filter, so a missed check becomes a cross-tenant read. |
| M8 | Low | `laravel/breeze` and `livewire/livewire` are in `require-dev`, not `require`. `composer install --no-dev` yields an app missing its auth scaffolding and its interactive components. |
| M9 | Low | `Schema::defaultStringLength(191)` in `AppServiceProvider::boot()` is a legacy MySQL utf8mb4 index-width workaround. It is inert on MySQL 5.7+/8, MariaDB 10.2+, PostgreSQL, and SQLite — the actual DB target is therefore unconfirmed. |
| M10 | Low | `public /register` creates a user with `organization_id = null` and no role. The account can log in but every module returns `403`, and the dashboard shows hardcoded `—`. The onboarding path cannot succeed. |
| M11 | Low | The dashboard is a hardcoded shell: all four KPI values are literal `—`, and both cards are static empty states. `GET /dashboard` computes no data. |
| M12 | Low | M08 has 1 route for 8 declared screens; M11 has 3 routes for 14 declared screens. Those two modules are not delivered. |

### Explicitly not defects

- `rejected` having order 99 while `enrolled` has order 6 — intentional, and the terminal check
  short-circuits the ordering rule.
- Step-skipping in both pipelines — intentional; visits and evaluation are documented as optional.
- The no-op in `D13` is harmless in effect, only wasteful.
- `GET`/`PUT /storage/{path}` having no session middleware is **Laravel 12 framework default**
  behaviour for disks with `serve => true`, and both handlers require a valid *relative signed
  URL*, so they are not unauthenticated file access. The real issue is that the application never
  generates those URLs, so the mechanism is unused.

---

## 18. Documentation State & Phase 1 Requirements

### 18.1 The in-repo documentation is stale and must not be trusted

`docs/ARCHITECTURE.md` (dated 2026-09-24) describes a codebase that does not exist:

| Documented | Reality |
|---|---|
| `app/Actions` | Does not exist |
| `app/Enums` | Does not exist |
| `app/Http/Livewire` | Does not exist (`app/Http` holds only `Controllers`, `Middleware`, `Requests`) |
| `app/Policies` — *"authorization via `PermissionScopeService`"* | Does not exist |
| `app/Repositories` | Does not exist |
| Domain entities `Decision`, `SeatReservation`, `Enrollment`, `Conversation` | Not models, not tables — columns on `applications` |
| *"Phase 1 (Foundation)"* | The application is well past foundation |

`docs/ROUTES.md` (dated 2026-09-24) is worse for integration purposes: it lists **only the 13
module index GET routes** plus profile and Breeze, describes every module as a *"placeholder"*,
and omits **all 79 registered module routes**, including every mutation. Anyone using it to
generate a client would build against 13 non-existent-and-wrong endpoints.

`docs/DATABASE.md`, `docs/PERMISSIONS.md`, `docs/DESIGN_SYSTEM.md` and `docs/REPORT.md` also
exist. **This report supersedes `ROUTES.md` and `ARCHITECTURE.md` for API purposes.** The
route inventory in Section 6 is generated from `route:list` and is authoritative as of
2026-09-27.

### 18.2 What Phase 1 must add, in dependency order

This is a requirements list derived from the gaps. It is **not** a plan of record and no
implementation has been started.

**P1.1 — Transport foundation**
Add `api:` routing to `bootstrap/app.php`; create `routes/api.php`; register a version prefix
(`/api/v1`); enable the `api` middleware group; add `throttle` to all API groups.

**P1.2 — Authentication**
Introduce token auth (Sanctum personal access tokens, or first-party access+refresh tokens) for
staff. Endpoints needed: login, refresh, logout, revoke-all, and `GET /api/v1/me` returning id,
name, `organization_id`, branch scope, role keys, and the full granted permission key list.
Enforce `is_active` at login. Rate-limit authentication endpoints. Do **not** expose `/register`
on the API.

**P1.3 — Error contract**
Map `ValidationException` → `422` with a machine-readable `code` per business conflict
(`capacity_below_committed`, `no_available_seat`, `registration_requires_accept`,
`invalid_transition`, `one_per_opportunity_per_year`, …) rather than Arabic message strings.
Map `ModelNotFound`/cross-tenant → `404`; permission → `403` with a `reason` discriminator
(`no_screen_permission` vs `branch_out_of_scope`); unauthenticated → `401`; business conflict →
`409`. Return a consistent envelope, e.g.
`{ "data": …, "meta": …, "errors": [ { "code", "field", "message" } ] }`.

**P1.4 — Authorization**
Enforce all five permission levels, or delete the unenforced ones from the UI. Add policies or a
scoping trait so tenant + branch filtering is applied in one place. Fix
`normalizeBranchScope()` so that an empty or all-invalid selection is a validation error rather
than a silent grant of all branches. Gate `/dashboard` with `module:M01`.

**P1.5 — Pagination, filtering, sorting**
Introduce a single `per_page` (default 25, max 100) applied to every collection endpoint; return
Laravel's standard `meta`/`links`; add validated `sort` and `sort_dir`; make invalid `branch`,
`status`, and `year` values a `422` rather than a silent no-op; add Arabic-aware search
normalization.

**P1.6 — First-class resources**
Decide explicitly whether Decision, SeatReservation, and Enrollment become real entities. If they
stay columns, the API must expose them as **sub-resources of an application**
(`/applications/{id}/decision`, `/applications/{id}/hold`, `/applications/{id}/enrollment`) with
the audit log as their history. Add Tasks and Notifications, or remove those screens.

**P1.7 — Files**
Add file storage to `application_documents` (or a media table), an upload endpoint, a signed-URL
endpoint, MIME/size validation, and a quarantine step. Decide whether the application default
disk should remain the private `local` disk.

**P1.8 — Reports**
Add parameters (date range, branch, academic year, campaign) to `ReportService`; fix `D1` and
`D4`; apply branch scope; move aggregation from PHP `->get()->groupBy()` into SQL; replace the
positional `array_slice()` with an explicit status list.

**P1.9 — Contract & tests**
Publish an OpenAPI document generated from the implementation. Add API feature tests mirroring
the existing 27 web tests, including negative tests for every `403`/`401`/`409` path.

### 18.3 What Phase 1 should not do

- Do not rewrite the services. They are correct, audited, and the best asset in the codebase.
- Do not mirror the Blade route shapes, the RPC-in-path verbs, or the toggle endpoints.
- Do not port `docs/ROUTES.md` into a client.
- Do not expose `/register`, `/storage/{path}`, or the Livewire upload protocol.

---

## Final Summary

1. **Architecture.** Laravel 12.69.2 monolith, PHP `^8.2`, Blade + Tailwind components, Breeze
   session auth, Livewire 4. Layering is `Controller → Service → Model` with a centralized
   `AuditLogService`. The domain layer is API-ready; the delivery layer does not exist.

2. **Authentication.** Database-backed sessions on the `web` guard, 120-minute lifetime,
   `verified` middleware on module routes. **No access tokens, no refresh, no revocation, no
   device model, no rate limiting on login, and no `is_active` check at login.** Sanctum, Passport
   and JWT are absent from `composer.json` and `composer.lock`.

3. **Base path.** There is no API base path. The application serves HTML at the web root, with
   module screens at `/leads`, `/visits`, `/applications`, `/seats`, `/organization`, `/campaigns`,
   `/reports`, `/team`, `/subscription`, `/settings`, `/communications`. A new API would
   conventionally be introduced at `/api/v1`. **Recommended, not existing.**

4. **Endpoint count.** **111 routes total, 0 under an `api` prefix.** 79 module-gated
   (M02–M12), 19 authenticated non-module (Breeze 15 + profile 3 + dashboard 1), 13 public or
   framework. Per module: M01 1, M02 6, M03 4, M04 8, M05 5, M06 16, M07 9, M08 1, M09 12,
   M10 9, M11 3, M12 6. Full inventory in Section 6.3.

5. **Existing capabilities a client cannot reach.** All 79 mutations are real, audited, and
   service-backed: lead pipeline (7 stages), visits, applications (8 statuses), decisions,
   seat registration, capacity, fees, organization profile, campaigns, attribution, team and
   roles, subscriptions, settings, communications, and 8 report tabs. None is exposed as JSON.

6. **Missing capabilities.** Token auth; current-user/capability discovery; JSON envelope and
   error contract; file upload/download/preview; first-class Decision, SeatReservation,
   Enrollment, Task and Notification entities; configurable pagination (3 of 111 routes paginate,
   all hardcoded to 12); sorting; validated filters; global search; report parameters; exports;
   rate limiting; OpenAPI contract; API tests.

7. **Errors and conflicts today.** Success and failure are both `302`. Validation failures live in
   the session. Permission and scope denials return an HTML `403` that cannot distinguish "no
   screen permission" from "branch out of scope" from "another tenant". Guests get `302 → /login`,
   not `401`. There is **no `409` anywhere** — eight distinct business conflicts (capacity below
   committed, no available seat, registration requires accept, invalid transition, duplicate
   application per year, invalid decision, invalid document status, year not chosen) all surface as
   Arabic `ValidationException` messages that a client would have to string-match.

8. **Critical defects to fix before exposing an API.**
   (a) `ReportService::applications()` queries a nonexistent `academic_years.start_date` column
   (the column is `starts_at`) — `GET /reports?tab=applications` throws. (b)
   `TeamService::normalizeBranchScope()` converts an empty or entirely invalid branch selection
   into `null`, i.e. **organization-wide access**. (c) `users.is_active` is not enforced at login.
   (d) `ReportService::capacity()` uses a different hold calculation than `SeatService` and
   ignores `academic_year_id`. (e) 4 of 5 permission levels are registered but never enforced.
   (f) `/dashboard` is not module-gated. (g) Reports ignore branch scope.

9. **Documentation state.** `docs/ROUTES.md` and `docs/ARCHITECTURE.md` are stale and actively
   misleading: ROUTES.md omits all 79 real module routes and calls the modules "placeholders";
   ARCHITECTURE.md documents five directories that do not exist and four entities that are not
   real. **Do not generate a client from them.** Section 6 of this report is the authoritative
   route inventory.

10. **Client status and recommendation.** **No School Finder Flutter client currently exists on
    disk.** The previously inspected 4-file scaffold at `C:\Users\SASA\Desktop\folder\new-app` is
    absent; `C:\Users\SASA\Desktop\folder\app-2` is empty. `C:\Users\SASA\Desktop\eduspark-app.zip`
    is a complete but unrelated EduSpark publisher/webinar app. **The target client location must
    be confirmed before Phase 1 begins.** Recommendation: build a thin `/api/v1` adapter over the
    existing services — add transport, tokens, serialization, a machine-readable error contract,
    and uniform pagination; do not rewrite the domain layer. Awaiting approval before starting.

---

*Audit performed read-only on 2026-09-27. No application source, route, migration, view, or
database row was modified. The only file written by this audit is this report.*

> **This report is a frozen snapshot.** Work done against the findings above is tracked in
> `docs/AUDIT_FOLLOWUPS.md`, which records what is still outstanding and why.






