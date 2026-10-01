# Audit Follow-ups — Living Tracker

**Created:** 2026-09-30
**Companion to:** `API_AUDIT.md` (read-only snapshot audit of 2026-09-27)

> `API_AUDIT.md` is a point-in-time, read-only snapshot. Its closing note states the audit
> modified no source. This file is the **living** tracker for work that audit surfaced and that
> is still outstanding. Nothing here is "fixed" until it is removed from this file with a
> passing test as evidence.

**Current state:** full suite green — `677 passed (4843 assertions)`.

**Contract:** `/api/v1` is documented by a generated OpenAPI 3.1 document at
`public/openapi.json` (94 paths, 117 operations, 53 of 60 mutation bodies inferred). Run
`composer openapi:check` to verify it has not drifted; it exits non-zero on any difference between
the application and the committed file. That belongs in CI — a spec that only regenerates on
request is a snapshot, and snapshots rot silently.

**Still open, and both are decisions rather than defects.** `DEFERRED-1` needs a commercial answer
on plan limits (block, warn, upgrade, or metered counters — metered also needs a consuming job for
`reset_at`). `OPEN-4` presupposes a job/notification layer that does not exist; `date_format` inside
M11 needs an output-format decision. None of them can be closed by writing code, and guessing at
any of them would put a policy decision inside a commit — the failure mode named in OPEN-2.

## CLOSED — D5, M08 reports did not apply branch scope

**Closed 2026-09-30.** Every `ReportService` method took `int $orgId` and nothing else, so a user
restricted to one branch read organization-wide aggregates — the only module in the API that
skipped `scopedQuery`. Branch-restricted users were shown counts for branches they do not hold.

Fix: all eight tabs accept `?array $branchIds = null`. `null` means "every branch", which is what
the Blade web panel passes and keeps its behaviour unchanged. A `ReportController` request always
passes `scopedBranchIds($request)`, never `null` — "covers all" and "covers none" are different
answers and must travel the same code path, or the next reader will re-derive "all" for the
second case. An **empty** array means *nothing*, not *everything* (`whereRaw('1 = 0')`); a
`whereIn` on an empty array is silently a no-op, which is exactly how the leak would return.

Tables without a `branch_id` are handled rather than skipped: `inquiries` is scoped through
`whereHas('opportunity')`, and `ads_campaigns` is institution-wide by design — the campaign rows
show for everyone, but their lead/applied/enrolled numerators are branch-scoped, because a
conversion rate computed over another branch's leads does not describe the campaign.

`meta.branch_scope` was added to the response so a client can tell "all" from a specific list.

Evidence: `tests/Feature/Api/ReportBranchScopeTest.php` (8 tests). Reverting the controller to
pass `null` fails 6 of them; the 2 that still pass are the deliberate regression guards (full
coverage still sees everything, and the no-argument default still means "all branches").

One bug surfaced while writing these: `has_data` for `overview` was keyed on `active_campaigns`,
an organization-wide counter that is not branch-scoped, so a user with an empty scope was told
"there is data" while seeing zeros. It is now driven by scoped counters only.

## CLOSED — D9, the M01 dashboard had no screen gate

**Closed 2026-09-30.** `m01.screen` is seeded and granted to both system roles, yet the dashboard
group was the only module group with no `api.module:*` middleware. It went unnoticed because the
web dashboard is an empty shell with literal `—` values; the API dashboard builds real counts from
the tables, so any user holding `m02` could read organization-wide KPIs without `m01`.

Fix: `routes/api.php` dashboard group now carries `api.module:M01`, same as the other eleven.
The M09/M11 pattern of separating the screen gate from the write check still applies — the
dashboard is read-only, so `m01.screen` alone is sufficient.

Evidence: `tests/Feature\Api/ModuleGateApiTest::test_the_dashboard_is_gated_like_every_other_module`
and `::test_the_dashboard_opens_for_a_user_holding_the_screen_permission`. Removing the middleware
turns the first from 403 to 200.

## CLOSED — P1.8 residual: reports had no parameters, and aggregated in PHP

**Closed 2026-09-30.** `GET /api/v1/reports` accepted `tab` and nothing else. Eight fixed
aggregations that could not answer "how many applications in these branches, this year", and every
one of them loaded whole result sets into memory to fold them there.

Now accepts `branch`, `from`, `to`, `year`, `campaign` — validated, never silently dropped — and
every fold happens in SQL.

The shape is `app/Support/ReportFilter.php`, a value object holding the dimensions, because the
dimensions do **not** apply uniformly: `visits` has no `academic_year_id`, `capacities` has no
content date, `inquiries` has no `branch_id`. Loose arguments would make every query re-ask
"does this dimension apply here" eight times.

The invariant that matters: **a filter narrows and never widens.** `branch` is an *intersection*
with the caller's scope, not a replacement for it. `ReportFilter::applyBranches()` is the only
place that decides, and an empty array means *nothing* (`whereRaw('1 = 0')`) — a `whereIn` on an
empty array is a silent no-op, which is how D5 would return.

Date ranges are measured on each table's own date column, not one shared `created_at`: visits on
`scheduled_at`, campaigns on `start_at`. One shared column would give the same tab different
numbers depending on which table built it — the exact class of disagreement D4 was.

A dimension that cannot apply to the requested tab is **rejected**, not ignored: `422` with
`filter_not_applicable` naming the parameter and listing what the tab does accept. Ignoring it
would return a report that looks filtered and is not. `meta.parameters` and
`meta.accepted_parameters` publish what was actually applied.

The web panel keeps calling `ReportFilter::everything($orgId)`, so its behaviour is unchanged.

**On the performance half.** `opportunities` now groups on `(status, grade, branch_id)` in SQL —
48 rows instead of one per opportunity. `applications` and `visits` replace four-column fetches
followed by in-memory counting with grouped queries and `SUM(CASE WHEN …)`. `capacity` was the
worst: it fetched **every** enrolled application and **every** active hold to group them by
`branch|grade` in a closure; that is now one grouped query each. `campaigns` was an N+1 — three
queries per campaign, so a dashboard read cost `3 × campaign_count` queries — and is now one
grouped query on `campaign_id`.

**A test that asserts the right property.** `ReportQueryCostTest` does **not** assert numbers:
they are correct either way, so a numbers-based test passes on the regression. It asserts query
*shape* — no statement may read a heavy table and return rows without `group by` / `count(` /
`distinct`. Reverting `capacity` to in-memory folding fails it while the query *count* stays
identical, which is why the first attempt at this test (query counts) was wrong and was replaced.

**Evidence:** `ReportParametersTest` (13), `ReportQueryCostTest` (4), plus `ReportBranchScopeTest`
re-asserting D5 still holds through the new object.

## CLOSED — P1.9 residual: request bodies behind helper methods

**Closed 2026-09-30.** `RulesExtractor` read `validate([...])` literals only, so 12 mutations were
published with `x-request-body-inferred: false`. Now 53 of 60 mutations have their body inferred,
and the 7 that do not are each genuinely bodyless or validate non-literally.

Three shapes are now followed, all within the controller class:

1. `$request->validate([...])` — a literal array. Direct.
2. `$request->validate($this->rules($request, $isUpdate))` — the helper **returns** the array
   (`CampaignController`).
3. `$this->validateScope($request)` — the helper itself calls `validate` (`TeamController`), and
   builds `$rules` in a local, then adds keys with `$rules['k'] = [...]`.

Following the helper means the description comes from where the rule is written, which is what
makes it generated rather than guessed.

Two parsing traps worth recording, both of which produced silently-wrong output first:

- A column chain like `$table->foreignId('x')->nullable()` roots at a `Variable`, not a `StaticCall`.
  Looking for static calls finds zero columns and the schema comes out empty.
- `$rules = [...]` as a statement is a `Stmt\Expression` wrapping an `Expr\Assign`, not a bare
  `Assign`. Checking the outer node misses every assignment without erroring.
- `down()` migrations also call `Schema::table`; assigning rather than merging the second result
  let `down()`'s empty closure erase the columns `up()` had added.

The remaining 7: four are genuinely bodyless (`logout`, `logout-all`, `approve`, `default`) and
three validate through non-literal helpers (`applications/{id}/status`,
`applications/{id}/documents/{document}`, `settings/{group}`). All seven carry
`x-request-body-inferred: false` and a description saying so — the contract marks its own gap
instead of implying "no input".
## CLOSED — P1.7 residual: uploaded files were quarantined, never scanned

**Closed 2026-09-30.** The previous note recorded the real state of the gap: `quarantined_until` was
a **time lock**, not a gate on a decision. Nothing inspected the bytes. There was no scanner, no
`scan_result`, and nothing that ever released a held file early — the file simply became readable
when the clock ran out. The audit asked for a "quarantine step"; only the holding half existed.

**Migration `0013`** adds `scan_result`, `scan_engine`, `scan_detail`, `scanned_at`.

**The three-state verdict is the whole point.** `clean` / `infected` / **`unavailable`** — and
`unavailable` is the one that matters. It means *nobody scanned this file*. Treating it as `clean`
makes disabling the scanner the easiest possible bypass: stop `clamd` and every upload becomes
readable. So `DocumentScanResult` carries all three, and `signedUrl()` refuses anything that is not
`clean` — after the quarantine window expires, and with no admin override. `unavailable` is
`fail`, not `pass`.

**Infected is not quarantined, it is deleted.** A detected malicious file is removed from the disk
immediately and the upload is refused with `file_infected`. It does not wait out a timer, and the
refusal is audited (`document.file_rejected_infected`) — a rejected upload with no audit row is a
rejection nobody can investigate later.

**The seam, not the tool.** `DocumentScanner` is an interface; `ClamAvClient` speaks INSTREAM over
a raw socket with no composer dependency, because a network-adjacent package in the download path
is a supply-chain decision, not an implementation detail. `ClamAvDocumentScanner` is the default
binding and returns `unavailable` when `clamd` is not configured — the key part is the client
distinguishes a broken daemon from `OK`. Wiring a different engine touches no download logic and no
download test.

A deliberate limit: this detects nothing beyond what the engine reports. It removes the classic
remote-execution vector (no `.php` or `.html` can be created, and a lying extension is caught by
the content check) but it is not a substitute for an engine that knows about malformed PDFs.

**Evidence:** `tests/Feature/Api/DocumentScanApiTest.php` (7). The load-bearing one sets the
verdict to `unavailable` with `quarantine_minutes = 0`, so no time lock stands in the way and the
scan verdict alone decides — treating `unavailable` as `clean` turns that test 200 instead of 422.
`tests/Support/FakeDocumentScanner.php` binds in the other file tests; without it every upload in
CI lands on `unavailable` and the download tests fail for a reason unrelated to what they check.

## CLOSED — OPEN-2: one known initial password for every member

**Closed 2026-09-30.** `schoolfinder.team.initial_password` was the literal `changeme123`, given to
every member created without a password, in every organization. A single credential published in
this repository: entering any staff account required no guessing. The setting is gone, not
replaced.

`Str::password(16, true, true, true, false)` per member. The plaintext is returned once inside
`App\Support\NewMember` and never stored, logged, or put in the resource body — it goes in
`meta.initial_password`, so it does not ride along with every later read of that member. A test
asserts exactly that separation.

Migration `0014` adds `users.must_change_password`, defaulted to `false` so existing staff are not
locked out by a new column. The flag is set when the password was generated and surfaced in
`/me`. **It enforces nothing by itself** — whether an institution forces a change on first login is
a policy decision, and putting that policy in a column default would have smuggled it in. The
column records the state and the API announces it; the policy reads it in one place later.

Two things found while doing this, both of which would have made the flag a lie:

- `must_change_password` was missing from `User::$fillable`, so `create()` silently dropped it. The
  column existed, the value did not.
- no `boolean` cast, so `1`/`0` reached clients as numbers.

**Evidence:** `TeamApiTest` — generated password is shown once and matches the stored hash, is not
the old literal, is absent from `data`, sets the flag; two members never share a password; an
explicitly chosen password is neither generated nor flagged.
## CLOSED (residual closed above) — P1.7 files: application documents could hold no file

**Closed 2026-09-30.** `application_documents` had no path, size, mime type, or checksum. A
document was a checklist row. There was nowhere to put a scanned transcript and nothing to open.

Migration `0012_01_00_000000_add_files_to_application_documents_table.php` adds `disk`, `path`,
`original_name`, `mime_type`, `size_bytes`, `checksum`, `uploaded_by`, `uploaded_at`,
`quarantined_until`.

All nullable except nothing: the row must exist before a file is uploaded, because "required" means
"required", not "already uploaded". Merging the two makes the list a upload-state machine instead
of a review state, and `status` (`missing → submitted → approved`) drives the reviewer's UI.
`DocumentFileService` separates the two: `status` is review, the file columns are upload.

Three endpoints under `/applications/{id}/documents/{document}/file` — a sub-resource, not a verb
in the path, and deliberately not folded into the existing status `PATCH`. Uploading sets
`status = 'submitted'` itself; letting the client send both would be two writes to one outcome.

Rules, each with a reason:

- **Random path.** `documents/{org}/{doc}/{32 hex}` — `application_id + key` are guessable
  integers, so a derivable path is a public file. The stored extension comes from the allowlist,
  never the uploaded filename: a `.php` name cannot produce a `.php` file on disk.
- **Allowlist, then content.** Extension first (cheap, rejects `evil.php` before reading it), then
  the detected type. A `.pdf` name containing PHP is caught by the second barrier. A rejected file
  is deleted — "forgotten" is not "rejected", and a rejected file nobody can reference is a leak.
- **Quarantine on by default.** `quarantined_until` is set on upload and downloads are refused while
  it is in the future. A downloadable-until-scanned file is a liability, not a workflow.
- **Replace, not accumulate.** Re-uploading deletes the previous file; accumulating copies makes
  "edit the document" an undo with no record.
- **Delete the file, not the row.** The row is the review state and the audit trail; deleting it
  destroys both. An approved document takes no file writes at all (`file_locked`).

`ApplicationDocumentResource` keeps the pre-existing top-level `has_file` and adds a `file` block;
removing a published field would break clients for no gain.

**Evidence:** `tests/Feature/API/DocumentFileApiTest.php` (16 tests) over a faked disk: the lying
extension, the lying content, quarantine refusal then expiry, replacement leaving no orphan,
cross-tenant and cross-application 404, `m04.document` required for writes, and a row pointing at
a missing file reported as `file_missing_on_disk` — distinct from `missing_file` because one is
normal and the other is an inventory fault.

## DEFERRED-1 — M10 subscription plan limits are reported but never enforced

**Status:** Deferred by user decision on 2026-09-30. M10 is otherwise complete and green
(`SubscriptionApiTest` + `SubscriptionM10Test` = 62 tests, 356 assertions).

### What exists

`BillingService::usage()` (`app/Services/BillingService.php:206`) computes both the actual
counts and the plan ceilings, and derives `over_limit`:

```php
'over_limit' => collect($limits)
    ->filter(fn ($limit) => $limit !== null)
    ->map(fn ($limit, $key) => ['key' => $key, 'limit' => (int) $limit])
    ->filter(fn ($row) => ($usage[$row['key']] ?? 0) > $row['limit'])
    ->values()
    ->all(),
```

`SubscriptionController` surfaces this read-only at `GET /api/v1/subscription/filters` — each
row carries `used`, `limit`, and a boolean `over`.

### What is missing

Nothing **blocks** anything. A grep across `app/Services` for any limit gate
(`LIMIT_REACHED`, `plan_limit`, `exceeds`, `max_*`) returns **zero** hits outside plan CRUD,
the resource, and the usage snapshot above. The ceilings are therefore
`max_users`, `max_branches`, `max_leads`, `max_visits`, `max_applications`, `max_seats`,
`max_campaigns` (+ `storage_mb`, which has no counter at all).

An organization on a plan with `max_seats = 5` can register unlimited seats; the only signal is a
read-only boolean in a filters response that nothing calls.

### Why it was not simply implemented

The behaviour on exceeding a limit is a **commercial policy** decision, not a wiring fix, and the
options are materially different:

| Option | Behaviour | Cost / risk |
|---|---|---|
| Hard block | Mutation fails `409` once at/over the ceiling | Blocks legitimate work; needs care that admins can still unsubscribe/adjust |
| Soft warn | Mutation succeeds, response carries `over_limit` | Cheapest, but unenforced in practice |
| Auto-upgrade | Mutation triggers a plan change | Needs payment integration that does not exist |
| Metered | Count resets on `reset_at` | `SubscriptionLimit.reset_at` is written at `BillingService.php:338` but never read |

`SubscriptionLimit` currently stores only `reset_at` — it is a placeholder for the metered
option, not a working quota counter.

### To pick this up

1. Get the policy answer (block / warn / upgrade / meter).
2. The natural enforcement point is a single shared helper, mirroring the pattern already used
   for `SettingService::passwordRules()` — one source, called by the seven create paths
   (`TeamController::store`, lead/visit/application/seat/campaign stores).
3. If *metered* wins, `SubscriptionLimit` needs real per-period counters, and `reset_at` needs a
   consuming job.
4. Add `409` with a named `ErrorCode` (not a string-matched Arabic `ValidationException`).

---

## CLOSED — OPEN-3: M11 display settings had two competing sources of truth

**Closed 2026-09-30.** This was filed as "awaiting a decision on which side wins". On reading the
writers it is not a decision — it is a field with no writer.

`organizations.timezone` and `organizations.locale` are written **once, at creation** (the seeder,
`Asia/Riyadh` / `ar`) and never again: `OrgService::updateProfile()` writes `name`, `address`,
`website`, `phone`, `email` — not these two. So the column had no writer on any user-facing path,
while the setting beside it was validated against a closed option list, editable from M11, and
translated in both `lang/ar` and `lang/en`.

The symptom: an administrator sets the timezone to `Asia/Dubai` in M11, and the API keeps
reporting `Asia/Riyadh`. There is no policy under which that is the right answer — the published
field simply cannot be changed by anyone. Reading the column was never a choice between two live
sources; it was reading the dead one.

**The resolution follows the rule already written in this codebase, not a new one.**
`SettingService::adopted()` states it: *a gate built on a value is a behaviour change for everyone
who never pressed the field — therefore it applies only when a stored row exists.* `adoptedValue()`
implements it for the duplication case: the fallback is the column, and it applies **only when the
institution has actually adopted the setting**.

That is safe without a migration because **the two defaults are identical** (`Asia/Riyadh`, `ar`),
so an institution that never touched M11 reads exactly what it read before — the same reasoning
that made S11 `password_min_length` safe to adopt. One deliberate exception: a row that *exists*
with a null value is an explicit choice of "empty", not a reason to fall back to the column.

`currency` already went this way — it has no `organizations` column at all, and
`Refs::organizationCurrency()` reads it from settings. So the precedent is in the same file the
resource already used.

**Two corrections to my own note.** First, it claimed `OrgService` "never writes either set", which
is false: it writes `phone`. Second, it listed `admin_contact_phone` as a third duplicate, which it
is not — that is the **administrator's** contact number, not the school's, so it is a separate
field, not a competing copy. Its actual defect was different and worse: it was written by the
settings screen and **read by nothing at all**, so a value collected from the user was discarded
on the next save. It is now published as `admin_contact_phone`, deliberately distinct from `phone`.

**Still open inside M11, and correctly so:** `date_format`. It has no consumer against 33 hardcoded
`'Y-m-d'` presentation sites. Wiring it is a decision about output format — machines should stay
on ISO-8601 — not a defect to fix, and it is not covered by this change.

**Evidence:** three tests in `OrganizationApiTest`, all through the real `PUT /settings/s01` path.
One asserts the column value is reported while nothing is adopted (the no-regression guard), one
asserts an adopted `org_timezone` reaches the payload *and* that the column did not move (the
evidence that the column is unwritable), one asserts the collected admin phone is published and
stays distinct from `phone`.

---

## OPEN-4 — M11 time-window settings presuppose infrastructure that does not exist

`working_hours`, `support_window`, `quiet_hours_start` / `quiet_hours_end`, `reminder_hours`,
`visit_followup_hours`, `appointment_cancel_hours`, `reminder_lead_min`.

Verified: **no `app/Jobs` directory, zero `dispatch()` / `ShouldQueue` usage, no reminder or
notification table.** The only scheduled command is `seats:expire`. Every send in
`CommsService::send()` is a manual, immediate action.

Therefore `quiet_hours` must **not** be wired as a gate on `send()` — that would stop an admin
from sending a seat offer at 23:00. These fields belong to an automated messaging/reminder
feature, not to a wiring fix. Do not "fix" them by blocking manual sends.

### Inventory (verified 2026-09-30 — declared, validated, editable, read by nothing)

Every one of these is in `SettingService::schema()`, is type-checked by `updateGroup()`, is
rendered by the M11 screen in both languages, and has **no reader anywhere in `app/`**:

| group | keys |
|---|---|
| s01 | `working_hours`, `week_start`, `date_format`, `quiet_hours_start`/`quiet_hours_end` (s02) |
| s02 | `daily_digest` |
| s03 | `first_response_hours`, `reminder_hours`, `cancel_hours`, `idle_days_merge`, `visit_request_days`, `dedupe_merge_on_contact` |
| s05 | `reminder_lead_min`, `appointment_cancel_hours`, `visit_followup_hours` |

By contrast these **are** wired, and are the model for what a connected setting looks like:
`appointment_duration_min` (`VisitService`, `ApplicationService` via
`SettingService::appointmentDuration()`), `seat_hold_days` and `seat_hold_auto_release`
(`ApplicationService`, `SeatService`), `password_min_length` (`TeamService` via `passwordRules()`),
`docs_required` / `docs_optional` (`documentTypes()`), and `currency` (every resource through
`Refs::organizationCurrency()`).

**These are not all the same kind of gap, and that distinction decides what happens to each:**

- **Numeric policy thresholds** (`reminder_hours`, `seat_hold_days`, `first_response_hours`) — the
  project has *already decided* these ship inert. `SettingService::schema()`'s own docblock says
  S03…S10 numeric values are "illustrative examples", and `adopted()` exists so a gate fires only
  for an institution that pressed the field. Wiring them is a product decision per key, not a
  defect.
- **`quiet_hours_*`, `daily_digest`, `working_hours`** — these imply a scheduler that does not
  exist (see above). They cannot be honoured by any amount of wiring.
- **`week_start`, `date_format`** — presentation decisions, not behaviour.

**Deliberately not done: marking these inert in the M11 UI.** It was considered and rejected —
the schema docblock already declares the intent, and a "not yet enforced" badge on 13 fields would
contradict a documented design decision rather than fix a defect. Flagging a knob as inert is only
an improvement when nobody meant it to be live.
