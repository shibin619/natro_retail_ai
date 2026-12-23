# Natro Retail AI (MVP foundation)

> First run: `cp .env.example .env`, then set `APP_SECRET` and `NATRO_MASTER_KEY`. `.env` is git-ignored; never commit real secrets.

Price-check layer that runs next to existing billing software. It never writes to the source system.

> **Status: written without being installed or run.** The build sandbox blocked Packagist, so Symfony
> was never installed. Only this was verified: PHP and JS syntax checks, and the framework-free lookup
> logic (`src/Lookup`, 6 tests) run standalone. Entities, controllers, security, migration and the PWA
> have **not** been executed. Expect small fixes on first `composer install` and run.

## Run it
```
composer install
php bin/console doctrine:migrations:migrate -n
php bin/console app:seed-demo owner@example.com
php -S 127.0.0.1:8000 -t public
```
Open http://127.0.0.1:8000/ , enter the owner email, read the code from `var/log/dev.log`
(dev only; other environments send email via `MAILER_DSN`). Set `NATRO_MASTER_KEY` first
(`php -r "echo base64_encode(random_bytes(32));"`) if you will store source credentials.
Production: set `DATABASE_URL` to MySQL. Tests: `vendor/bin/phpunit`.
Simulate a source outage with the demo source: `touch var/demo_source_down`.
Manager/owner screen: `/app/admin.html` (also linked as "Manage" in the app).

## Data sources (developer sets these; credentials never go through the web UI)
```
php bin/console app:source:set demo  demo
php bin/console app:source:set demo  excel                      # catalogue imported from Excel/CSV (Manage > Import)
php bin/console app:source:set demo  rest --url=https://host/api --secret=APIKEY
php bin/console app:source:set demo  sql  --url="mysql:host=10.0.0.5;dbname=shop;charset=utf8mb4" --secret=DBPASS \
    --config='{"user":"readonly","mapping":{"table":"items","barcode":"bc","name":"nm","sellingPrice":"price","mrp":"mrp","stock":"qty","updatedAt":"upd","activeFlag":"active"}}'
```
`sql` issues SELECT only, from a fixed template built out of the column names you map (no free SQL), on a
connection set to READ ONLY. Use a database account that only has SELECT.
Daily cron: `php bin/console app:purge-logs --voice-days=7` (clears voice transcripts, expired login codes).
Developer monitor: set `DEV_MONITOR_TOKEN`, then `GET /ops/monitor` with header `X-Dev-Token`.
Server-side voice (optional): set `VOICE_ENDPOINT` (https, OpenAI-compatible `/audio/transcriptions`),
and tenant setting `voiceProviderApproved=true`. Off by default; audio is never stored.

## What is in it
- Live source first (barcode 2s, text 3s, 5s overall incl. one retry), then saved data with a loud outdated warning and last-fetched time. Saved data is never labelled live.
- Search: exact > prefix > substring > fuzzy (grapheme-aware edit distance, so Tamil/Malayalam syllables count as one letter), owner-approved aliases pointing at barcodes, auto-pick only when clearly best, otherwise the user chooses.
- Email OTP login, device tokens (stored hashed), Owner/Manager/Staff (exactly one Owner), staff limited to 3 devices, revocable devices, OTP throttling.
- Tenant ID always comes from the authenticated user; out-of-scope objects return 404.
- Connectors: demo, excel (imported catalogue), rest, read-only sql.
- Import (CSV or XLSX): staging, column mapping you choose, formula/injection guard, barcode text kept, numeric-barcode warning, duplicate and different-product conflicts queued for a manager, idempotent re-upload, change journal with version-checked undo.
- Offline: catalogue in IndexedDB with a lease (default 72h, 12h-30d); offline answers are always labelled OFFLINE/outdated; revoked device wipes its copy on next sync; expired lease blocks offline answers.
- Manager screen: requests, notifications, 7-day report, import, name approval, people and devices.
- Notifications (in-app): new product request, source down (max 1/hour), import conflicts.
- Optional product photo (private storage, jpeg/png/webp, 2 MB), optional voice (browser or server provider).

## Proposed Natro Lookup API v1 (our contract, not an existing ERP API)
`GET /v1/products/by-barcode/{barcode}` -> product or 404; `GET /v1/products?q=&limit=` -> `{items:[...]}`;
product = `{barcode,name,aliases?,mrp?,sellingPrice?,unit?,stock?,asOf?}`. The old CodeIgniter ERP has no
token API, so an adapter that exposes this is needed. That is new work and needs your approval.

## Honest limits
- AI translation: there is no automatic translator. The review queue exists (staff/manager/`ai` origin suggestions
  wait for approval); something has to submit AI-origin suggestions, which needs a provider decision.
- Live text search through the `rest` source depends on that source's own search; approved aliases help it.
- Fuzzy search ranks up to 2000 saved products in memory (fine for one shop, not for huge catalogues).
- Branch scope: users and logs carry a branch id, but lookups are tenant-wide. Branch-specific prices/barcodes are future work.
- Barcode uniqueness is enforced per tenant on the saved catalogue; conflicts are queued rather than overwritten.
- iPhone Safari: no camera barcode API; use a Bluetooth scanner or typing. Server voice needs MediaRecorder (iOS 14.1+).
- Product photo files are validated and stored as-is (no GD re-encode in this build).
- No in-app email/SMS/push notifications, only the in-app list.

## Verification status
Run here: PHP/JS syntax for every file; 34 framework-free unit tests (lookup, search, import incl. real
openpyxl XLSX, SQL connector on SQLite, reports, aliases); the browser app and manager screen in headless
Chromium against a stand-in API that uses the real lookup/import classes. NOT run here: anything needing
Symfony/Doctrine (entities, controllers, security, migrations, rate limiter, mailer), MySQL, real camera,
microphone, iPhone Safari. Expect small fixes on first `composer install` and run.
