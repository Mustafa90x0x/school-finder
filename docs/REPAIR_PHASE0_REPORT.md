# Repair Phase 0 — Environment / Deployment Repair — Report

**Date:** 2026-10-07 · **Source of truth:** `docs/PRE_DEPLOYMENT_AUDIT.md` (§28–30 and the issue register)
**Scope (approved):** DEP-01, DEP-08, DEP-02, DEP-03, DEP-04, DEP-05, DEP-06, DEP-09, DEP-10, DEP-13 (configuration only), DEP-14, DEP-28, DEP-32, DB-12, DEP-07.
**Out of scope and untouched:** SEC-01 (DEFERRED TO REPAIR PHASE 1), all other Phase 1 security work, M02–M06 feature work, Flutter.

---

## 1. Executive Summary

All 15 Phase 0 issues are resolved in code, configuration or documentation. Each fix is minimal and reversible, and none changes an API contract.

- **Login 500 removed.** The cache tables are created by a guarded migration (DEP-01).
- **Production template.** `.env.production.example` (no secrets) targets `https://syntrix-eg.com/schoolfinder` and documents every variable (DEP-08/13/28/32).
- **Assets under the sub-path.** Font URLs in the built CSS are now relative, so they resolve under `/schoolfinder` (DEP-03).
- **No demo data in production.** Production seeding is blocked; the first organization and administrator are created with an explicit `php artisan app:bootstrap` (DEP-09).
- **Invited staff can use the API.** Accepting an invitation now verifies the invited address (DEP-07).
- **ClamAV can mark documents clean.** It previously could not, because of a wrong file path (DB-12).

Verification:
- **Full suite (SQLite):** 1297 passed.
- **Full suite (MariaDB 10.11):** 1295 passed; the 2 failures are pre-existing test bugs outside Phase 0 (§4).
- **Clean export in production mode:**
  - Booted from `git archive` with config, route, view and event caches.
  - All 80 design screens crawled under an emulated `/schoolfinder` prefix: 67 × 200, 13 × 404 (detail pages for records that do not exist in an empty database), 0 × 500, no font or asset 404s.
  - API login → `/me` returned 200.

**SEC-01 remains open, so the application is still not production-ready.** Phase 0 itself is complete. **Go/No-Go: READY FOR PHASE 1.**

## 2. Audit Baseline

| Item | Before Phase 0 |
|---|---|
| Audit verdict | NOT READY — P0: SEC-01, DEP-01, DEP-08 (+SEC-21) |
| Tests | 1277 passed (SQLite) |
| Login with `CACHE_STORE=database` | HTTP 500 (`no such table: cache`) |
| `schedule:list` / `schedule:run` | QueryException (`cache_locks` missing) |
| Clean git export | Fails to boot (`bootstrap/cache` missing) |
| Fonts under `/schoolfinder` | 404 (`url(/build/assets/…)`) |
| `ext-intl` | Used but undeclared; without it 38 of 80 screens return 500 |
| Invited member, API login | 403 `email_unverified` |
| `db:seed` in production | Demo org + `admin@example.test` with a known default password |
| ClamAV with clamd running | Every scan returned `ERROR: cannot stat file`, so documents stayed locked forever |
| Baseline commit | `6c3ee8d` — sync of device-only files (the user's `.env.example` change, `public/.htaccess`, storage placeholders) before any change |

## 3. Changes Made

| Issue | Root cause | Files | Solution | Why | Migration | API impact | Flutter impact |
|---|---|---|---|---|---|---|---|
| **DEP-01** | `CACHE_STORE=database` (config default and `.env`) but the Laravel 12 cache migration was missing | `database/migrations/0001_01_01_000001_create_cache_table.php` (new) | The standard Laravel `cache` + `cache_locks` migration, guarded with `Schema::hasTable` | Keeps the intended architecture (database cache: login throttle, API rate limits, scheduler locks). The guard makes it safe on databases where the tables were created by hand | **Yes** (additive, reversible) | None | None |
| **DEP-08** | Only a dev `.env` existed (debug on, root DB user, log mailer) | `.env.production.example` (new), `.env.example` (header comment) | Production template: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://syntrix-eg.com/schoolfinder`, placeholder DB/mail, `LOG_LEVEL=warning`, daily logs. No secrets: every credential is empty and marked REQUIRES DEPLOYMENT CONFIGURATION | Separates LOCAL / TEST / PRODUCTION | No | None | None |
| **DEP-02** | `Number::format` (intl) is used about 103 times but was not declared | `composer.json`, `composer.lock` | `"ext-intl": "*"` in `require`. The lock `content-hash` and `platform` were updated with Composer's own hash function; no packages changed (the network is blocked for `composer update`) | Composer now refuses to install on a server without intl, instead of 500s at runtime | No | None | None |
| **DEP-03** | Vite wrote root-absolute `url(/build/assets/…)` into the CSS | `vite.config.js` | `base: './'` for `build` only (dev server unchanged). Fonts become `url(./font.woff2)`, relative to the CSS file | Works under any prefix without hard-coding the production URL. `<link>`/`<script>` tags still come from Laravel (`APP_URL`/request) | No | None | None |
| **DEP-04** | `public/.htaccess` existed only on the device (untracked) | `public/.htaccess` | Tracked (baseline commit). Rules unchanged; added a commented `RewriteBase /schoolfinder/` note for Alias set-ups | Preserves the existing rules, including the `Authorization` header forwarding the API needs | No | None | None |
| **DEP-05** | `storage/**` and `bootstrap/cache` placeholders were untracked | `storage/**/.gitignore`, `bootstrap/cache/.gitignore` | Tracked (baseline commit, copied from the device). Runtime files stay ignored | A clean `git archive` export now boots (verified) | No | None | None |
| **DEP-06** | `MAIL_MAILER=log` (reset links in the log); no SMTP template | `.env.production.example`, `docs/DEPLOYMENT.md` §14, test | SMTP template with empty credentials, a "never `log` in production" note and a deployment check. Test: the reset mail goes through the mailer (array transport, nothing sent) and links to `https://syntrix-eg.com/schoolfinder/reset-password/…` | No SMTP credentials invented | No | None | None |
| **DEP-07** | `InvitationService::accept` created users with `email_verified_at = NULL`, and the API (`SF_API_REQUIRE_VERIFIED=true`) rejects unverified users | `app/Services/Team/InvitationService.php` | On successful accept, `email_verified_at = now()`. The address is fixed by an authorised admin's invitation and cannot be changed on acceptance; the token is single-use, hashed, 48 characters and time-limited | The verification requirement is unchanged; unverified accounts are still rejected (test) | No | Invited members get 201 on login instead of 403. No response shape or status-code changes | Invited staff can log in |
| **DEP-09** | `DatabaseSeeder` always ran `DemoDataSeeder`; `env()` in the seeder is null under `config:cache`, so the default password was used | `database/seeders/DatabaseSeeder.php`, `DemoDataSeeder.php`, `app/Console/Commands/BootstrapApplication.php` (new), `lang/{ar,en}/fx-admin.php` (audit label) | 1. `db:seed` in production seeds roles and permissions only. 2. `DemoDataSeeder` throws if `APP_ENV=production` (`app()->environment()` works with config cache). 3. `php artisan app:bootstrap` details below | Production gets no demo accounts and an explicit, auditable first-admin path | No | None | None |
| **DEP-10** | `ads:expire-campaigns` existed but was not scheduled (expiry only happened when a list was viewed) | `bootstrap/app.php` | `dailyAt('00:10')->withoutOverlapping()`. Expiry is date-based (`end_at < today`) and idempotent | The design canvas says campaigns end automatically ("الباقة لا تُجدد تلقائياً") | No | None | None |
| **DEP-13 (config)** | `SESSION_PATH=/`, Secure flag unset | `.env.production.example` | `SESSION_PATH=/schoolfinder`, `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN=null`, `SAME_SITE=lax`. Verified: both cookies are sent with `path=/schoolfinder; secure` | Config part only; security headers (SEC-09 code part) are deferred | No | None | None |
| **DEP-14** | No trusted proxies, so `http://` URLs behind a TLS proxy | `config/trustedproxy.php` (new), template, docs | Uses Laravel's native fallback `config('trustedproxy.proxies')` from `TRUSTED_PROXIES`, **default none**. Verified: spoofed `X-Forwarded-*` ignored by default; honoured only from a listed proxy | Nothing trusted unless the hosting set-up requires it | No | None | None |
| **DEP-28** | About 40 undocumented variables; `SF_PUBLIC_HOST` defaults to a placeholder; `API_BASE_URL` is unused | `.env.production.example`, `.env.example`, `docs/DEPLOYMENT.md` | Every variable read by `config/` is documented (a test enforces this). Undecided values are left **commented** (unset ≠ empty). `SF_PUBLIC_HOST` is marked REQUIRES DEPLOYMENT CONFIGURATION; `API_BASE_URL` is documented as Flutter-side only | No values guessed | No | None | None |
| **DEP-32** | Queue was `database` with no jobs tables; nothing is queued | `.env.example`, `.env.production.example`, docs §15 | `QUEUE_CONNECTION=sync`. No jobs migration and no worker. The path to enable a queue later is documented | There is no async workload (no `ShouldQueue` or queued mail/notifications) | No | None | None |
| **DB-12** | No clamd means documents never open. **New finding:** `ClamAvDocumentScanner` passed the disk-relative path to `ClamAvClient::scanFile`, which opens the file to stream it, so every scan failed even with clamd running. The class docblock wrongly said files are released after quarantine | `app/Services/ClamAvDocumentScanner.php`, docs §16 | Pass the absolute path (one token). The docblock now states the true fail-closed behaviour. ClamAV requirement and hosting options documented | Keeps fail-closed (`clean` only), with no bypass switch. Tests: clean, infected, and unreachable clamd stays locked | No | None (same error codes) | None |

`php artisan app:bootstrap` (DEP-09):
- Seeds roles and permissions, then creates one organization and its super-admin.
- The password is entered twice with hidden input; it is never a command-line option and never printed.
- In production it asks for confirmation (`--force` skips the prompt).
- It refuses a duplicate organization slug or e-mail, writes an audit entry and creates no demo data.
- It never runs automatically.

Documentation:
- `docs/DEPLOYMENT.md` (new) covers the 20 required topics.
- `README.md`: corrected PHP and extension requirements, the demo-password note and the stale test count, and linked the deployment guide.

Other change: `.gitignore` now also ignores `/.env.production`.

Commits (on top of `6c3ee8d`): `6d0b7c0`, `b7d5b7a`, `c4fface`, `23ec9ec`, `138ce2e`, `0f711fe`, `6cdf7ed`, `efc9dff`, `f28223a` (+ this report).

## 4. Deferred Issues

| Issue | Status / reason | Phase |
|---|---|---|
| **SEC-01** (super-admin takeover via team password reset/status) | **DEFERRED TO REPAIR PHASE 1** — not touched | 1 |
| SEC-09 code part (HSTS/CSP/XFO/nosniff middleware) | Only the cookie configuration was in Phase 0 | 1 |
| Admin-created members (`TeamService::createMember`) also have `email_verified_at = NULL`, so they are blocked from the API and from `verified` web routes until they verify by e-mail (needs working SMTP) | Observed while fixing DEP-07; DEP-07 covers invitations only. **DECISION REQUIRED**: verify on creation, or require e-mail verification | 1 |
| DB-12 follow-up: no `documents:rescan` command (files uploaded while clamd was down stay locked; re-upload needed) | Feature, not configuration | 2 |
| DB-13 absolute media URLs stored from `APP_URL` | Set `APP_URL` correctly before the first upload (documented) | 2 |
| `config/app.php` hard-codes timezone `UTC`; `APP_TIMEZONE=Asia/Riyadh` in `.env` has no effect | Changing it alters date logic. **DECISION REQUIRED**; documented | 2 |
| `SF_PUBLIC_HOST` value (public landing host) | **DECISION REQUIRED** — not invented | Deploy config |
| Non-production `db:seed` with cached config still falls back to the seeder's default password (`env()` is null) | Local only; production is now blocked | 2 |
| **New:** `CampaignM07Test::test_launch_is_blocked…` and `SubscriptionM10Test::test_paid_invoice_is_not_audited_twice` query a non-existent `audit_logs.subject_id` column. On SQLite the unknown double-quoted identifier becomes a string literal, so the assertions pass vacuously; on MariaDB they error | Pre-existing test bug (files not touched); the test should use `entity_id` | 2 |
| Full `migrate:rollback` fails at migration 0012 on MySQL (audit) | Rollback procedure uses backups instead (documented) | 2 |
| All other Phase 1/2/3 register items (SEC-02…SEC-21, API-*, DB-*, MOD-*, other DEP-*) | Not in scope | 1–3 |

## 5. Tests

| # | Command | Result | Notes |
|---|---|---|---|
| A | Clean `git archive HEAD` export + `php artisan about` | Boots: production, debug OFF, URL `syntrix-eg.com/schoolfinder` | DEP-05 |
| B | `php artisan optimize` (config, routes, events, views) in production mode | All DONE | `route:cache`, `view:cache`, `config:cache` |
| C | MariaDB `migrate:fresh --seed` (twice) | OK; 71 tables, all InnoDB; `cache`/`cache_locks` present | Disposable DBs `aud_p0*` only |
| D | MariaDB: device-like DB without cache tables, then `migrate` | Cache migration ran; tables created | Also: tables pre-created, so guard skips; `rollback --step=1` + re-migrate OK |
| E | Cache behaviour (put/get/lock on `database` store) | OK | Test + tinker on MariaDB |
| F | Production `db:seed --force` | Roles only; 0 orgs / 0 users; `DemoDataSeeder` direct call refuses | Test + real export |
| G | `app:bootstrap` (production, piped hidden input) | Org + super-admin created; password not in output | Tests cover mismatch, weak, duplicate, confirmation |
| H | Invitation → accept → `POST /api/v1/auth/login` → `GET /api/v1/me` | 201 → 200 | Fails without the fix (verified); unverified users still get 403 |
| I | `npm run build`; grep compiled CSS | 0 occurrences of `/build/`; fonts `url(./…)` | Dev server (`vite`) still works |
| J | Sub-path crawl (Playwright, router emulating Apache under `/schoolfinder`, production caches, empty bootstrap org) | 80 screens: 67 × 200, 13 × 404 (missing record IDs), **0 × 500**, no asset/font 404, no request outside `/schoolfinder` | Cookies `path=/schoolfinder; secure` |
| K | `php artisan schedule:list` | `seats:expire` 03:15, `ads:expire-campaigns` 00:10 | `schedule:run`, both commands run OK |
| L | Production template validation (`ProductionEnvTemplateTest`) | Pass | No secrets or dev URLs; all config env vars documented |
| M | `composer validate`; `composer check-platform-reqs --lock` | valid; `ext-intl` success | |
| — | `php artisan test` (SQLite) | **1297 passed** (11341 assertions) | +20 new tests in `tests/Feature/RepairPhase0` |
| — | `php artisan test` (MariaDB 10.11) | 1295 passed, 2 failed | Failures are the pre-existing `subject_id` test bug (§4); all Phase 0 tests pass |
| — | `php artisan api:openapi --check` | Matches (252 paths, 303 operations) | No API contract change |
| — | Trusted proxies | Default: forged `X-Forwarded-Proto` ignored. With `TRUSTED_PROXIES=127.0.0.1`: honoured | |
| — | Secret scan of the diff since baseline | No secrets added | |

## 6. Production Deployment Requirements

Full procedure: `docs/DEPLOYMENT.md`.

- **PHP:** 8.2/8.3 with intl, pdo_mysql, mbstring, openssl, ctype, fileinfo, filter, hash, iconv, json, session, tokenizer, xml, xmlwriter, dom.
- **Environment:** copy `.env.production.example` to `.env`; `key:generate`. Fill DB_*, MAIL_*, SF_CLAMAV_HOST, SF_PUBLIC_HOST, and TRUSTED_PROXIES (only if a proxy is in front).
- **Database:** MySQL 8 / MariaDB 10.6+, utf8mb4, InnoDB, dedicated non-root user. `php artisan migrate --force`. Back up before each migration.
- **Apache:**
  - `public/` exposed as `/schoolfinder` (symlink, or Alias + `RewriteBase`).
  - `mod_rewrite`, `AllowOverride All`, `Authorization` header passed through.
  - HTTPS.
- **Scheduler:** `* * * * * cd <app> && php artisan schedule:run`.
- **Mail:** SMTP from the hosting provider (credentials on the server only).
- **Queue:** `sync`, no worker.
- **Cache:** `database` (or `file`).
- **Storage:** writable `storage/` and `bootstrap/cache/`; `php artisan storage:link`.
- **ClamAV:** clamd reachable at `SF_CLAMAV_HOST`, signatures updated. **Hosting decision required**; without it documents stay locked.
- **Assets:** `npm ci && npm run build`.
- **First admin:** `php artisan app:bootstrap`.
- **Caches:** `php artisan optimize`.

## 7. Rollback

- **Code:** revert the Phase 0 commits (`git revert f28223a efc9dff 6cdf7ed 0f711fe 138ce2e 23ec9ec c4fface b7d5b7a 6d0b7c0`), or restore the previous release. All changes are additive or one-line edits.
- **Database:** `php artisan migrate:rollback --step=1` drops `cache`/`cache_locks` only while that migration is the last batch. Otherwise restore the pre-deploy backup. Then switch `CACHE_STORE=file` if the code without the migration is restored.
- **Behaviour:**
  - DEP-07: users verified through invitations keep `email_verified_at`; revert only the code line if needed.
  - DEP-09: reverting re-enables demo seeding in production; do not.
- **Deploy-level:** `php artisan down`, restore code, build and DB backup, `optimize:clear && optimize`, `php artisan up`.

## 8. Remaining Risks

- **SEC-01 is still open**, so the application is not production-ready until Phase 1.
- **ClamAV hosting is undecided.** If no clamd is available, document upload works but documents can never be opened.
- **SMTP credentials and `SF_PUBLIC_HOST`** must be provided at deployment; campaign landing links use a placeholder host until then.
- **Device log contains reset tokens.** The device's `storage/logs/laravel.log` (12 MB) holds password-reset URLs from the `log` mailer (DEP-06 evidence). Delete or rotate it; never copy it to the server.
- **Admin-created members cannot use the API** until a verification decision is made (§4).
- **The lock `content-hash` was computed offline.** Run `composer validate` on a networked machine once; it reports valid here.
- **Stale config after deploy.** opcache can serve the old config for up to `revalidate_freq` seconds after `config:cache`; reload PHP-FPM when timestamps are not validated.
- **Two vacuous tests** (`subject_id`) give false confidence on SQLite.

## 9. Go / No-Go

**READY FOR PHASE 1** — all Phase 0 issues are fixed and verified. The application is **not** yet ready for production; SEC-01 and the other Phase 1 items remain.

### What to run on the local (WAMP) machine after syncing

```
composer install            # or: composer dump-autoload (lock unchanged apart from ext-intl)
php artisan migrate         # adds cache + cache_locks (fixes the login 500 with CACHE_STORE=database)
npm run build
php artisan optimize:clear
```

Optional, local `.env` only: `QUEUE_CONNECTION=sync`. The local `.env` was not modified.
