# Subscription Limits & M11 Settings — Baseline Audit

**Phase 0 only. No application code was modified while producing this document.**

Date: 2026-09-30 · Project: `C:\wamp64\www\School Finder` (Laravel 12)

---

## 0. Baseline integrity — READ THIS FIRST

### 0.1 There is no version control in this environment

Preservation rules 1–3 (inspect `git status`, inspect `git diff`, identify uncommitted changes)
and the Phase 4 instruction to "inspect the final Git diff for unrelated changes and accidental
reversions" **cannot be executed as written.** Verified:

- No `.git` directory in the project, nor in `C:\wamp64\www`, `C:\wamp64`, or `C:\`.
- No `.hg` / `.svn` metadata.
- No `git` executable at `C:\Program Files\Git`, `C:\Program Files (x86)\Git`,
  `C:\ProgramData\chocolatey\bin`, or `%LOCALAPPDATA%\Programs\Git`.
- No VCS config directories (`.idea`, etc.) in the project root.

**Consequence:** there is no diff to review, and no safety net against an accidental overwrite.
Nothing in this audit can prove that a pre-existing edit was preserved, because there is no record
of what any earlier edit was.

### 0.2 Substitute baseline adopted

To make "preserve existing changes" verifiable rather than merely asserted, a SHA-256 manifest of
**363 source files** (`*.php`, `*.blade.php`, `*.js`, `*.json`, `*.md`, `*.yml`; excluding
`vendor/`, `node_modules/`, `storage/framework`, `storage/logs`, `public/build`) was captured
**before any work**:

```
C:\Users\SASA\AppData\Local\Temp\opencode\baseline_manifest.csv
```

It is deliberately kept **outside** the repository so it does not become an unrelated committed
artifact. It records `path, sha256, bytes, modified`. Diffing this manifest at Phase 4 gives an
exact changed-file list — a strict substitute for `git status`, though not for `git diff` (no
per-line review is possible).

**Recommendation (needs a decision, not action by me):** initialise a repository and commit the
current state before Phase 1 writes anything. Every subsequent instruction in this brief assumes a
diff is available.

### 0.3 Pre-existing uncommitted work (unverifiable, therefore assumed intact)

The most recently modified files at baseline are, newest first:

| Modified | File |
|---|---|
| 2026-10-01T14:01:04 | `tests/Feature/Api/VisitApiTest.php` |
| 2026-10-01T14:00:52 | `tests/Feature/Api/TenantIsolationTest.php` |
| 2026-10-01T14:00:42 | `tests/Feature/Api/SubscriptionApiTest.php` |
| 2026-10-01T14:00:21 | `tests/Feature/Api/ApiAuthTest.php` |
| 2026-10-01T14:00:09 | `app/Http/Controllers/Api/V1/OrganizationController.php` |
| 2026-10-01T13:59:04 | `app/Http/Controllers/Api/V1/CommsController.php` |
| 2026-10-01T13:58:36 | `app/Services/SettingService.php` |
| 2026-10-01T13:52:27 | `docs/AUDIT_FOLLOWUPS.md` |
| 2026-10-01T13:44:39 | `app/Http/Resources/OrganizationResource.php` |
| 2026-10-01T13:42:27 | `tests/Feature/Api/OrganizationApiTest.php` |
| 2026-10-01T00:42:29 | `public/openapi.json` |
| 2026-10-01T00:41:21 | `app/OpenApi/RulesExtractor.php` |

These include work that **touches this audit's subject matter** and must not be reverted:
`SettingService::adoptedValue()`, `OrganizationResource` reading `org_locale`/`org_timezone`/
`admin_contact_phone` from settings, and `SubscriptionApiTest`.

**Baseline test state (executed, not assumed):** `php artisan test` → **677 passed
(4843 assertions), 0 failed.** `php artisan api:openapi --check` → contract matches application
(94 paths, 117 operations). `composer validate --no-check-publish` → valid.

---

## 1. Subscription limits — verified baseline

### 1.1 Headline finding: there is no subscription-limit enforcement to remove

Decision A requires that no operation be rejected solely because a limit was exceeded, and that no
`409` be returned for that reason alone. **Verified: that is already the case, because nothing
enforces limits anywhere in the codebase.**

Evidence — every reader of the plan `max_*` columns in the whole of `app/`:

| Location | What it does |
|---|---|
| `app/Models/SubscriptionPlan.php:19-26` | `$fillable` only — declares the columns |
| `app/Services/BillingService.php:88-95` | `storePlan()` writes them |
| `app/Services/BillingService.php:227-233` | `usage()` **reads** them, for reporting only |

There is no `assertWithinLimit`, `ensureQuota`, `checkLimit`, or equivalent. Searching for
`exceed`, `over_limit`, `quota`, and `LIMIT|QUOTA` across `app/` returns exactly one non-relevant
hit: `ClamAvClient.php:97` matching the literal string `INSTREAM size limit exceeded`.

**Therefore Phase 1 is not "remove the block". It is "add the warning to the write paths that
currently enforce nothing."** The `over_limit` / `over` computation is already correct and must be
preserved as the source of the warning's numbers.

### 1.2 No `409` in the application is subscription-related

Per the brief's warning not to assume this. `ErrorCode::CONFLICT_CODES` (`app/Exceptions/ErrorCode.php:250`)
lists the complete set of 409-producing codes. All are legitimate domain conflicts:

`CAPACITY_BELOW_COMMITTED`, `NO_AVAILABLE_SEAT`, `REGISTRATION_REQUIRES_ACCEPT`,
`INVALID_TRANSISION`, `ONE_APPLICATION_PER_YEAR`, `CHOOSE_YEAR_FIRST`, `INVALID_DECISION`,
`INTERVIEW_REQUIRED`, `INVALID_DOCUMENT_STATUS`, `INVALID_CAMPAIGN_TRANSITION`,
`CAMPAIGN_LAUNCH_INCOMPLETE`, `ORG_NOT_READY_TO_PUBLISH`, `TEMPLATE_NOT_APPROVED`,
`CHANNEL_DISABLED`, `LAST_ADMIN`, `PLAN_IN_USE`, `ALREADY_SUBSCRIBED`, `PLAN_PROTECTED`,
`PLAN_INACTIVE`, `PLAN_KEY_EXISTS`.

Two are subscription-*domain* but not subscription-*limit*: `PLAN_IN_USE` (a plan still referenced
by a subscription cannot be deleted) and `ALREADY_SUBSCRIBED` (resubscribing reuses the row
instead). Both must keep returning 409. `PLAN_KEY_EXISTS` is a field-validation conflict surfaced
through `CONFLICT_CODES`.

There is **no** `LIMIT_REACHED`, `QUOTA_EXCEEDED`, or equivalent `ErrorCode` in the project.

### 1.3 Where a warning would attach — the resource-creating operations

`BillingService::usage()` counts seven metered resources: `branches`, `leads`, `visits`,
`applications`, `seats`, `campaigns`, `users`. The operations that create them are the candidate
attachment points (all currently limit-blind):

| Metered resource | Plan column | Creating operations |
|---|---|---|
| `branches` | `max_branches` | `OrganizationController::storeBranch`, web `OrgController::storeBranch` |
| `leads` | `max_leads` | `LeadController::store` / `OpportunityService` |
| `visits` | `max_visits` | `VisitController::store` / `VisitService` |
| `applications` | `max_applications` | `ApplicationController::store` / `ApplicationService` |
| `seats` | `max_seats` | seat registration in `SeatService` |
| `campaigns` | `max_campaigns` | `CampaignController::store` / `CampaignService` |
| `users` | `max_users` | `TeamController::storeMember` / `TeamService::createMember` |

`storage_mb` (a plan column) is metered by **nothing** — no file-size or storage accounting exists
anywhere. It is not part of the seven reported limits and is not counted in `usage()`.

### 1.4 Response contract — where a warning can go without breaking the envelope

`app/Http/Api/ApiEnvelope.php` produces exactly `{ data, meta, errors }`. Success helpers are
`item($data, $meta = [])`, `created($data, $location, $meta)`, `ok($meta)`, `collection(...)`,
`paginated(...)`. `meta` is a **free-form array**; `item()` already passes it through untouched.

**There is no existing `warnings` field anywhere in `app/` or `resources/`.** Verified by search
for `warnings`, `notices`, `warning`, `limit_warning`, `degraded` — zero hits.

So a warning has no established field to reuse. The backward-compatible option consistent with
Decision A is a **new key inside the existing free-form `meta`** (e.g. `meta.warnings[]`), which
adds no new envelope level and no new top-level key. This is still a new field, so it is listed
below as a decision to confirm rather than a settled choice.

### 1.5 Upgrade destination — none exists

Searching `app/` and `resources/views/` for `upgrade` returns **zero hits**. There is no upgrade
route, no upgrade URL, and no upgrade view.

The nearest existing, valid destinations are:

| Candidate | Exists | Note |
|---|---|---|
| `GET /api/v1/subscription?tab=plans` | yes | `SubscriptionController::index`, `routes/api.php:210` |
| `POST /api/v1/subscription/subscribe` | yes | `routes/api.php:217` |
| `GET /subscription?tab=plans` (web) | yes | `routes/web.php:225` |
| `POST /subscription/change` (web) | yes | `routes/web.php:237` |

Per Decision A ("include a destination only if an existing, valid route exists; if none exists,
show a warning without inventing a route"), the plans tab is a **real** route and is not a
fabrication — but whether it counts as "the approved upgrade destination" is a product call, and it
is listed as such in §4.

### 1.6 Existing subscription tests (must keep passing)

`tests/Feature/Api/SubscriptionApiTest.php`, `tests/Feature/SubscriptionM10Test.php`. The two that
constrain any Phase 1 change:

- **`test_limits_report_usage_against_the_current_plan`** (`SubscriptionApiTest.php:118`) — for
  every row asserts `used > limit` ⟺ `over`. This is the invariant that must survive; it is the
  test that would catch a warning wired to the wrong numbers.
- **`test_reading_the_limits_tab_writes_nothing`** (`:106`) — reading limits must stay a pure read.
  Directly relevant: Decision A must not tempt an implementation into persisting `SubscriptionLimit`
  counters during a warn path.

Other subscription conflicts already covered and must stay 409: `test_a_duplicate_plan_key_is_a_conflict`,
`test_a_global_plan_cannot_be_edited_or_deleted`, `test_a_plan_in_use_by_a_subscription_cannot_be_deleted`,
`test_subscribing_to_an_inactive_plan_is_a_conflict`.

### 1.7 Seeder plan fixtures

`database/seeders/DemoDataSeeder.php:890-915` seeds three global plans:

| key | max_users | max_branches | max_leads | max_visits | max_applications | max_seats | max_campaigns |
|---|---|---|---|---|---|---|---|
| `starter` | 3 | 1 | 500 | 300 | 200 | 100 | 3 |
| `professional` | 10 | 5 | 5000 | 3000 | 2000 | 1000 | 20 |
| `enterprise` | null | null | null | null | null | null | null |

`null` = unlimited, handled by `limit === null → 'unlimited' => true` in
`SubscriptionController::limitsTab`. The demo org subscribes to `professional`
(`DemoDataSeeder.php:942`).

**Decision A item 9 ("do not change subscription plan limits, prices, billing rules, or plan
entitlements") means these fixtures are read-only for this work.** Note that `starter.max_users = 3`
is low enough that test orgs may already exceed it, which Phase 1 tests must handle deliberately
rather than by loosening the fixture.

---

## 2. M11 settings — verified baseline

### 2.1 Shape

`app/Services/SettingService::schema()` declares **57 fields across 11 groups** (s01–s11), each
`{key, type, default, options?}`. Persistence is one table, `organization_settings`
(`key`, `group`, `value` json, unique on `organization_id, key`). Write path:
`SettingService::updateGroup()` via `PUT /api/v1/settings/{group}`. Read path: `get($org, $key)`
(returning the schema default when no row exists), plus `adopted($org, $key)` for the
"only if explicitly chosen" rule.

Groups: s01=7, s02=7, s03=7, s04=4, s05=4, s06=5, s07=4, s08=4, s09=4, s10=5, s11=6.

### 2.2 How consumers were traced (and two ways the first answer was wrong)

Consumers were traced mechanically by reflecting `SettingService`'s public methods, mapping each key
to the method that reads it, then finding callers of those methods, plus a literal search of
`app/` and `resources/views/`. **Two corrections were required, both because the mechanical answer
was wrong:**

1. **`channel_*` (s02) were reported UNUSED. They are CONNECTED.** The key is built at runtime —
   `CommsService::channelAllowedBySettings()` does `$settingKey = 'channel_' . $key` then
   `get($organization, $settingKey)`. No literal key string exists anywhere. This is precisely the
   trap the brief names: a setting with no obvious direct reference is not therefore unused.
2. **`date_format` was reported CONNECTED. It is UNUSED.** The only hit is
   `app/OpenApi/RulesExtractor.php:451`, `case 'date_format':` — the Laravel *validation rule*
   type, not this setting.

A third distinction is load-bearing and is not captured by "has a reference or not":
**UI-only references.** `week_start`, `assignment_model`, `cohort_basis`, `report_default_range`
and `report_timezone` appear in `SettingController::OPTION_SETS` and in
`resources/views/settings/tabs/_fields.blade.php`. Those maps choose which *option list* to render
in the settings form itself. They read the key as metadata, never as behaviour. The stored value is
inert. Same for `org_locale` and `currency`, which additionally have real consumers.

### 2.3 Inventory

Status key: **CONNECTED** = read by runtime behaviour · **UI-ONLY** = referenced only to render the
settings form · **UNUSED** = declared, validated, persisted, rendered, read by nothing.

| Setting key | Grp | Type / validation | Runtime consumers | Status |
|---|---|---|---|---|
| `org_locale` | s01 | `select` `[ar,en]`, default `ar` | `OrganizationResource:27`; option list in `SettingController:136`, `_fields.blade.php:12` | CONNECTED |
| `org_timezone` | s01 | `select` `[Asia/Riyadh,Asia/Dubai,Asia/Baghdad,UTC]`, default `Asia/Riyadh` | `OrganizationResource:28` | CONNECTED |
| `currency` | s01 | `select` `CurrencyService::codes()`, default `EGP` | `Refs::organizationCurrency():132` → every resource; option list `SettingController:138` | CONNECTED |
| `admin_contact_phone` | s01 | `text`, default null | `OrganizationResource:42` | CONNECTED |
| `date_format` | s01 | `text`, default `Y-m-d` | none (only `RulesExtractor:451`, a validation rule name) | UNUSED |
| `week_start` | s01 | `select` `[sun,sat,mon]`, default `sun` | option list only | UI-ONLY |
| `working_hours` | s01 | `text`, default `07:00-15:00` | none | UNUSED |
| `channel_whatsapp` | s02 | `toggle`, default true | `CommsService:91,99` via runtime key → gates `send()` | CONNECTED |
| `channel_sms` | s02 | `toggle`, default true | same | CONNECTED |
| `channel_email` | s02 | `toggle`, default true | same | CONNECTED |
| `channel_inapp` | s02 | `toggle`, default false | same | CONNECTED |
| `quiet_hours_start` | s02 | `text`, default `22:00` | none | UNUSED |
| `quiet_hours_end` | s02 | `text`, default `07:00` | none | UNUSED |
| `daily_digest` | s02 | `toggle`, default false | none | UNUSED |
| `lead_hold_max_hours` | s03 | `number`, default 720 | none — `hold_expired_at` is written only by `SeatService:229`, unrelated to leads | UNUSED |
| `first_response_hours` | s03 | `number`, default 4 | none | UNUSED |
| `reminder_hours` | s03 | `number`, default 24 | none | UNUSED |
| `cancel_hours` | s03 | `number`, default 4 | none | UNUSED |
| `visit_request_days` | s03 | `number`, default 30 | none | UNUSED |
| `idle_days_merge` | s03 | `number`, default 30 | none | UNUSED |
| `dedupe_merge_on_contact` | s03 | `toggle`, default true | none | UNUSED |
| `docs_required` | s04 | `json`, default 4 doc types | `ApplicationService:400` → `documentKeys()` | CONNECTED |
| `docs_optional` | s04 | `json`, default 3 doc types | none — `SettingService::documentTypes()` returns a hardcoded list and has **no callers** | UNUSED |
| `interview_decision_required` | s04 | `toggle`, default true | `ApplicationService:479`, gated by `adopted()` | CONNECTED |
| `guardianship_proxy_allowed` | s04 | `toggle`, default true | none | UNUSED |
| `appointment_duration_min` | s05 | `number`, default 45 | `SettingService::appointmentDuration():240` ← `ApplicationService:356`, `VisitService:80` | CONNECTED |
| `reminder_lead_min` | s05 | `number`, default 60 | none | UNUSED |
| `appointment_cancel_hours` | s05 | `number`, default 24 | none | UNUSED |
| `visit_followup_hours` | s05 | `number`, default 48 | none | UNUSED |
| `seat_hold_days` | s06 | `number`, default 30 | `ApplicationService:493` | CONNECTED |
| `seat_hold_auto_release` | s06 | `toggle`, default true | `SeatService:225` | CONNECTED |
| `withdrawal_refund_mid` | s06 | `number`, default 50 | none | UNUSED |
| `withdrawal_refund_late` | s06 | `number`, default 0 | none | UNUSED |
| `late_payment_grace_days` | s06 | `number`, default 7 | none | UNUSED |
| `assignment_model` | s07 | `select`, default | option list only | UI-ONLY |
| `support_window` | s07 | `text` | none | UNUSED |
| `cohort_basis` | s07 | `select` | option list only | UI-ONLY |
| `assignment_auto` | s07 | `toggle` | none | UNUSED |
| `review_moderation_required` | s08 | `toggle` | none | UNUSED |
| `publish_auto_default` | s08 | `toggle` | none | UNUSED |
| `listing_claimed_badge` | s08 | `toggle` | none | UNUSED |
| `followup_reminder_days` | s08 | `number` | none | UNUSED |
| `report_default_range` | s09 | `select` | option list only | UI-ONLY |
| `digest_weekly` | s09 | `toggle` | none | UNUSED |
| `alert_on_limit` | s09 | `toggle` | none | UNUSED |
| `report_timezone` | s09 | `select` | option list only | UI-ONLY |
| `retain_audit_months` | s10 | `number` | none | UNUSED |
| `retain_conversations_months` | s10 | `number` | none | UNUSED |
| `retain_activities_months` | s10 | `number` | none | UNUSED |
| `retain_visits_months` | s10 | `number` | none | UNUSED |
| `retain_inquiries_months` | s10 | `number` | none | UNUSED |
| `password_min_length` | s11 | `number`, default 8 | `SettingService::passwordRules():219` ← `TeamController:108,188` | CONNECTED |
| `password_expiry_days` | s11 | `number` | none | UNUSED |
| `two_factor_required` | s11 | `toggle` | none | UNUSED |
| `session_timeout_min` | s11 | `number` | none | UNUSED |
| `login_alerts` | s11 | `toggle` | none | UNUSED |
| `ip_lockout_attempts` | s11 | `number` | none | UNUSED |

**Totals: 57 keys — 14 CONNECTED, 5 UI-ONLY (inert), 38 UNUSED.**

### 2.4 Infrastructure that does not exist

Verified by directory existence:

| Path | Exists |
|---|---|
| `app/Jobs` | **no** |
| `app/Notifications` | **no** |
| `app/Listeners` | **no** |
| `app/Events` | **no** |

The only scheduled command is `seats:expire`, registered at `bootstrap/app.php:43`
(`->dailyAt('03:15')->withoutOverlapping()`). Every send in `CommsService::send()` is a manual,
immediate, synchronous action.

This confirms the premise recorded as OPEN-4 in `docs/AUDIT_FOLLOWUPS.md`, and it is the reason
`quiet_hours_*` and `daily_digest` cannot be honoured by any amount of wiring.

### 2.5 Two adjacent findings (verified, out of scope for both decisions)

- **`SettingService::documentTypes()` is dead code.** It has zero callers and returns a hardcoded
  array instead of reading `docs_required`/`docs_optional`. `ApplicationService` calls
  `$this->documentKeys($settings->get($org, 'docs_required'), $defaults)` instead. Net effect:
  `docs_optional` is genuinely UNUSED, and the hardcoded list can silently disagree with the
  schema.
- **`docs_optional` has no consumer**, so an institution cannot currently mark a document type
  optional; the required set is honoured and the optional set is inert.

### 2.6 Existing M11 tests

`tests/Feature/SettingsM11Test.php`, `tests/Feature/Api/SettingApiTest.php`,
`tests/Feature/SettingsAppointmentDurationTest.php`. Notable existing coverage:

- closed-`select` rejection (`SettingApiTest:505-519`: `org_timezone = 'Mars/Olympus'` → 422 on
  `errors.0.field`, and `assertDatabaseMissing` proving no bad row persists);
- unsupported currency rejected over the API (`:521+`);
- option-set mapping for `org_locale` (`:90`) and `org_timezone` (`:111`);
- readiness steps (`SettingsM11Test:239+`).

These constrain any Phase 2/3 work: validation, the `adopted()` semantics, and the
screen-is-never-empty readiness behaviour are all under test.

---

## 3. Risks identified in the baseline

| # | Risk | Why it matters here |
|---|---|---|
| R1 | No VCS | A wrong edit cannot be detected or undone; Phase 4's diff review is impossible |
| R2 | `starter.max_users = 3` | Any Phase 1 warn test using the starter plan must cope with an org already over-limit |
| R3 | `usage()` is 7 `count()` queries per call | Calling it inside every create path to build a warning would add 7 queries per write. The warning needs one targeted check, not a full `usage()` call |
| R4 | No `warnings` field exists | Any warning is a new field; must stay inside `meta` to avoid an envelope change |
| R5 | `channel_*` keys are runtime-built | Any future static search for setting consumers will report these as unused. Worth a code comment |
| R6 | `over_limit`/`over` semantics: `used > limit` | "At the limit" is **not** "over". Decision A requires distinguishing *approaching* / *at* / *exceeding*, but only `over` exists. No threshold for "approaching" exists in the system |
| R7 | 38 UNUSED settings are visible and editable | An administrator can set them and observe no effect |
| R8 | `seats` limit counts `registered_at IS NOT NULL` | Not the same as "seats currently held"; a warn on `seats` must use `usage()`'s own definition or it will disagree with the limits tab |

---

## 4. Open product decisions (no code written for any of these)

### Subscription (Phase 1)

| ID | Question | Why it cannot be assumed |
|---|---|---|
| S1 | Is `GET /subscription?tab=plans` (and its API twin) the approved upgrade destination, or should the warning carry no link at all? | No `upgrade` route exists; naming the plans tab as "the upgrade page" is a product statement |
| S2 | Confirm `meta.warnings` as the warning channel, or specify another | No warning field exists in the envelope today |
| S3 | Which of the 7 write operations should warn — all, or only the ones an institution realistically exceeds? | Attaching to all 7 adds a limit check to every create path |
| S4 | Is "approaching" required at a warning? | No threshold exists; Decision A forbids inventing one without approval |
| S5 | Should the warning appear on web form posts too, or API only? | Web uses flash messages; the two surfaces differ |

### M11 (Phase 2 — proposals only, `PENDING APPROVAL`)

Behaviour proposals are deferred to Phase 2 as the brief requires. Two facts constrain every
proposal and are recorded here so Phase 2 does not rediscover them:

- **`quiet_hours_*`, `daily_digest`, `digest_weekly`, `working_hours`, `support_window`,
  `reminder_hours`, `reminder_lead_min`, `visit_followup_hours`, `appointment_cancel_hours`,
  `followup_reminder_days` require a scheduler/notification layer that does not exist.** No proposal
  can be implemented without new infrastructure plus its approval.
- **`alert_on_limit` (s09) is notable:** it reads like it belongs to the subscription policy in
  Decision A. It has no consumer, and Decision A has already chosen warn-and-allow. Whether it
  should be wired to the Phase 1 warning, deprecated, or left inert is a decision.

Also awaiting decision: the `documentTypes()` dead-code situation in §2.5.

---

## 5. Phase 0 completion status

- [x] Baseline integrity inspected — **no VCS found; substitute manifest captured (§0)**
- [x] Subscription and plan models, services, limit calculations mapped (§1.1)
- [x] Every `409` classified; **none is subscription-limit related** (§1.2)
- [x] `over_limit` / `over` calculations and their tests located (§1.6)
- [x] Middleware / policies / gates / controllers / resources / response helpers inspected (§1.4)
- [x] M11 schema, validation, persistence, retrieval and runtime consumers mapped (§2.1–2.3)
- [x] Queue jobs, scheduled commands, notifications, listeners inspected (§2.4)
- [x] Tests, seeders, documentation inspected (§1.6, §1.7, §2.6)
- [x] Existing `docs/AUDIT_FOLLOWUPS.md` left untouched; this is a new file
- [x] **No application code modified during Phase 0**
- [x] Phase 1 — delivered (see §6)
- [ ] Phase 2 proposals — awaiting go-ahead

---

## 6. Phase 1 — warn-and-allow, delivered

### 6.1 The seven operations

Each is an existing `store`/`register` action; none is new. The warning is
attached to the response it already returns, so no request or route shape changed.

| Resource | Endpoint | Method | `meta.warnings` |
| --- | --- | --- | --- |
| branches | `POST /api/v1/organization/branches` | `OrganizationController::storeBranch` | `max_branches` |
| leads | `POST /api/v1/leads` | `LeadController::store` | `max_leads` |
| visits | `POST /api/v1/visits` | `VisitController::store` | `max_visits` |
| applications | `POST /api/v1/applications` | `ApplicationController::store` | `max_applications` |
| seats | `POST /api/v1/seats/applications/{id}/register` | `SeatController::register` | `max_seats` |
| campaigns | `POST /api/v1/campaigns` | `CampaignController::store` | `max_campaigns` |
| users | `POST /api/v1/team/members` | `TeamController::storeMember` | `max_users` |

### 6.2 Decisions as implemented

- **S1 — Plans page as destination.** `upgrade_url` is `route('subscription.index',
  ['tab' => 'plans'])`, the route that already exists. No `/upgrade` route is
  invented; an unresolvable URL is worse than none.
- **S2 — `meta.warnings[]`.** No new top-level envelope key, no new response
  class. `ApiEnvelope` was not modified: an empty meta is already coerced to
  `null`, so `warnings` is simply absent when there is nothing to say.
- **S3 — All seven operations**, per the table above.
- **S4 — 80% threshold**, `SubscriptionLimitWarning::APPROACHING_THRESHOLD = 0.8`,
  one constant for all seven resources. The numeric `threshold` ships in every
  warning so a client never hardcodes the rule.
- **S5 — API only.** No Blade, no JS, no M11 behaviour touched.

### 6.3 Boundaries

- **No enforcement.** The warning code path contains no `throw` and no status
  change. `test_creating_beyond_the_limit_is_exceeded_and_still_succeeds` asserts
  `201` *and* that the row exists.
- **No new 409.** Every pre-existing conflict code is untouched; the full suite
  passes unchanged.
- **No `subscription_limits` writes.** `usage()` already computes live counts and
  nothing reads that table. The warning counts with one targeted query per
  resource and writes nothing.
- **`reached` and `exceeded` are distinct.** Hitting the ceiling and blowing
  past it are different facts for the client; merging them loses that.
- **Counting happens after the create**, so `current` includes the new record.
  "How much is left" is the useful question, not "how much was there before".
- **`null` limit means unlimited** and warns nothing. A zero or negative limit is
  corrupt data and also warns nothing — advice built on a broken ceiling is worse
  than silence.
- **Counts are org-scoped.** A rival tenant's rows cannot inflate `current`;
  this is asserted, not assumed.
- **`alert_on_limit` untouched**, as decided.
- **Seats count registered applications only** (`registered_at` not null), the
  same definition `usage()` uses, so the warning and the limits tab cannot
  disagree.

### 6.4 Files

- New: `app/Services/SubscriptionLimitWarning.php` (the seam),
  `tests/Feature/Api/SubscriptionLimitWarningTest.php` (22 tests).
- Modified: the seven V1 controllers (injection + one `meta` line each),
  `lang/{ar,en}/messages.php` (three message keys + the `branches` usage label).
- Not modified: `ApiEnvelope`, `BillingService`, routes, migrations, models,
  `public/openapi.json`, any Blade view.

### 6.5 Verification

- Focused: `SubscriptionLimitWarningTest` 22 passed (117 assertions).
- The seven controllers' own suites: 112 passed, then 143 passed.
- Full suite: **701 passed (4972 assertions)**, up from 677 — the 24 new tests
  are the 22 above plus the two that arrived with the parallel `description`
  work already in the tree.
- `php artisan api:openapi --check`: contract matches (94 paths, 117 operations).
- `composer validate --no-check-publish`: valid.
- Baseline for comparison: commit `1cd87c0`.