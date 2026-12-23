# Natro Retail AI: gap closure implementation plan

Dec 14, 2026 · @robinhood

## Status and how to read this plan

This is a plan only. No code has been written or changed for it, and none will be until you approve it.

The current project has 103 files and about 3,100 lines of PHP, in the working folder of this session. Every finding below comes from reading that source, not from running it. The Symfony layer (entities, controllers, security, migrations) has never been executed, because Packagist is blocked in this session. That affects every "Implemented correctly" claim, so I use it sparingly.

Each finding carries one classification:

| Label | Meaning |
| --- | --- |
| Correct | Implemented and matches the requirement, verified by a test that did run |
| Partial | Exists but incomplete |
| Incorrect | Exists but behaves wrongly or unsafely |
| Missing | Not built |
| External | Needs something outside this project, such as an ERP API |
| Confirm | Needs a business decision from you before building |

The confirmed decisions from your earlier baseline are kept as they are. Anything I propose that changes one is marked **Needs your approval** and is listed again in section 10.

## 1. Gap analysis against the existing source

Of your 16 improvement areas, none is fully closed. Branch isolation, strict response validation and configurable permissions are the three that are structurally wrong today, not just unfinished.

### A. Branch-aware architecture

| Item | What the code does today | Class |
| --- | --- | --- |
| Product identity | `ProductSnapshot` is unique on (tenant, barcode). It has no branch and no source product id | Incorrect |
| Product snapshots and prices | One price per product per tenant. The same barcode from two branches would overwrite each other | Incorrect |
| Live lookup request | `ConnectorInterface::findByBarcode(barcode, timeout)` takes no branch | Missing |
| Product images | Unique on (tenant, barcode); no branch | Partial |
| Aliases | Tenant-wide only. Fine for names, but no branch option | Partial |
| Product requests, search logs | Store the branch of the user who made them, but no list or report filters by branch | Partial |
| Reports | Tenant-wide totals only | Missing |
| Offline catalogue | `/api/catalogue` returns every saved product of the tenant to any device | Incorrect |
| User branch permissions | `User` has one nullable `branchId`. Staff are not restricted by it anywhere in the backend. Managers cannot hold several branches | Missing |
| New users | `UserController::add` gives a new user the creator's branch silently | Incorrect |
| Owner sees per-branch prices | No branch dimension exists to show | Missing |
| Cross-branch tests | None | Missing |

The ERP itself does not store prices per branch. `products.selling_price` and `mrp` are global columns; only `stock` is per branch. See section 5: with the current ERP, two branches would show the same price. That needs your decision (question Q2).

### B. Real ERP integration

| Item | What exists | Class |
| --- | --- | --- |
| Token-based ERP API | None found in the ERP source. Its product endpoints (`products/search`, `products/barcode/lookup`) need a logged-in browser session | External |
| `RestApiConnector` | Calls a contract I proposed (`/v1/products/...`). Nothing implements it on the ERP side | External |
| `SqlConnector` | A generic read-only SELECT connector. If pointed at ERP tables it would bypass the approved-API rule | Confirm |
| Contract document | Only a short paragraph in the README | Missing |

### C. Strict response validation

| Item | What the code does today | Class |
| --- | --- | --- |
| Validation layer | None. `RestApiConnector::map` casts a missing name or barcode to an empty string and accepts it | Missing |
| Money values | Any string is accepted as a price; negatives and non-numbers are not rejected | Incorrect |
| Branch and source identity in a response | Not checked | Missing |
| Missing essential field | Result is saved and shown. The requirement is to reject it and ask to retry | Incorrect |
| Missing optional field | Shown as unknown. Stock null is shown as "unknown" correctly | Correct |
| Saved snapshots | `LookupService` saves whatever a connector returned, so one bad response can poison the saved copy | Incorrect |

### D. Roles and permissions

| Item | What the code does today | Class |
| --- | --- | --- |
| Owner, Manager, Staff | Three fixed roles with a hierarchy; exactly one Owner by rule | Partial |
| Owner-configurable permissions | None. Rights are fixed in `#[IsGranted]` attributes | Missing |
| Field-level control | Every signed-in user sees price, MRP, stock, barcode. No field filtering in `LookupController` | Missing |
| Backend enforcement | Present for role level (22 checks), absent for branch and field level | Partial |

### E. Product creation and synchronisation

| Item | What the code does today | Class |
| --- | --- | --- |
| Create products | Not built. Staff can only file a request | Missing |
| Per-connector on/off switch, source product ids, multiple barcodes | Not built. The ERP supports one barcode per product, so multiple barcodes is source-limited | Missing |
| Background jobs, retries, idempotency, conflict handling, sync status | No queue exists (no Messenger). Imports run inside the web request | Missing |
| Required ERP fields | The ERP `save` requires name, unit, cost price, selling price, MRP and GST rate, and a unique SKU. We hold none of unit id, cost price or GST rate | External |

### F. Product request workflow

| Item | What the code does today | Class |
| --- | --- | --- |
| Staff submit; captures text, barcode, branch, user, time | Done, except the searched text is only kept if the user keeps it in the name field | Partial |
| Owner notified | Notification goes to audience Manager; the Owner sees it only through the role hierarchy | Partial |
| Approve, reject, complete | Statuses are open, done, rejected. There is no approved state | Partial |
| Status history, every change recorded | Only the latest status is stored. Changes are not audited | Missing |
| Staff view own request status | API supports it; no screen in the PWA | Missing |

### G. Authentication and device security

| Item | What the code does today | Class |
| --- | --- | --- |
| Email OTP, 10-minute expiry, 5 attempts | Built as specified | Partial (never run) |
| Resend and request limits | 5 requests per 15 minutes per email and IP; verify limited to 10 | Partial |
| Device token | Random token, stored as a hash, 30-day fixed expiry | Partial |
| Inactivity timeout | `lastSeenAt` is recorded but never checked | Missing |
| Device registration and binding | Only a label; the token is the whole credential | Partial |
| Suspicious login notification | Not built | Missing |
| Account disable | Disables user and revokes devices | Correct (logic) |
| Account recovery | OTP to the registered email is the only path | Confirm |
| Password plus OTP | Not built, as you instructed me not to change the login without approval | Confirm |

### H. Offline

| Item | What the code does today | Class |
| --- | --- | --- |
| IndexedDB catalogue, lease, expiry block, wipe on logout or 401 | Built and browser-tested | Correct |
| Lease as device security | The lease date sits in browser storage the user can edit (my test did exactly that). It is a convenience, not a security control | Incorrect if relied on |
| Only Owner-authorised devices | Any signed-in device can sync the catalogue | Missing |
| Branch-specific snapshots | Tenant-wide | Incorrect |
| Queue offline searches and upload later | Offline searches are not recorded at all | Missing |
| Clear data on tenant switch | Not handled | Missing |

### I. Search, barcode and matching

| Item | What the code does today | Class |
| --- | --- | --- |
| Exact, alias, prefix, substring, fuzzy ranking | Built and tested; approved aliases rank as exact | Correct |
| Alphanumeric Code 128 | The app treats only all-digit input of 6 or more characters as a barcode. An alphanumeric scan is sent as a text search | Incorrect |
| Leading zeros | Kept as text everywhere; tested | Correct |
| Scanner prefix and suffix, event-level debounce | Not built | Missing |
| Camera scanning | Works only where `BarcodeDetector` exists. No fallback for iPhone and iPad | Partial |
| Pack sizes and variants | Handled only by name text. No structured pack field, so auto-select relies on score and margin | Partial |
| Similar product suggestions | The shortlist when several match | Correct |

### J. AI, translation and voice

| Item | What the code does today | Class |
| --- | --- | --- |
| Unclear speech not auto-accepted | The transcript is looked up immediately, with no confirmation | Incorrect |
| Provider abstraction | Speech-to-text only; one provider, no primary or secondary, no policy | Partial |
| Translation, alias suggestion, matching, text-to-speech providers | Not built | Missing |
| Owner approval of an external provider | A tenant flag exists but nothing lets the Owner set it | Partial |
| No audio retention; transcript retention | Audio never stored; the purge command uses one global number, not per tenant | Partial |
| Voice failure offers text or barcode | The message says to type instead | Correct |
| Deterministic barcode and text lookup without AI | Yes | Correct |

### K. Product images

| Item | What the code does today | Class |
| --- | --- | --- |
| Content validation, 2 MB limit, random file name, private storage | Built (MIME check plus `getimagesize`) | Partial (never run) |
| Resize, compress, thumbnails | Not built. The PHP `gd` extension is not installed in this environment | Missing |
| Upload and replacement history | Replacement deletes the old file with no record | Missing |
| Branch-aware mapping | Tenant and barcode only | Incorrect |
| Upload screen, placeholder when no image | No upload screen exists. No placeholder is drawn | Missing |

### L. Notifications and reports

| Item | What the code does today | Class |
| --- | --- | --- |
| Per-user read state | One `readAt` per notification, so when one manager reads it, it is read for everyone | Incorrect |
| Notification centre, unread count | List and unread count exist. No categories setting, no links to the related item | Partial |
| Owner-configurable categories, browser or mobile push | Not built | Missing |
| Search activity, found or not found, live or saved counts, top lists | Built in `ReportBuilder`, tested | Correct |
| Product request, branch, staff and demand-trend reports | Not built | Missing |
| Date range, branch and user filters | Only "last N days" | Partial |
| CSV and XLSX export | Not built | Missing |
| Log the product and price actually shown | `SearchLog` stores query, mode, status and counts only | Missing |

### M. Queue, operations, monitoring

| Item | What the code does today | Class |
| --- | --- | --- |
| Queue and worker, retries, failed jobs | None | Missing |
| Developer monitor | `/ops/monitor` returns per-tenant counts behind a token. It is separate from the owner screen, as required | Partial |
| Health of queue, source API, AI provider, storage, CPU, memory, backups | Only database reachability and counts | Missing |
| Application error tracking | Not built | Missing |

### N. Security and data protection

| Item | What the code does today | Class |
| --- | --- | --- |
| Tenant isolation | Every query filters by the signed-in user's tenant; 404 for others. Covered by one unit test only | Partial |
| Secrets in the source archive | `.env` is in the zip and not ignored by `.gitignore` (only `.env.local` is). It holds placeholders only, but there is no `.env.example` | Incorrect |
| Source credential encryption | libsodium, one master key. No key id, so rotation and re-wrapping are not possible | Partial |
| HTTPS and security headers | Not enforced or set | Missing |
| Rate limiting | OTP and voice only. Lookup, import and uploads are not limited | Partial |
| Audit log | Records login, OTP request, user add or disable, import applied. Not request status changes, permission changes or product changes | Partial |
| Data retention | Voice transcripts and expired OTPs only | Partial |
| Backups, restore procedure | None | Missing |
| SQL injection | Doctrine parameters; `SqlConnector` uses a fixed template and passed injection tests | Correct |

### O. Database and migrations

| Item | What the code does today | Class |
| --- | --- | --- |
| Referential integrity | No foreign keys. Tenant, branch and user ids are plain integers | Missing |
| Barcode scope | Unique per tenant on `product_snapshot`. Alias and image barcodes use the database default collation, which is case-insensitive in MySQL, unlike the binary collation on snapshots | Incorrect |
| Money | `DECIMAL(14,4)`, never floats | Correct |
| Timestamps | Stored as app-time `datetime`; no single UTC rule | Partial |
| Migrations | Two forward migrations. Never run on MySQL | Partial |

### P. Frontend

| Item | What the code does today | Class |
| --- | --- | --- |
| Staff screen: scan, voice, text, result, not-found request | Built | Correct (browser-tested) |
| Recent searches, request history | Not built | Missing |
| Manager screens: requests, report, alias review, notifications, people, devices | Built as one admin page | Partial |
| Owner: global dashboard, branch-wise prices, permissions, source status, device management | Not built | Missing |
| Tamil, Malayalam, English interface | English only | Missing |

### Q. Tests

There are 34 unit tests and 45 browser checks, all passing, all on code that does not need Symfony. There are no tests for tenant or branch isolation at API level, role permissions, device revocation on the backend, product creation, sync retries, notification visibility, report filters or image upload. None of the Symfony layer has been run.

## 2. Requirement-to-file mapping

Paths are relative to the project root. "Change" means an existing file is modified; "New" means a file is added. Existing, working files are kept.

| Requirement | Change | New |
| --- | --- | --- |
| A. Branch-aware model | `Entity/ProductSnapshot`, `ProductImage`, `AliasSuggestion`, `User`, `SearchLog`, `ProductRequest`; `Lookup/ConnectorInterface`, `LookupService`, `SnapshotStoreInterface`, `LookupResult`; `Service/DoctrineSnapshotStore`; `Controller/LookupController`, `CatalogueController`, `ReportController`, `ProductRequestController`, `UserController`; `Connector/*` | `Security/AccessContext`, `Security/BranchScope`, `Entity/UserBranch`, `Entity/BranchProductOffer`, `Entity/SourceProduct`, migration |
| B. ERP API and contract | `Connector/RestApiConnector`, `ConnectorFactory`, `SqlConnector` (gate), `Entity/SourceConfig`, `Command/SourceSetCommand` | `Connector/NatroErpConnector`, `docs/erp-api-contract.md`, `docs/erp-adapter-work.md` |
| C. Response validation | `Lookup/LookupService`, `ProductData`, `Connector/*`, `Import/ImportProcessor` | `Lookup/ProductResponseValidator`, `Lookup/ValidationResult`, `Lookup/RejectedResponseException` |
| D. Permissions | `Entity/User`, all controllers' `#[IsGranted]`, `security.yaml`, `Controller/LookupController`, `UserController` | `Security/Permission`, `Security/PermissionResolver`, `Security/ProductViewProjector`, `Entity/UserPermission`, `Controller/PermissionController` |
| 4. Product creation and sync | `Entity/SourceConfig`, `Service/ImportService` | `Entity/ProductDraft`, `Entity/SyncJob`, `Entity/ProductHistory`, `Message/CreateSourceProduct`, `MessageHandler/*`, `Service/ProductCreationService`, `Controller/ProductController`, `config/packages/messenger.yaml` |
| 5. Request workflow | `Entity/ProductRequest`, `Controller/ProductRequestController`, `public/app/app.js`, `admin.js` | `Entity/ProductRequestEvent`, request-history screen |
| 6. Authentication and devices | `Service/AuthService`, `Security/DeviceTokenAuthenticator`, `Entity/Device`, `Controller/AuthController` | `Service/SessionPolicy`, `Entity/LoginEvent`, suspicious-login notice |
| 7. Offline | `Controller/CatalogueController`, `public/app/app.js`, `sw.js`, `match.js`, `Entity/Device` | `Security/LeaseSigner`, `Controller/SearchSyncController`, `Entity/OfflineSearch` |
| 8. Search and scanning | `public/app/app.js` (barcode detection, scanner settings), `Lookup/SearchRanker` | `public/app/scanner.js`, `Entity/ScannerProfile` |
| 9. AI and voice | `Service/ProviderVoiceTranscriber`, `Controller/VoiceController`, `public/app/app.js` | `Ai/ProviderRegistry`, `Ai/ProviderPolicy`, `Ai/SpeechProviderInterface`, `TranslationProviderInterface`, `Entity/AiProviderConfig` |
| 10. Images | `Controller/ProductImageController`, `Entity/ProductImage` | `Service/ImageProcessor`, `Entity/ProductImageEvent`, upload screen |
| 11. Notifications and reports | `Entity/Notification`, `Service/NotificationService`, `Controller/NotificationController`, `ReportController`, `Report/ReportBuilder`, `Entity/SearchLog` | `Entity/NotificationReceipt`, `Entity/NotificationPreference`, `Controller/ReportExportController`, `Service/PushService` |
| 12. Queue and monitoring | `Controller/DevMonitorController` | `Service/HealthChecker`, `Entity/FailedJob` view, `Command/HealthCheckCommand`, backup status check |
| 13. Security | `.gitignore`, `.env`, `Crypto/SecretBox`, `config/packages/*`, `Entity/AuditLog` | `.env.example`, `Crypto/KeyRing`, `Command/RotateKeyCommand`, `EventSubscriber/SecurityHeaders`, `docs/backup-restore.md` |
| 14. Database | `Entity/*` (foreign keys, collations) | forward migrations only, `docs/migration-plan.md` |
| 15. Frontend | `public/app/index.html`, `app.js`, `admin.html`, `admin.js`, `styles.css` | `public/app/owner.html`, `owner.js`, `i18n/en.json`, `ta.json`, `ml.json` |
| 16. Tests | `tests/Unit/*` | `tests/Integration/*`, `tests/Api/*`, `tests/e2e/*`, MySQL migration test script |

## 3. Critical architecture corrections

The modular monolith, connector abstraction and Symfony stack stay. Eight corrections are needed inside it. Items marked **Needs your approval** change something already built or decided.

| # | Correction | Why it is needed | Approval |
| --- | --- | --- | --- |
| 1 | **Split product identity from branch offer.** A `SourceProduct` row (tenant, source system, source product id, barcode, name, unit) holds identity, which only the source can establish. A `BranchProductOffer` row (branch, product, selling price, MRP, stock, source update time, fetched time) holds what differs by branch | Today one row mixes both, so two branches overwrite each other. This also means we never assume two branch products are the same unless the source id says so | Needs your approval |
| 2 | **One access context for every request.** `AccessContext` is built from the signed-in user: tenant, allowed branch ids, permission set. Every repository and connector call takes it. A branch id from the client is only a selection, checked against the allowed set | Isolation today lives in each controller by hand. One missed filter leaks data | No |
| 3 | **Validate before show or save.** `ProductResponseValidator` sits between connector and `LookupService`. It returns a validated product, or a rejection with reasons. Rejected means retry message, nothing saved | Today a bad response is displayed and saved | No |
| 4 | **Permissions as data.** Permission keys, role templates, per-user overrides set by the Owner, and a `ProductViewProjector` that removes fields from the response server-side | Fixed role checks cannot express "staff may see price but not stock" | Needs your approval |
| 5 | **Gate direct SQL sources.** `SqlConnector` stays but needs an explicit per-source approval flag, and is refused for the ERP source type by default | Prevents bypassing the approved ERP API | No |
| 6 | **A queue for slow or retried work.** Symfony Messenger with the database transport: imports, product creation sync, push notifications, health checks. Every message has an idempotency key | Sync needs retries and visible failures; imports currently block a web request | No |
| 7 | **Signed offline lease, honestly scoped.** The server signs the lease (ECDSA P-256, checked in the browser with WebCrypto) and marks which devices the Owner has authorised. The catalogue copy is limited to the device's branch and to fields that device may see | A browser cannot protect stored data from its user. Signing stops lease tampering; limiting the data and revoking on reconnect limit the damage | Needs your approval |
| 8 | **Per-user notification receipts, and a log of what was shown.** A `NotificationReceipt` per user; `SearchLog` gains the product and price actually displayed | One shared read flag is wrong, and reports need the displayed price | No |

What I will not change: the live-first, saved-fallback rule; the rule that nothing is written to the ERP except through an approved API; encrypted credentials; the import and search logic that already has passing tests.

## 4. Database schema and migration changes

The two existing migrations (`Version20261211000000`, `Version20261212000000`) are not edited. They have never run against a real database, but they may be deployed by the time this is approved, so every change below is a new forward migration. No destructive step runs without your approval.

| Migration | Adds or changes | Data handling |
| --- | --- | --- |
| 1. Branch foundation | `user_branch` (user, branch, role scope); `branch` gets a `source_branch_ref` for the ERP branch id; `source_product` and `branch_product_offer` | Existing `product_snapshot` rows are copied into the new tables under the tenant's single default branch. The old table is kept until you approve its removal |
| 2. Branch columns | `branch_id` on `product_image`, `alias_suggestion` (nullable = all branches), `notification`, `import_job`; `shown_product`, `shown_price`, `shown_branch_id` on `search_log` | Existing rows get the default branch id |
| 3. Permissions | `permission_grant` (user, permission key, branch scope); role templates held in code | Seeded from today's role rules so behaviour does not change on deploy |
| 4. Requests and history | `product_request_event` (request, actor, from, to, time, note); status `approved` added | Existing statuses copied as one event each |
| 5. Products and sync | `product_draft`, `product_history`, `sync_job` (idempotency key unique per tenant), source product id columns | New tables only |
| 6. Notifications | `notification_receipt` (notification, user, read time), `notification_preference` (tenant, category, enabled), `push_subscription` | Existing `read_at` values become receipts for the Owner |
| 7. Devices and offline | `device.offline_authorised`, `device.last_active_at` use, `device.public_key`, `offline_search` (device, client id unique, queued time, received time), `login_event` | New columns nullable with safe defaults |
| 8. Integrity | Foreign keys for tenant, branch, user and device ids; `ascii_bin` collation on every barcode column; UTC enforced for datetime columns | Added after a data check. Any orphan row is reported, never deleted |
| 9. Queue | Messenger `messenger_messages` and `failed_job` view | New |
| 10. Images and AI | `product_image_event`, `ai_provider_config` (tenant, role, provider, policy) | New |

Rules that apply to all of them:

- Barcode uniqueness becomes (tenant, source system, barcode) for identity and (tenant, branch, barcode) only if you confirm branch-specific barcodes (question Q4).
- Money stays `DECIMAL`. ERP money is `DECIMAL(12,2)`; ours stays wider and never rounds on save.
- Each migration has a down step that only drops what it added.
- A clean-database MySQL run and a dump-restore run are part of the test plan (section 8).

## 5. ERP API integration contract

The Natro Retail ERP has no token-based product API today, so the integration needs a small new read-only API in the ERP. That is a change to the ERP, so it needs your separate approval. Until then the only approved sources are the Excel/CSV import and the demo source.

### What the ERP source confirms

- Product search and barcode lookup exist only as browser-session endpoints: `products/search` (uses the logged-in user's `branch_id`) and `products/barcode/lookup`. Neither uses a token.
- The `products` table has one nullable, unique `barcode` per product, plus a unique `sku`. It has no multi-barcode table.
- `selling_price`, `mrp`, `cost_price` and `wholesale_price` are single columns on `products`. They are the same for every branch.
- Stock is per branch in the `stock` table, which the ERP documents as a cache. The ledger is the truth and is written only by the ERP's stock module.
- Unit comes from `units.short_name`; `units.allow_decimal` says whether fractional quantity is allowed.
- `is_active` and `is_deleted` mark inactive products. `updated_at` exists, but I have not verified that every price change updates it.
- Product `save` requires name, unit, cost price, selling price, MRP and GST rate.
- Multi-branch is switched off in the checked build's `edition` config.

Nothing here is a guess about fields. Anything not listed above is unknown and is in section 10.

### Proposed contract (new ERP adapter, version 1)

| Topic | Proposal |
| --- | --- |
| Base path and version | `/api/v1/...`. A breaking change becomes `/api/v2`. `v1` is supported for at least 12 months after `v2` |
| Authentication | Bearer token per tenant, created by the ERP admin, stored hashed in the ERP, scoped `products:read` (and `products:write` only when creation is approved). HTTPS only |
| Authorisation | Each token is bound to a list of ERP branch ids. A request for any other branch returns 403 |
| Branch identification | Every request carries `branch` (the ERP branch id). Our `branch.source_branch_ref` stores it. `GET /branches` lists the ids the token may use |
| Barcode lookup | `GET /products/by-barcode/{barcode}?branch={id}` returns one product or 404 |
| Text search | `GET /products?q=&branch=&limit=` returns up to 20 candidates; ranking stays on our side |
| Product identity | `sourceProductId` = `products.id`, plus `sku`. Our identity is (source, sourceProductId), never barcode alone |
| Response fields | `sourceProductId`, `sku`, `barcode`, `name`, `sellingPrice`, `mrp`, `unit`, `allowDecimal`, `stock` (branch, nullable), `isActive`, `updatedAt` (UTC). Money as decimal strings with 2 places |
| Source update time | `updatedAt` must change on any price, name or status change. The ERP must confirm it does, or add a dedicated field (question Q6) |
| Pack information | Not a structured field in the ERP. The pack size stays in the product name unless the ERP adds one |
| Errors | JSON `{ "error": { "code", "message" } }` with 400, 401, 403, 404, 422, 429, 503. A 5xx or timeout is treated as source unavailable and triggers the saved fallback |
| Timeouts | Barcode 2 s, text 3 s, 5 s overall with one retry, as already built |
| Rate limit | 30 requests per second per token, returned with `Retry-After` on 429 |
| Creation (optional, off by default) | `POST /products` with an `Idempotency-Key` header. Needs the ERP's required fields, which we do not hold today (unit id, cost price, GST rate, SKU rule) |

### Adapter work required in the ERP

1. A new read-only `api` module with token authentication and the endpoints above.
2. A branch-list endpoint.
3. Confirmation that `updated_at` changes on price edits, or a new timestamp.
4. Per-branch prices, if branches must differ. The ERP has none today, so with the current ERP the Owner would see the same price for every branch.
5. A creation endpoint with the ERP's required fields and duplicate checks, only if product creation is approved.

If you do not approve ERP changes, the fallback is the Excel/CSV import, which is already built. Direct SQL reads of ERP tables stay disabled unless you approve them explicitly.

## 6. Security improvements

The first item is immediate and independent of the phases: the source archive must stop carrying `.env`.

| Area | Improvement | Phase |
| --- | --- | --- |
| Secrets in the archive | Add `.env` to `.gitignore`, ship `.env.example` with placeholders only, and build archives with `git archive` so ignored files cannot slip in | 9 (do first) |
| Tenant and branch isolation | `AccessContext` on every query (section 3). Cross-tenant and cross-branch attempts return 404 and are audit-logged. Tests cover every endpoint | 1 |
| API authorisation | Permission checks in services, not only controller attributes, so a future controller cannot skip them | 3 |
| Field-level responses | The server removes fields a user may not see. The client never receives them | 3 |
| Device tokens | Inactivity timeout from `lastSeenAt`, absolute expiry, revocation on role or branch change, token rotation on each OTP login | 5 |
| OTP | Keep 10-minute expiry and 5 attempts. Add a per-email resend cooldown and a daily cap, constant-time comparison (already used), and a new code invalidates the old one | 5 |
| Suspicious login | A notification to the Owner when a login comes from a new device or country, or after several failed codes | 5 |
| Offline lease | Server-signed, checked in the browser, branch-scoped, minimum fields, revoked on reconnect. Not treated as device security | 6 |
| Credential encryption | `KeyRing` with key ids so old data stays readable during rotation, and a rotate command that re-wraps every credential. Master key escrow stays outside the database | 9 |
| AI providers | Owner approval recorded with date and user; only the audio or text needed is sent; no credentials or database access reach any provider; provider calls logged without content | 7 |
| HTTPS and headers | Redirect to HTTPS in production, HSTS, `X-Content-Type-Options`, `Referrer-Policy`, and a Content Security Policy for the PWA | 9 |
| Rate limits | Add limits to lookup, import, upload and report export, per user and per tenant | 9 |
| Uploads | Re-encode images (strips embedded data), reject corrupt files, cap dimensions, keep files outside the web root | 8 |
| SQL sources | Per-source approval flag, read-only session, SELECT-only template (already built), no ERP source type allowed | 2 |
| Audit log | Add request status changes, permission changes, device authorisation, product creation, sync results, provider approval. Append-only, with a retention rule | 3 to 8 |
| Logs | Never write OTP codes, tokens, keys or transcripts outside the developer-only dev environment; add a test that scans log output | 9 |
| Backups | Daily encrypted database backup, a stored restore procedure, and a monthly test restore. Backup status shown on the developer monitor | 9 |
| Data retention | Per-tenant retention settings for transcripts, search logs and notifications, applied by the purge command | 9 |

## 7. Implementation phases

I follow your suggested order of ten phases and add one before it: Phase 0 proves the existing code on a real Symfony and MySQL stack before anything is changed.

*Diagram: Eleven phases, each closed by a gate (implementation phases 0 to 10, one gate each)*

A gate must be true before the next phase starts. Highlighted: added by me, needs your approval.\
0 Prove the base · Install, run and fix what exists\
Migrations run on MySQL; existing tests pass\
1 Branch model · Isolation by branch, in the backend\
Cross-branch access tests pass\
2 ERP adapter and validation · Real contract, strict response checks\
You approve the ERP contract and adapter work\
3 Permissions · Owner-set rights, field-level output\
Permission matrix tests pass\
4 Requests, creation, sync · Workflow, queue, retries, history\
Retries and duplicates proven harmless\
5 Login and devices · Sessions, timeouts, alerts\
You confirm the login policy\
6 Offline · Signed lease, branch copy, queue\
Revoked or expired devices lose offline access\
7 AI, voice, translation · Provider policy, confirm step\
You approve each AI provider\
8 Images, alerts, reports · Receipts, filters, CSV and XLSX\
Per-user read state and exports tested\
9 Operations and hardening · Monitoring, backups, key rotation\
A backup restores on a clean server\
10 Full testing and release · Every test run and reported\
Unrun tests listed; you sign off the release

Each phase ends with a report: what changed, files modified and added, migrations, tests run and their results, and what remains. I do not start the next phase until you say so.

**Where this differs from your suggested order**

- **Phase 0 is new.** Nothing in the Symfony layer has run. Building branch rules on top of unproven code would hide errors. It needs `repo.packagist.org` allowed in this session.
- **Phase 2 depends on the ERP.** I can build the validator, the contract and a test double without the ERP. Switching on the real adapter waits for the ERP work in section 5.
- **Phase 9's first item is done early.** Removing `.env` from the archive takes minutes and does not wait for Phase 9.
- **Phase 5 stops at a gate.** I will not change the OTP-only login without your confirmation of the policy.

## 8. Testing plan

A feature is reported complete only with a passing test that ran. Anything that could not run is listed by name in the phase report.

### Test layers

| Layer | Tool | Runs where | Blocked today by |
| --- | --- | --- | --- |
| Pure logic (lookup, validator, ranking, import, reports) | PHPUnit unit tests | This session | Nothing. 34 tests exist |
| Symfony container and routing | `lint:container`, `debug:router`, `lint:yaml` | This session | Packagist |
| Doctrine mapping against migrations | `doctrine:schema:validate`, `migrations:diff` must be empty | This session with SQLite; MySQL for the real check | Packagist; MySQL server not installed here |
| Clean MySQL migration | Run all migrations on an empty MySQL 8, then roll back | MySQL 8 container or your server | No MySQL in this session. May need to run on your side |
| API integration | Symfony `WebTestCase` with real auth tokens | This session | Packagist |
| Browser | Playwright against the real Symfony server | This session | Packagist |
| Real ERP | Contract tests against the ERP adapter or a recorded test double | Your ERP | The ERP adapter does not exist |
| Devices | iPhone Safari, Android Chrome, Windows, scanners, camera, microphone | Your hardware | Cannot run in this session |

### Cases required by your instructions

| Area | Cases |
| --- | --- |
| Tenant isolation | Every endpoint, with a token from another tenant, returns 404 and writes an audit entry |
| Branch isolation | Staff reads another branch's product, offer, image, request, report, offline catalogue and log: all refused. Manager with two branches sees exactly those two. Owner sees all and separate prices |
| Different branch prices | The same source product with two branch offers shows two prices and never merges |
| Role permissions | A matrix of every permission against Owner, Manager, Staff and an overridden user, on every endpoint |
| Field-level output | Staff without the stock permission never receive the stock field in the raw JSON |
| Response validation | Missing name, empty barcode, wrong branch, negative or non-numeric price, wrong structure, wrong source: each rejected, none saved. Missing optional fields shown as missing |
| Barcode matching | Exact, leading zeros, alphanumeric Code 128, case rules, multiple barcodes where the source supports them |
| Duplicate conflicts | Same barcode, different product: queued, never overwritten |
| Live, timeout, retry, fallback | Success; timeout; one retry; fallback labelled outdated with fetch time; never labelled live |
| Offline | Expiry blocks; signature tampering is detected; revoked device loses access on reconnect; queued searches upload once with idempotency; no ERP write from offline |
| Device revocation | Token refused immediately after revoke, on lookup, catalogue and upload |
| Product creation | Disabled connector refuses; duplicate refused; idempotent repeat; ERP rejection surfaced; no silent overwrite |
| Sync retries | Failure retries with back-off, ends in a visible failed state, never loops forever |
| Notifications | Audience rules; independent read state per user; push failure keeps the in-app item |
| Report filtering | Date, branch and user filters; no data from unauthorised branches; export matches the screen |
| Image upload | Valid, corrupt, oversized, wrong type, fake extension; thumbnails created; filename never trusted |
| SQL connector | Read-only session, injection strings inert, refused for ERP source type |
| Authentication | OTP expiry, attempt limit, resend cooldown, inactivity timeout, disabled account |
| Secrets | A test fails if `.env` or any key appears in the built archive or in log output |

## 9. Deployment and migration plan

No environment has been deployed yet, so the first deployment is a clean install. The steps below also cover upgrading a database that already holds customer data, as you require.

### Release order for every deployment

1. Take a database backup and confirm it restores on a scratch server.
2. Put the app in maintenance mode for the migration window. A branch-model migration copies rows, so it is not done under live traffic.
3. Run `doctrine:migrations:migrate` forward. Never edit an applied migration.
4. Run the data checks: orphan rows, duplicate barcodes per scope, rows with no branch. Any finding stops the release and is reported, not auto-fixed.
5. Start the queue worker and confirm the queue is empty and healthy.
6. Run the smoke test: log in, barcode lookup, text lookup, offline sync, request submit.
7. Leave maintenance mode. Watch the developer monitor for an hour.

### Environment

| Item | Plan |
| --- | --- |
| Server | PHP 8.3 with `intl`, `sodium`, `pdo_mysql`, `gd` (needed for image resizing); nginx or Apache; MySQL 8 with `utf8mb4` |
| Transport security | HTTPS only, certificate renewal automated |
| Secrets | In server environment variables, not in files in the repository. `.env.example` lists the names only |
| Worker | `messenger:consume` under systemd or supervisor, restarted on failure |
| Schedules | Cron for `app:purge-logs`, health check, backup, and push retry |
| Storage | `var/uploads` and `var/images` outside the web root, included in backups |
| Cloud or shop PC | Live lookup needs the app to reach the ERP over the internet or a VPN. This is open question Q1 |

### Moving existing data to the branch model

- Existing `product_snapshot` rows are copied into `source_product` and `branch_product_offer` under one default branch per tenant. The old table stays, read-only, until you approve removing it.
- Existing images, aliases, requests and logs get the default branch id. Nothing is deleted.
- If a tenant later turns on a second branch, the default branch keeps its history and the new branch starts empty until its first source sync.

### Rollback

Each migration has a down step that removes only what it added. A rollback after data has been written to the new tables restores from the pre-release backup instead. A feature flag per phase lets a risky feature be switched off without a rollback.

### Pilot cutover

The pilot shop runs on the current version until the approved phases pass. Cutover is: backup, deploy, smoke test, then the owner checks five known products against the billing screen. A written rollback decision is made on the same day.

## 10. Risks and unresolved questions

I need your answer to five questions before Phase 1 can finish properly: Q1, Q2, Q3, Q5 and Q7. The rest have a stated default that I will use if you do not answer, and each default is reversible.

### Questions for you

| # | Question | Why it matters | Default if unanswered |
| --- | --- | --- | --- |
| Q1 | Where does the pilot ERP run, and can the cloud app reach it over the internet or a VPN? | Live lookup needs a path to the ERP. Without one, only saved data works | Assume reachable by HTTPS; build the saved fallback to carry the load |
| Q2 | Must branches show different prices? The ERP stores one price per product | Needs a per-branch price feature in the ERP, which is outside this project | Show the same price in every branch and label it as a single source price |
| Q3 | Do you approve a new read-only API module in the Natro Retail ERP, as described in section 5? | There is no other approved route to live ERP data | Not approved. Use Excel/CSV import only |
| Q4 | Can the same barcode mean different products in different branches? | Decides the barcode uniqueness rule | No. Barcode is unique within a source system |
| Q5 | Does the pilot shop use more than one branch today? The ERP's checked build has multi-branch switched off | Decides how much branch work the pilot actually exercises | Build for many branches; the pilot runs with one |
| Q6 | Does the ERP update `updated_at` on every price or name change? | Freshness and the outdated label depend on it | Treat the field as unreliable and show only fetch time |
| Q7 | Keep email-OTP-only login? If password plus OTP is wanted, which accounts and what recovery path? | You asked not to change the login without approval | Keep OTP-only; add only the safety rules in section 6 |
| Q8 | Do you accept the permission matrix I will propose per role, before I code it? | Permissions are the Owner's configuration surface | I will send the matrix for approval at the start of Phase 3 |
| Q9 | Is product creation enabled for the pilot, and who may do it? | It needs the ERP's required fields and an ERP creation endpoint | Off |
| Q10 | Which AI providers may receive audio or text, and from which regions? | Owner approval is required before any external call | No external provider enabled |
| Q11 | Is a signed, branch-limited offline lease acceptable, knowing browser data cannot be fully protected? | Sets the offline security promise | Yes, 72 hours, Owner-authorised devices only |
| Q12 | Are browser or phone push notifications needed in the pilot? | Adds a push service and device permission prompts | In-app notifications only |
| Q13 | How long should voice transcripts, search logs and notifications be kept? | Retention rules and the purge job | Transcripts 7 days, logs 12 months, notifications 90 days |
| Q14 | Who owns backups, and what loss is acceptable (how much data, how long to restore)? | Backup frequency and restore tests | Daily backup, restore tested monthly |
| Q15 | Which interface languages come first? | Localisation is a large text task | English first, then Tamil, then Malayalam |

### Approvals needed for changes to what is built or decided

- Phase 0 as an added first phase.
- Correction 1: splitting product identity from branch offers (section 3).
- Correction 4: permissions stored as data, replacing fixed role checks.
- Correction 7: a signed offline lease and Owner-authorised devices.
- Removal of the old `product_snapshot` table, later and only after data is verified.

### Risks

| Risk | Effect | Mitigation |
| --- | --- | --- |
| Symfony layer has never run | Hidden errors under every later phase | Phase 0 before anything else |
| ERP API does not exist | Phase 2 cannot go live against the real ERP | Contract and test double first; Excel import as the fallback |
| ERP price is global | Branch price requirement cannot be met with the current ERP | Q2 decision; label honestly |
| Browser storage cannot protect offline data | A user could read the saved catalogue on their own device | Limit data to branch and allowed fields, signed lease, revoke on reconnect |
| Large scope | Quality drops if phases are rushed | One phase at a time with a gate and a test report |
| Data copy during the branch migration | Wrong branch assignment | Backup, checks that stop the release, old table kept |
| Live lookup depends on connectivity | Slow or failed lookups in a village shop | Saved fallback, clear outdated label, offline lease |
| No device testing in this environment | Scanner, camera, voice and iPhone behaviour unproven | A device checklist for you to run, with results fed back |
| External AI providers | Privacy and cost exposure | Owner approval, minimum data, no audio retention |
