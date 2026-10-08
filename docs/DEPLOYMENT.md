# School Finder — Production Deployment Guide

Written in Repair Phase 0 (2026-10-07). Source of truth for the issues: `docs/PRE_DEPLOYMENT_AUDIT.md`.

| | |
|---|---|
| Web (dashboard) | `https://syntrix-eg.com/schoolfinder` — login: `/schoolfinder/login` |
| API (Flutter) | `https://syntrix-eg.com/schoolfinder/api/v1` |
| Deployment model | **Sub-path** `/schoolfinder` on `syntrix-eg.com`. Never deploy at the root domain. |
| Environment template | `.env.production.example` (no secrets) |

Environments: **LOCAL** = `.env.example` (WAMP / `php artisan serve`), **TEST** = `phpunit.xml` (in-memory SQLite, array mail/cache), **PRODUCTION** = `.env.production.example` filled on the server.

---

## 1. PHP version

PHP **8.2 or 8.3** (`composer.json`: `^8.2`; tested with 8.3.6). Laravel 12.

## 2. PHP extensions

Required: **intl** (mandatory: number formatting on about half the screens — without it they return 500), pdo_mysql, mbstring, openssl, ctype, fileinfo, filter, hash, iconv, json, session, tokenizer, xml, xmlwriter, dom, libxml, pcre.

Check on the server, after `composer install`:

```bash
php -m | grep -i intl
composer check-platform-reqs --lock
```

## 3. Composer

```bash
composer install --no-dev --optimize-autoloader --no-interaction
```

Do not run `composer update` on the server. The lock file is the contract.

## 4. Environment file

```bash
cp .env.production.example .env
php artisan key:generate --force    # once; never regenerate on a live system (breaks sessions/encrypted data)
```

Fill every value marked **REQUIRES DEPLOYMENT CONFIGURATION**: DB_*, MAIL_*, TRUSTED_PROXIES (only if there is a proxy), SF_CLAMAV_HOST, SF_PUBLIC_HOST. Keep `APP_ENV=production`, `APP_DEBUG=false`. Use a dedicated database user, never `root`. `.env` is git-ignored; never commit it and never copy the local `.env` to the server.

Variables intentionally left commented in the template (prices, attribution version, invitation TTL, support URL, external providers) are pending business decisions: leave them unset until decided. **`KEY=` (empty) is not the same as unset** for these.

`API_BASE_URL` is not read by Laravel. The Flutter build must point at `https://syntrix-eg.com/schoolfinder/api/v1`.

`config/app.php` fixes the timezone to **UTC**; `APP_TIMEZONE` is ignored. Scheduler times below are UTC.

## 5. APP_URL

`APP_URL=https://syntrix-eg.com/schoolfinder` — with `https` and the `/schoolfinder` prefix, no trailing slash. It is used for URLs generated outside a web request (console, scheduler, mail layout) and for stored media URLs. Inside web requests Laravel derives the base from the request, so the prefix comes from Apache.

## 6. Sub-path deployment

The web server must expose the project's `public/` directory **as `/schoolfinder`**. Two supported layouts:

**A. Symlink (simplest, shared hosting):** project outside the web root, e.g. `/home/<user>/apps/schoolfinder`, then

```bash
ln -s /home/<user>/apps/schoolfinder/public /home/<user>/public_html/schoolfinder
```

**B. Apache Alias (VirtualHost access):**

```apache
Alias /schoolfinder /var/www/schoolfinder/public
<Directory /var/www/schoolfinder/public>
    AllowOverride All
    Require all granted
</Directory>
```

With an Alias, uncomment `RewriteBase /schoolfinder/` in `public/.htaccess`.

Never place the whole project (with `.env`, `storage/`, `vendor/`) inside the web root.

Session cookies are scoped with `SESSION_PATH=/schoolfinder` and `SESSION_SECURE_COOKIE=true` (HTTPS only).

## 7. Migrations

```bash
php artisan migrate --force
```

`0001_01_01_000001_create_cache_table` (Phase 0) creates `cache` and `cache_locks` for `CACHE_STORE=database`. It skips tables that already exist, so it is safe on databases that ran earlier migrations. Never run `migrate:fresh` in production: it drops every table.

## 8. Cache

`CACHE_STORE=database` (default, uses the tables above) or `CACHE_STORE=file` (no tables). The cache backs login throttling, API rate limits and scheduler locks. If it is broken, login returns 500.

## 9. Storage permissions

The web-server user must be able to write `storage/` and `bootstrap/cache/`:

```bash
chmod -R ug+rwX storage bootstrap/cache
chown -R <php-user>:<web-group> storage bootstrap/cache   # where applicable
```

The directory placeholders (`storage/**/.gitignore`, `bootstrap/cache/.gitignore`) are under version control, so a clean checkout has the required directory tree. Runtime files (logs, sessions, compiled views, uploads) are git-ignored.

## 10. storage:link

```bash
php artisan storage:link
```

Required for organization media (logos, gallery) on the `public` disk. The link goes into `public/storage`, so it is also served under `/schoolfinder/storage/...`. Application documents stay on the private `local` disk.

## 11. Vite build

Build on the server (Node 20+), or build locally and upload `public/build/`:

```bash
npm ci
npm run build
```

`vite.config.js` uses a relative build base, so font `url()`s in the compiled CSS are relative (`./font.woff2`) and resolve under `/schoolfinder/build/assets/`. CSS and JS tags are generated by Laravel from the request or `APP_URL`. Leave `ASSET_URL` unset unless assets are served from another origin. Do not run `npm run dev` in production, and delete any `public/hot` file.

## 12. Apache rewrite

`public/.htaccess` (tracked) needs `mod_rewrite` and `AllowOverride All` (or the same rules in the vhost). It also forwards the `Authorization` header, which the API's Bearer tokens require. If API calls return 401 with a valid token, the host strips `Authorization`: keep the `.htaccess` rules, or add `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1` / `CGIPassAuth On`.

If TLS is terminated by a proxy, CDN or load balancer in front of Apache, set `TRUSTED_PROXIES` to that proxy's IPs only (`config/trustedproxy.php`). Leave it empty when Apache terminates TLS itself. Never trust arbitrary proxies.

## 13. Scheduler (cron)

One cron entry for the application user:

```cron
* * * * * cd /path/to/schoolfinder && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled tasks (UTC), checked with `php artisan schedule:list`:

| Task | When | Purpose |
|---|---|---|
| `seats:expire` | daily 03:15 | Release overdue seat holds (M05) |
| `ads:expire-campaigns` | daily 00:10 | End active or paused ad campaigns whose end date has passed (M07, audited) |

Both use `withoutOverlapping()`, which relies on the cache locks table.

## 14. Mail

The password reset (and e-mail verification) uses the default mailer, synchronously.

- Production: `MAIL_MAILER=smtp` with the hosting provider's SMTP host, port, username and password, and a `MAIL_FROM_ADDRESS` the account may send for.
- **Never `MAIL_MAILER=log` in production**: reset links would be written to `storage/logs`.
- Check after deploying: request a reset for your own admin address at `/schoolfinder/forgot-password`; the link must start with `https://syntrix-eg.com/schoolfinder/reset-password/`.
- Team invitations are **not** e-mailed: the admin copies the one-time link shown after inviting. Accepting an invitation marks the address verified (DEP-07).

## 15. Queue

`QUEUE_CONNECTION=sync`. Nothing in the app is queued today (no `ShouldQueue` jobs, mailables or notifications), so no worker and no `jobs` table is needed. If queued work is introduced later: create the jobs tables (`php artisan make:queue-table`, then migrate), switch to `database`, and run a supervised `php artisan queue:work --tries=3`.

## 16. ClamAV (application documents)

Uploaded application documents can be opened **only after ClamAV reports them clean** (fail-closed). This is deliberate and must not be bypassed.

- Install `clamav-daemon` (clamd) reachable over TCP, and set `SF_CLAMAV_HOST=host:port` (default `127.0.0.1:3310`) and `SF_CLAMAV_TIMEOUT`.
- Keep signatures updated (`freshclam`).
- The app streams the file to clamd (INSTREAM), so clamd does not need access to the app's disk.
- **Hosting decision required:** shared hosting usually has no clamd. Options: a VPS or host with clamd; a separate clamd server reachable over a private network; or accept that documents stay locked until scanning exists. There is no "skip scanning" switch, by design.
- Documents uploaded while clamd was unreachable stay `unavailable` (locked). There is no re-scan command yet: the file must be re-uploaded (see the Phase 0 report, Deferred).
- Check: `nc -z <host> 3310`, then upload a test PDF and confirm it can be opened. An EICAR test file must be rejected.

## 17. First organization / administrator (no demo data)

`php artisan db:seed` in production seeds **roles and permissions only**. `DemoDataSeeder` refuses to run when `APP_ENV=production`. Create the first organization and its super-admin explicitly, once:

```bash
php artisan app:bootstrap --org-name="…" --org-slug=… --admin-name="…" --admin-email=…
```

- The password is asked twice with hidden input. It is never a command-line option and is never printed.
- In production the command asks for confirmation (`--force` skips the prompt; the password is still typed).
- It refuses an existing organization slug or e-mail, so re-running it changes nothing.
- It runs only when invoked; nothing calls it automatically.
- Then sign in, add branches (Organization / Settings → Structure) and invite the team.

Never run `migrate:fresh --seed` against the production database.

## 18. Optimize caches

After every deploy (and after any `.env` change):

```bash
php artisan optimize        # config + routes + events + views cache
```

Use `php artisan optimize:clear` to undo. With `config:cache`, `env()` is not read at runtime: change `.env`, then re-run `optimize`. If PHP opcache has `validate_timestamps=0`, reload PHP-FPM or Apache after deploying.

## 19. Rollback

1. Put the app in maintenance mode: `php artisan down`.
2. Restore the previous code release (keep the last release directory or the git tag) and the matching `public/build/`.
3. Restore the database from the pre-deploy backup (`mysqldump` taken **before** `migrate`). Prefer this over `migrate:rollback`: a full rollback is known to fail at migration 0012 on MySQL (audit DB note). The Phase 0 cache migration alone can be rolled back with `php artisan migrate:rollback --step=1` only if it was the last batch.
4. `composer install --no-dev -o`, then `php artisan optimize:clear && php artisan optimize`.
5. `php artisan up`.

Always take a database backup and keep a copy of `.env` before each deploy.

## 20. Smoke tests after deploy

```bash
php artisan about --only=environment     # production, debug OFF, URL syntrix-eg.com/schoolfinder
php artisan migrate:status | tail -3     # nothing pending
php artisan schedule:list                # seats:expire + ads:expire-campaigns
composer check-platform-reqs --lock
curl -I https://syntrix-eg.com/schoolfinder/up                 # 200
curl -I https://syntrix-eg.com/schoolfinder/login              # 200, cookies path=/schoolfinder; secure
curl -s https://syntrix-eg.com/schoolfinder/api/v1/me -H 'Accept: application/json'   # 401 JSON envelope
```

In a browser:
- Sign in at `/schoolfinder/login`, open the dashboard and a few modules.
- In DevTools there must be no 404 for `/build/...` fonts and no request outside `/schoolfinder`.
- A wrong password shows a validation message, not a 500.
- Request a password reset for your own address (§14).
- From the Flutter app, log in via `POST /schoolfinder/api/v1/auth/login` with an invited member: it returns 201 with tokens (not 403 `email_unverified`).
- Upload and open a document (§16).

Watch `storage/logs/laravel-YYYY-MM-DD.log` (daily channel, `LOG_LEVEL=warning`).
