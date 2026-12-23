# Natro Retail AI - Revised Architecture Decision Document

Dec 10, 2026

## Status and how to read this document

This document sets 16 architecture decisions (AD-01 to AD-16) for Natro Retail AI and goes to Apex Neo for review before the detailed database ERD begins.

- **Status:** draft for review. It contains no migrations, entities, controllers or application code.
- **Evidence classes:** every statement belongs to one of four classes, and the register in the next section carries the IDs. **Confirmed facts** are F1 to F15. **Recommendations** are the AD sections. **Assumptions** are A1 to A7. **Unanswered customer questions** are Q1 to Q13, plus the open pilot discovery item DI-1.
- **Source ERP rule:** facts about Natro Retail ERP come only from the schema, source and documents in the zip supplied. Nothing is stated about the pilot's billing software, whose fields are unknown. No source field or business rule is invented.
- **Apex Neo input:** the review comments themselves were not included with this task, only the list of 16 topics. Each decision implements its topic as named, using Claude's own recommendation. Apex Neo should flag any place where this differs from its review.
- **Proposed defaults:** where a number appears (a threshold, a time window), it is a proposal to tune on pilot data, not a fact.

## Evidence register

The pilot's billing software and export are unknown, so most pilot-specific points sit in the assumptions and questions below. Confirmed facts come from the customer brief or from files in the supplied ERP zip.

### Confirmed facts

| ID | Fact | Source |
| --- | --- | --- |
| F1 | The pilot is one village supermarket. The owner bills on a computer; his parents and one employee ask him for prices. | Brief |
| F2 | The pilot uses a purchased offline billing package (about ₹15,000) with a supplied barcode scanner. Its name, version and database are unknown. It is not stated to be Natro Retail ERP. | Brief |
| F3 | The pilot billing software can export product information to Excel. The file type (.xlsx, .xls or .csv) is not confirmed (DI-1). | Brief |
| F4 | Scanner brand, model and connection type have not been collected. | Brief |
| F5 | Natro Retail AI is a separate Symfony application with its own MySQL database and a responsive PWA frontend. Excel/CSV import is the pilot integration, and for the pilot the billing system is the primary source of product and price data. | Brief |
| F6 | Source systems and the ERP are never written to or modified. Database connectors default to read-only, and actual database permissions must be verified. | Brief |
| F7 | Connector credentials must be encrypted at rest and a connection tested before a connector is activated. | Brief |
| F8 | Tamil and English come first, Malayalam later. An LLM is not used for simple lookups and never receives database access or credentials. | Brief |
| F9 | The master prompt was received only up to the start of section 17. | Upload |
| F10 | In the ERP, `products.barcode` is one nullable UNIQUE column: one barcode per product, unique across the whole database. | db/03\_masters\_schema.sql |
| F11 | The ERP products table has no alias or multilingual name fields. | db/03\_masters\_schema.sql |
| F12 | In the ERP, `mrp`, `selling_price`, `wholesale_price` and `cost_price` are columns on `products`, so they are not per branch. `tax_rate` is stored with a `tax_inclusive` flag. | db/03\_masters\_schema.sql |
| F13 | In the ERP, `stock` holds one cached quantity per product and branch with an `updated_at` column. `stock_ledger` is the append-only truth, and only `Natro_stock` writes either. | db/04\_transactions\_schema.sql, ADR-001 |
| F14 | The ERP has no `tenant_id`. It isolates by `branch_id`, soft-deletes with `is_active` and `is_deleted`, and hides multi-branch in the checked build through `application/config/edition.php`. | schema, edition.php |
| F15 | The ERP docs record a cross-branch IDOR found in audit and fixed with `assert_branch()` returning 404. JSON responses appear in the POS module; no product lookup API was identified. | PRODUCTION\_READINESS.md, modules |

### Assumptions

| ID | Assumption | Used by |
| --- | --- | --- |
| A1 | The pilot is one shop with one internal default branch. | AD-01, AD-11, AD-12 |
| A2 | The export holds at least a product name and a price. A barcode column is likely but not guaranteed. | AD-01, AD-02, AD-07, AD-08 |
| A3 | The pilot catalogue is in the low thousands up to about 10,000 products (the brief's example), used for sizing only. | AD-06, AD-07, AD-09 |
| A4 | The shop has internet most of the day with occasional drops. | AD-05, AD-06 |
| A5 | Staff use Android phones or tablets and a Windows PC with a current Chrome-based browser. | AD-04, AD-05, AD-10 |
| A6 | A Linux host that runs PHP, MySQL and a background worker is available. | AD-11, AD-15 |
| A7 | The prices in the export are the prices staff should quote. Tax treatment is unknown. | AD-13 |

### Unanswered customer and project questions

| ID | Question | Blocks |
| --- | --- | --- |
| DI-1 | **Open pilot discovery item.** Is the pilot export CSV, XLSX, or both? This is settled only by a real export file. The design supports both through one reader abstraction, and neither format is assumed. | AD-07 |
| Q1 | What are the billing software's name, version and vendor, and may its database be read directly? | AD-03, AD-07 |
| Q2 | Can we get a sample export of at least 50 rows? Which columns, which text encoding, and is Tamil text present? | AD-07, AD-09 |
| Q3 | Does the export carry a stable product code or ID separate from the barcode? | AD-08 |
| Q4 | Is each export the full catalogue or a filtered or partial one? Does it flag inactive products? | AD-02 |
| Q5 | Can one product have several barcodes in the billing software? | AD-01, AD-08 |
| Q6 | Which price columns exist (MRP, selling, other) and are they tax-inclusive? | AD-13 |
| Q7 | Does the export include stock, and does the owner trust it? | AD-14 |
| Q8 | What are the scanner's brand, model and mode? Does the shop sell loose or weighed goods with printed barcodes? | AD-10 |
| Q9 | How often do prices change, who changes them, and how soon must the app reflect a change? | AD-06, AD-13 |
| Q10 | How reliable is the shop's internet, and which devices and browsers will staff use? | AD-05, AD-06 |
| Q11 | Where will it be hosted, and what budget exists for speech services? | AD-03, AD-04, AD-15 |
| Q12 | Who will run imports: the owner or Trigon staff? | AD-07, AD-16 |
| Q13 | Is it acceptable to send staff voice recordings to a cloud speech provider, and for how long may transcripts be kept? | AD-04, AD-16 |

## AD-01 Tenant-level barcode uniqueness and branch exceptions

**Evidence:** F10, F5. **Assumes:** A1, A2. **Open:** Q5, Q8.

**Problem.** A scan must resolve to exactly one product. The ERP enforces one barcode per product, unique across its whole database (F10), which cannot represent several barcodes per product or the same barcode meaning different items in different branches or tenants.

**Options.**

- Unique across the whole platform.
- Unique per tenant.
- Unique per tenant and branch.
- No uniqueness; resolve at lookup time.

**Recommended approach.** A barcode is unique per tenant among active barcode rows. A branch-specific exception is allowed only as an explicit branch-scoped barcode row, and only when the tenant has enabled branch-specific products. Lookup tries the branch-scoped row first, then the tenant-wide row. A clash inside one scope is never auto-resolved: it is held in import staging for an administrator.

Barcodes are stored as text, never numbers, so leading zeros survive. Normalisation trims whitespace and control characters only. The barcode type (EAN-13, UPC-A, Code 128, internal, unknown) is recorded as detected, never assumed, and no check-digit rewriting happens in v1.

**Reasoning.** Per-tenant uniqueness is the smallest rule that keeps tenants independent and still lets one product carry several barcodes. A branch exception costs nothing for single-branch tenants because the scope column stays empty. Platform-wide uniqueness would let one tenant block another.

**Trade-offs.** Two-step lookup adds a little logic. Deactivated barcodes stay on file, so reusing one for a different product needs an explicit administrator action.

**Database implications.** A `product_barcodes` table with `tenant_id`, `product_id`, raw and normalised barcode, type, primary flag, optional `scope_branch_id`, source system reference, status and timestamps. MySQL has no partial unique index, so uniqueness over active rows needs a derived key that is NULL when the row is inactive. The exact mechanism belongs to the ERD.

**API implications.** `GET /api/v1/lookup/barcode/{code}` returns found or unknown, plus the matched scope. An authorised `POST` maps an unknown barcode to a product. An ambiguous result never occurs within one scope.

**Future migration.** Moving to per-branch uniqueness only changes the scope rule. Variable-weight or embedded-price barcodes are out of scope until Q8 shows the pilot needs them.

## AD-02 Product deactivation and missing-record reconciliation

**Evidence:** F5, F6, F14. **Assumes:** A2. **Open:** Q4, DI-1.

**Problem.** A product absent from a later import may be discontinued, or the export may simply have been filtered. Treating absence as deletion could hide live products from staff.

**Options.**

- Hard-delete products that are absent.
- Leave absent products untouched.
- Deactivate on first absence.
- Mark as missing and deactivate only on repeated, confirmed absence.

**Recommended approach.** Never hard-delete. The administrator declares each import run as a **full snapshot** or **partial**, and partial is the default until Q4 is answered. Only a full snapshot may evaluate absences.

A product follows three states: active, missing, inactive. Absence from a full snapshot moves it to missing. It becomes inactive after a configured number of consecutive full-snapshot absences (proposed default: 2). A source-supplied inactive flag, if the export has one, deactivates directly. A safety stop holds the run for administrator review if absences would affect more than a set share of active products (proposed default: 10%). A product that reappears returns to active automatically and the change is audited. Staff lookup hides inactive products; administrators still see them with the reason.

**Reasoning.** The source of truth is outside our control and the pilot's export type is unknown, so the safe default is to hide nothing without evidence. The ERP also soft-deletes (F14), so soft states match how source systems behave.

**Trade-offs.** A discontinued product can remain visible for one extra import cycle. Administrators must label runs correctly.

**Database implications.** Product lifecycle status, first and last seen run IDs, consecutive-absence count, deactivation time and reason. The import run carries its snapshot type.

**API implications.** Lookup excludes inactive products. Administrator endpoints list missing and inactive products and release or reject a held run.

**Future migration.** Database and API connectors that expose deletion flags or change timestamps feed the same states without relying on absence.

## AD-03 Connector credential encryption and key management

**Evidence:** F6, F7. **Open:** Q1, Q11.

**Problem.** Database connectors need stored credentials, which must be encrypted at rest (F7) so that a database leak or backup alone does not expose a customer's source system.

**Options.**

- One application key in an environment variable encrypting every secret.
- Envelope encryption: a data key per secret, wrapped by a master key held outside the database.
- A cloud key management service from day one.
- An external secrets vault.

**Recommended approach.** Envelope encryption behind a `KeyProvider` interface. Each credential gets its own random data key and is sealed with an authenticated cipher. The data key is wrapped by a master key held outside the database and its backups. For the pilot the master key sits in server-side secrets with restricted file permissions. A cloud key service can replace it later by re-wrapping data keys, without re-encrypting every secret.

Every ciphertext stores a key version. Secrets are write-only: no API returns them, only a masked value and the last successful test time. Secrets never appear in logs, audit diffs or error messages. The connector is tested before activation, and in read-only mode the application inspects the database user's actual grants and refuses to activate if write privileges are present.

Excel and CSV imports hold no credentials.

**Reasoning.** Separating the master key from the database is the property that matters. Per-secret data keys make rotation cheap and limit exposure. The interface keeps the pilot simple without locking in a vendor.

**Trade-offs.** More moving parts than one shared key. The pilot's master key is only as safe as the server it sits on.

**Database implications.** A credentials table keyed by tenant and connector: ciphertext, nonce, wrapped data key, key version, created, rotated and tested timestamps. No plaintext column exists anywhere.

**API implications.** `PUT` credentials is write-only. `POST` test-connection returns pass or fail with a safe message. There is no `GET` for secrets.

**Future migration.** Adopt a cloud key service, per-tenant master keys or customer-managed keys by changing the provider and re-wrapping, with no schema change.

## AD-04 Provider-independent voice architecture for Tamil and English

**Evidence:** F8. **Assumes:** A5. **Open:** Q11, Q13.

**Problem.** Tamil recognition quality differs widely between speech providers and between browsers. Tying the product to one vendor or to browser behaviour puts the pilot at risk and makes later change expensive.

**Options.**

- Browser speech recognition only.
- One cloud provider's SDK called from the frontend.
- A provider-neutral speech gateway in the backend, with one adapter per provider.
- A self-hosted open speech model.

**Recommended approach.** A Voice module in Symfony defines two ports, speech-to-text and text-to-speech, with one adapter per provider chosen by configuration per tenant and language. The PWA records a short audio clip and sends it to the backend. The backend returns a provider-neutral result: transcript, detected language, confidence if available, and alternative transcripts. That transcript enters the same search pipeline as typed text (AD-09), so voice adds no second matching path.

No provider is chosen in this document. Candidates are benchmarked on a pilot test set: product names spoken by the actual shop users in Tamil and English, scored by whether the right product appears in the candidate list, not by word error rate. Text-to-speech voices for Tamil are checked per provider the same way.

**Reasoning.** What the shop needs is the right product, so the benchmark measures that. Keeping providers behind a port makes the first choice reversible and lets a tenant or language use a different provider.

**Trade-offs.** Audio upload adds latency and per-minute cost. The backend owns speech cost control and rate limits.

**Database implications.** Per-tenant voice configuration (provider, language, settings reference). A voice event log holds provider, language, transcript, confidence, latency and outcome. Audio is not stored by default (AD-16).

**API implications.** `POST /api/v1/voice/transcribe`, `POST /api/v1/voice/search` (transcribe then search), and optional `POST /api/v1/voice/speak`. A capability endpoint tells the client which languages and modes are active.

**Future migration.** Add or replace providers, add a Malayalam locale, send catalogue terms as recognition hints where a provider supports them, or move to self-hosted models, all without client changes.

## AD-05 Cloud-first voice strategy with optional browser or on-device fallback

**Evidence:** F8. **Assumes:** A4, A5. **Open:** Q10, Q13.

**Problem.** Voice must work for people who cannot type, yet browser speech recognition is not equal across Android browsers and computers, and the network can fail.

**Options.**

- Cloud only.
- Browser recognition first, cloud second.
- Cloud first, browser or on-device as a fallback.
- Voice disabled when offline.

**Recommended approach.** Cloud recognition through the gateway (AD-04) is the default path. The client probes what the device supports. If the cloud call fails or times out and browser recognition is available for the language, the client may use it, and the result is tagged with its source and handled as lower confidence. Scan and text search stay visible at all times, so voice is never the only way in.

Offline voice is not promised. Browser recognition may itself send audio to the browser vendor, and it may not work offline, so neither is assumed. If an on-device model proves good enough for Tamil in testing, it joins the same fallback slot. A tenant setting selects: cloud only, cloud with browser fallback, or voice disabled.

A transcript from any source is matched by the same service. An ambiguous result asks the user to choose, and the system never guesses.

**Reasoning.** A server-side path gives the same behaviour on every device and lets us measure and improve quality. The fallback improves availability at little cost, provided it is labelled and can be turned off for privacy.

**Trade-offs.** Two recognition paths to test. Fallback transcripts are less reliable. Voice is limited when the shop is offline.

**Database implications.** A tenant voice-mode setting, and a source field on each voice event (cloud, browser, on-device).

**API implications.** The capability endpoint reports the active mode and languages. The same transcribe and search endpoints accept a client-supplied transcript tagged with its source.

**Future migration.** Promote on-device recognition to the default for offline use if it is proven for Tamil. Add provider health checks and automatic failover between cloud providers.

## AD-06 Offline catalogue caching and price freshness indicators

**Evidence:** F5. **Assumes:** A3, A4. **Open:** Q9, Q10.

**Problem.** Staff must still look up prices when the internet drops, but a cached price can be out of date, and quoting a wrong price in a shop is costly.

**Options.**

- Online only.
- HTTP caching of individual lookups.
- A full catalogue snapshot on the device with incremental updates.
- A native app with its own database.

**Recommended approach.** The PWA caches the application shell with a service worker and holds a catalogue snapshot in browser storage, scoped to tenant and branch. It updates by asking the server for changes since the last catalogue version. Offline, barcode lookup works from the snapshot, and text search uses the normalised names and aliases stored locally. Fuzzy and voice search need the network.

Every price is shown with its **source data time**: when the source data last arrived through import or sync, not when the device last synced. The device's last sync time is also shown. The interface classifies each price as fresh, ageing or stale, using tenant-configurable limits, and states it in words as well as colour. A stale price shows a clear message to confirm with the owner. Default limits are set after Q9 tells us how often prices change.

The cache holds only fields the user's role may see and never cost prices. It is cleared on logout and when the tenant changes, because browser storage is not a secure vault on a shared device.

**Reasoning.** At the brief's example size (A3, about 10,000 products) a snapshot is small. Showing the source data time answers the real question, how old is this price, which the sync time alone cannot.

**Trade-offs.** Offline search is weaker than online. Browser storage can be cleared by the device. The freshness limits are a policy choice.

**Database implications.** A catalogue version counter per tenant and branch, a per-record version stamp, deactivation markers so removals reach devices, and a source-as-of time on each import run and price.

**API implications.** `GET /api/v1/catalogue/snapshot` and `GET /api/v1/catalogue/changes?since=` with caching headers. Every lookup response carries the price's source time.

**Future migration.** Background sync and push updates, or a native wrapper if browser storage proves unreliable on the pilot devices.

## AD-07 Staging-based asynchronous Excel/CSV import

**Evidence:** F3, F5, F6. **Assumes:** A2, A3. **Open:** DI-1, Q2, Q3, Q4, Q12.

**Problem.** The pilot import must handle thousands of rows, let an administrator map columns, preview, import a subset and retry failures, without ever touching the source file or blocking the web request. Whether the export is CSV or XLSX is not known.

**Open pilot discovery item DI-1.** The file format is unresolved. Neither CSV nor XLSX is assumed. The design below works for both, and the real format is recorded after the first sample export arrives. Until then, nothing in the schema or the API depends on one format.

**Options.**

- Parse the upload in the request and write straight to the catalogue.
- Parse into staging tables, validate, then commit in a separate step.
- Hand the file to a third-party import service.

**Recommended approach.** A staged pipeline run by background workers:

1. Upload. The original file is kept unchanged with its hash, size and name.
2. Parse. A `TabularFileReader` port with CSV and XLSX adapters reads rows into staging as raw JSON with row numbers. Text encoding is detected and can be overridden, because Tamil text may arrive in a non-UTF-8 encoding. For XLSX, the sheet is selectable, formulas are read as stored values, and macros are never run.
3. Map. The system suggests a mapping from detected columns to canonical fields. The administrator confirms it and can save it as a template for later imports.
4. Validate. Required fields, invalid or negative prices, duplicates inside the file, barcode clashes (AD-01), missing barcodes and unit problems. Each staging row ends as valid, warning, error or duplicate.
5. Preview and select. Filter, take the first N rows, tick rows or take all.
6. Commit. A worker writes selected valid rows in batches with idempotency keys, so a retry never duplicates. Partial success is a normal result.
7. Report. A run history, a downloadable error report and a retry for failed rows.

Import-side rollback is limited to Natro Retail AI data: a change journal lets an administrator undo a run if no later run touched the same products. Source data is never altered.

File safety: size and row limits, protection against compressed-file bombs, and exports of error reports are guarded against spreadsheet formula injection.

**Reasoning.** Staging keeps bad data out of the catalogue and makes the preview and the subset import natural. The same pipeline later accepts rows produced by database and API connectors, so it is not Excel-specific.

**Trade-offs.** More tables and a worker process than a direct import. Import results are not instant for large files.

**Database implications.** Tables for import files, runs, mapping templates, staging rows, row errors and the change journal. Staging rows carry the tenant and run IDs and are purged after a retention period.

**API implications.** `POST /api/v1/imports` (upload), `GET /imports/{id}`, `PUT /imports/{id}/mapping`, `POST /imports/{id}/validate`, `POST /imports/{id}/commit` with a selection, `GET /imports/{id}/errors`, `POST /imports/{id}/retry`. The client polls status.

**Future migration.** Connectors feed staging directly. Scheduled and incremental syncs reuse validation and commit. The reader port accepts new file types.

## AD-08 Product identity and external entity mappings

**Evidence:** F10, F14. **Assumes:** A2. **Open:** Q3, Q5.

**Problem.** A re-import must update the same product, not create a duplicate, and must survive a changed barcode or name. The pilot export's identifying columns are unknown (Q3), and barcode or name alone are weak keys.

**Options.**

- Use the barcode as the product key.
- Use the product name as the key.
- Use the source's product code as the key.
- Use an internal ID plus a mapping table to external identifiers.

**Recommended approach.** Each product has an immutable internal ID. A separate external-entity mapping table links it to identifiers from each source connection: source connection, entity type (product, branch, category, unit), external ID, how the ID was matched, first seen, last seen and status.

Matching order at import, configured per connector from what that source actually provides:

1. An existing mapping on the external ID.
2. The source's own product code, only if the source designates it as stable.
3. A barcode match, proposed for confirmation when anything conflicts.
4. A name match, offered only as a suggestion for manual review, never merged automatically.

If the pilot export has no stable code, barcode becomes the pilot's external key. That is a known risk: a corrected barcode would look like one product removed and another added. The administrator can merge or split products, every merge is audited, and a retired ID keeps a redirect.

**Reasoning.** An internal key plus mappings is the only approach that survives several sources feeding one tenant and a source changing its own codes. No source field is assumed to exist.

**Trade-offs.** A mapping table and a review queue to maintain. Early pilot imports may need manual confirmation of matches.

**Database implications.** A products table keyed by internal ID, an external-entity mapping table with a unique key on tenant, source connection, entity type and external ID, and a merge log.

**API implications.** Administrator endpoints to list unmatched or conflicting rows, merge and split products, and view a product's mappings.

**Future migration.** Adding a database or ERP connector for the same shop adds mapping rows to existing products, so the Excel history is not lost.

## AD-09 Tamil and English product search and normalisation

**Evidence:** F8, F11. **Assumes:** A3. **Open:** Q2.

**Problem.** Staff will search by barcode, typed text or speech, in Tamil, English or a mix, and speech transcripts are imperfect. The system must find the right product, and must ask rather than guess when several fit. The ERP has no alias support to reuse (F11).

**Options.**

- SQL `LIKE` matching on the product name.
- MySQL full-text search.
- MySQL with character n-gram matching.
- A dedicated search engine.
- A language model choosing products.

**Recommended approach.** A Search module behind a `SearchPort`, so the engine can change.

**Normalisation** applies to catalogue text and to every query: Unicode normalisation (NFC), case folding, trimming and collapsing spaces, removing punctuation, and a reviewed table of unit and size spellings (for example litre, ltr, l). The table is written from the pilot's real data, not invented now. Tamil and Latin text are normalised separately and tagged with a language.

**Aliases.** Product aliases carry a language and a source: manual, imported, generated or learned. Generated aliases (such as transliterations) rank lower and learned ones are proposed from staff selections but affect matching only after administrator approval.

**Retrieval order.** Exact barcode, then exact normalised name or alias, then token or prefix match, then fuzzy match above a threshold. Results return as ranked candidates with a match reason. The system selects automatically only when one candidate clearly leads the next by a margin. Otherwise it shows the candidates and asks the user to choose. Thresholds are calibrated on pilot data.

**Engine.** Start with MySQL n-gram matching if a benchmark on pilot data meets the target, and move to a dedicated engine if not. Tamil word and sub-word matching quality is verified before the engine is fixed.

**AI use.** A language model may only choose or explain among candidates the service already retrieved. It cannot invent products or query the database (F8).

**Reasoning.** Deterministic matching is fast, cheap, explainable and testable. Candidate lists with a clarification step meet the rule that an arbitrary product is never returned.

**Trade-offs.** Tuning needs real pilot data and some administrator review of aliases. MySQL fuzzy search has limits.

**Database implications.** An aliases table (tenant, product, text, normalised text, language, source, status), normalised search columns, a unit-synonym table, and a search log for tuning that excludes sensitive content.

**API implications.** `GET /api/v1/search?q=&lang=&branch=` returns ranked candidates with reasons and a decision flag. Alias create and approve endpoints.

**Future migration.** Swap the engine, add semantic (embedding) retrieval as one more retriever, add Malayalam as a locale.

## AD-10 Barcode scanner compatibility across desktop and Android

**Evidence:** F4. **Assumes:** A5. **Open:** Q8.

**Problem.** Scanners differ in how they connect and what they send, and the pilot scanner is unknown (F4). A web app cannot assume every scanner behaves the same on every computer and Android device.

**Options.**

- Capture scanner output as keyboard input and detect scans by timing and an end key.
- Use browser device APIs for serial or HID devices.
- Use the phone camera for scanning.
- Wrap the app in a native Android shell.

**Recommended approach.** A reusable `BarcodeScannerInput` component with three input modes behind one interface:

1. **Keyboard-wedge scanners** (USB, 2.4 GHz dongle, Bluetooth in HID mode) are the primary mode. The component detects a scan as a fast burst of characters ended by Enter or Tab, using a configurable end key, minimum length and character-gap limit. A manual entry field is always available.
2. **Camera scanning** on Android and laptops, through a pluggable decoder: the browser's built-in barcode detection where available and a library fallback chosen by benchmark. The barcode formats enabled are limited to those the shop actually uses, to be confirmed (Q8).
3. **Manual entry** as the last resort.

A scan is ignored if the same code repeats inside a short window unless the user confirms. The window is tuned in testing. Unknown barcodes are logged and offered to authorised users for mapping (AD-01).

We do not assume device APIs for serial or HID access, nor that a Bluetooth scanner is in keyboard mode. Scanners in serial-profile mode do not work in a PWA and must be switched to keyboard mode.

**Compatibility test plan.** A matrix of device (Windows PC, Android phone, Android tablet) by scanner type (wired, dongle, Bluetooth, OTG, camera) by browser. Each cell checks: scan speed, end key, leading zeros, long codes, rapid repeat scans, focus loss, on-screen keyboard behaviour, and non-English keyboard layouts, which can corrupt scanner output. The pilot's actual scanner is tested first.

**Reasoning.** Keyboard-wedge covers most retail scanners with no special permissions. Camera scanning covers phones without hardware.

**Trade-offs.** Timing-based detection can misfire on slow scanners or fast typists. Camera scanning is slower in poor light.

**Database implications.** Optional per-device scanner profile settings and an optional scan event log (source, result, time) for diagnosing problems.

**API implications.** The lookup and unknown-barcode endpoints from AD-01 serve every input mode. No scanner-specific server logic exists.

**Future migration.** A native Android wrapper is considered only if testing shows the PWA cannot read the pilot's scanner reliably.

## AD-11 Shared-database multi-tenant architecture

**Evidence:** F5, F14. **Assumes:** A1, A6.

**Problem.** Many businesses will share one platform with isolated data, while the first customer is a single small shop and the team is small.

**Options.**

- One shared database and schema, with a tenant key on every row.
- One schema per tenant.
- One database per tenant.
- One full deployment per tenant.

**Recommended approach.** One MySQL database with a shared schema. Every tenant-owned table has a mandatory `tenant_id`. Indexes lead with `tenant_id`, and foreign keys and unique keys include it, so a row cannot reference another tenant's row. A small set of platform tables (tenants, plans, platform administrators, system configuration) has no tenant key.

Source-system databases are external and unrelated to this database. Each request resolves its tenant once from the authenticated user, never from a client-supplied parameter. The code reaches data through repositories that take a tenant context, which keeps a later move to per-tenant databases possible without redesign.

**Reasoning.** It is the cheapest to operate and migrate for a product starting with one pilot and a small team, and it keeps one codebase and one schema version. Isolation risk is handled in AD-12 rather than by multiplying databases.

**Trade-offs.** One tenant's heavy load can affect others. A defect in tenant scoping would expose data across tenants, which is why AD-12 is layered. Per-tenant backup and deletion need tooling.

**Database implications.** A tenants table and tenant settings. Conventions for every tenant table: non-null `tenant_id`, composite keys including it, and naming that the ERD review will fix. The ERD also decides the primary key type.

**API implications.** Tenant comes from the authenticated principal. URLs may carry a tenant slug for readability, but it must match the principal or the request is rejected.

**Future migration.** A large or regulated tenant can move to its own database by routing on tenant, using the repository boundary. A per-tenant export supports offboarding.

## AD-12 Tenant and branch isolation

**Evidence:** F14, F15. **Assumes:** A1.

**Problem.** In a shared database, one missed filter exposes another tenant's or branch's data. The ERP's own audit found exactly this class of defect, a user reading another branch's invoices by changing an ID in the URL (F15).

**Options.**

- Filter by tenant manually in each query.
- A framework-level filter applied automatically, plus object-level checks.
- Database row-level security.
- Separate databases (AD-11 alternative).

**Recommended approach.** Defence in depth.

1. The authenticated principal carries its tenant, its permitted branches and its role.
2. A tenant context is set once per request, and restored from the message on every background job, so queue workers are scoped too.
3. An automatic query filter adds the tenant condition to every tenant-owned entity. Disabling it is possible only in an explicit, audited platform scope.
4. Branch access is enforced in one place, a branch scope applied by access policies, not scattered across controllers.
5. Object-level authorisation answers which row, not only which action. Permission to view products does not imply permission to view this product.
6. An object outside the caller's scope returns **404**, so existence is not revealed. This adopts the convention recorded in the ERP's audit.
7. Cache keys, search indexes, file paths, queue messages and log lines carry the tenant.
8. Automated isolation tests use two tenants with two branches each and assert that no endpoint leaks across either boundary.

Single-branch tenants get one internal default branch that the interface hides. Owners can span branches. Staff and managers are limited to assigned branches.

MySQL has no row-level security, so enforcement is in the application and tests. That is a known limit of this choice.

**Reasoning.** Several independent layers mean one mistake does not become a breach. Tests make the rule checkable.

**Trade-offs.** Discipline is needed on raw SQL, which must also be scoped. Platform support access needs its own audited path.

**Database implications.** User-to-branch assignment, role and permission tables with tenant scope, and tenant and branch IDs on every tenant-owned row.

**API implications.** No endpoint accepts a tenant ID as authority. Cross-branch owner views need an explicit all-branches scope and a permission.

**Future migration.** Per-tenant databases (AD-11) add a second boundary without changing the application rules.

## AD-13 Price ownership and branch-specific pricing extensibility

**Evidence:** F5, F12. **Assumes:** A7. **Open:** Q6, Q9.

**Problem.** Staff will quote what Natro Retail AI shows, so it must be clear who owns prices and what happens when the source changes. The ERP keeps prices as columns on the product, one value for all branches (F12), which would block branch pricing later.

**Options.**

- Price columns on the product, as in the ERP.
- A separate price table keyed by product, branch and price type.
- Natro Retail AI edits prices and writes them back.

**Recommended approach.** For the pilot the billing system owns product data and selling prices (F5). Natro Retail AI holds a read-only copy and offers no price editing in v1.

Prices live in a separate price table: tenant, product, optional branch, price type, amount, currency, source run and source time, status. A branch row overrides the tenant default row. The pilot fills only the default. Price types are limited to those the source actually provides; MRP, selling price and wholesale price are candidates, not assumed. The system displays a price exactly as the source gave it. It does not recompute tax, and whether prices are tax-inclusive is recorded as unknown until Q6 is answered.

Field ownership is explicit: source-owned fields (name, price, unit, source barcodes) are overwritten by each import, and Natro-owned fields (aliases, locally mapped barcodes, voice names, notes) are never overwritten by an import. Previous prices are kept as history, so the lookup can show when a price last changed.

**Reasoning.** A separate price table adds branch pricing with no change to the product table, and field ownership removes ambiguity when a source changes a product.

**Trade-offs.** One more join on every lookup, which the catalogue cache hides. Price history grows with every change.

**Database implications.** Price table with history, source references and as-of time, and a connector-level field ownership definition.

**API implications.** Lookup returns the price for the caller's branch with its source time. v1 has no write endpoint for prices.

**Future migration.** If a customer later manages prices in Natro Retail AI, ownership flips per tenant and write-back goes only through an approved integration, never directly into a source database.

## AD-14 Stock reliability and source-system constraints

**Evidence:** F13, F6. **Open:** Q7.

**Problem.** A stock figure shown to staff must be trustworthy. A copy of a source's stock can be old, partial or simply wrong, and showing a stale zero could lose a sale. Whether the pilot software tracks stock at all is unknown (Q7).

**Options.**

- Always show stock when present.
- Never show stock.
- Show stock only under explicit reliability rules.
- Build a stock ledger in Natro Retail AI.

**Recommended approach.** Stock is optional and hidden by default. Natro Retail AI stores a **snapshot** per product and branch (quantity, source time, reliability state) and never keeps its own movement ledger. A tenant switch enables display. A quantity is shown only when the source provides stock, the tenant has enabled it, the data is younger than a tenant-set limit, and an administrator has not marked it unreliable.

Otherwise the interface shows no figure, and it distinguishes **zero** from **unknown**. A missing value is never shown as 0. Negative quantities are displayed as flagged anomalies, not hidden. Quantities are stored with decimal precision because loose goods are sold by weight or volume.

For the Natro Retail ERP connector, the ERP's own rules apply: the `stock` table is a cache of the ledger, the ledger is the truth, and only the ERP writes either (F13). The connector reads the cache only, takes its `updated_at` as the source time, and writes nothing.

**Reasoning.** A wrong zero or wrong quantity is worse than showing no figure. Owning a ledger would duplicate the hardest part of an ERP and contradicts the decision to work alongside existing billing.

**Trade-offs.** Stock will often be blank in the pilot. Reliability limits need tuning with the owner.

**Database implications.** A stock snapshot table (tenant, branch, product, quantity, source time, state) and tenant stock-display settings.

**API implications.** The lookup response carries a stock object with quantity, source time and state (available, unknown, stale or hidden), never a bare number.

**Future migration.** Any decision for Natro Retail AI to own stock movements needs its own decision record that addresses the ERP's single-writer ledger rule before work starts.

## AD-15 Modular Symfony architecture

**Evidence:** F5, F6. **Assumes:** A6. **Open:** Q11.

**Problem.** The product must grow from a pilot lookup tool into connectors, intelligence and an AI assistant without becoming tangled, and a small team must be able to run it.

**Options.**

- One unstructured Symfony application.
- A modular monolith with enforced module boundaries.
- Microservices from the start.

**Recommended approach.** A modular monolith: one deployable Symfony application organised into modules, each with a small public interface. Modules talk through application services and events, not by reaching into each other's database tables.

Proposed modules: **Platform** (tenants, settings), **Access control** (users, roles, tokens), **Catalogue** (products, barcodes, aliases, prices, stock snapshots), **Search** (normalisation, matching, ranking), **Voice** (provider gateway), **Connectors** (source adapters and credentials), **Import and sync** (staging, mapping, runs, schedules), **Audit**, and later **Reporting** and an **AI assistant** that can call only controlled tools.

External dependencies sit behind ports: speech providers, search engine, key provider, file storage and file readers. Connectors declare capabilities (products, barcodes, prices, stock, branches, incremental change) so a source that lacks one degrades cleanly. The master prompt's interface names (`RetailDataSourceInterface` and the others) are kept as working names, and their final shape is a design task for the ERD stage.

Background work uses Symfony's message queue with a database-backed transport for the pilot, replaceable later by a dedicated broker. The API is versioned JSON under `/api/v1` with an OpenAPI description. Automated architecture tests check module dependency rules.

**Reasoning.** It gives one deployment and one transaction boundary for a small team, with clear seams to extract a service later.

**Trade-offs.** Boundaries depend on tooling and discipline. A shared database means modules could cheat unless tests forbid it.

**Database implications.** One schema. Table naming and ownership by module are set in the ERD.

**API implications.** One API surface and one authentication scheme for the PWA, with versioning and per-module permissions.

**Future migration.** Voice or Search can be extracted as services behind their ports. The queue transport can change without changing handlers.

## AD-16 Security, privacy and audit requirements

**Evidence:** F6, F7, F8. **Open:** Q12, Q13.

**Problem.** The system holds business pricing data, connector secrets, staff accounts and possibly voice data, and it will be used remotely by owners. A single weakness could expose one tenant or all of them.

**Options.**

- Basic login and role checks only.
- A defined baseline across authentication, authorisation, data protection, privacy and audit.
- Enterprise controls (single sign-on, formal certification) from the start.

**Recommended approach.** A defined baseline, with enterprise controls left for later.

- **Authentication:** password hashing through Symfony's password hasher, login rate limits and account lockout, optional second factor for owner and administrator roles, HTTPS everywhere with strict transport security, and secure same-site session cookies with CSRF protection. API tokens for machine clients.
- **Authorisation:** permission-based roles per tenant (owner, manager, staff to start), kept in data and not hard-coded. Staff never receive cost or wholesale prices. Platform administrators are a separate class, and their access to a tenant is audited and time-bound.
- **Data protection:** encrypted connector secrets (AD-03), encrypted backups with tested restores, and a documented tenant export and deletion process.
- **Voice privacy:** audio is not stored by default. Recordings go only to providers whose data terms have been reviewed, with a visible notice to users. A tenant can disable cloud voice (AD-05). Transcript retention is limited (period to confirm, Q13).
- **Minimal personal data:** v1 collects staff account details and no customer data. Applicable Indian data-protection obligations are to be reviewed with counsel; this document makes no legal assessment.
- **AI guardrails:** an LLM receives no credentials or database access. Its tool calls are tenant-scoped and treat product text as data, not instructions.
- **Abuse control:** rate limits on voice and import endpoints, which also cap speech cost.
- **Audit:** an append-only audit log recording who, what, when, where from, and the change made for logins, permission changes, imports and commits, mappings, barcode and alias changes, connector configuration, credential creation, test and rotation, merges, tenant setting changes and platform-staff access. The application database user has no update or delete rights on the audit table.

**Reasoning.** These controls address the realistic risks for a small multi-tenant retail tool without enterprise overhead.

**Trade-offs.** Second-factor and lockout add friction for shop users. Audit data grows and needs a retention policy.

**Database implications.** Audit log, account lockout fields, role and permission tables, token and session storage, voice consent and retention settings.

**API implications.** Authentication endpoints with rate limits, an owner-visible audit query endpoint, and security headers on every response.

**Future migration.** Single sign-on, enforced second factor, per-tenant keys and independent security certification can be added without changing the data model.

## Revised architecture diagram

```text
CLIENT: responsive PWA (desktop and Android)
  Barcode scan | Voice | Text search | Offline catalogue cache | Owner view
        |  HTTPS, /api/v1
        v
SYMFONY MODULAR MONOLITH (one deployable app)                    EXTERNAL
  Access control   | Catalogue (barcodes, prices) | Voice gateway ----> Speech providers (STT, TTS)
  Import and sync  | Search (normalise, match)    | Connectors   <---- Key store (KEK outside the DB)
  Async worker     | Audit log (append-only)      | AI assistant - - > LLM provider (tools only, no DB)
        ^ read-only                     |  tenant-scoped queries      (dashed = optional or future)
        |                               v
SOURCE SYSTEMS (never written)    NATRO RETAIL AI DATABASE
  Excel or CSV file (pilot)         one shared schema
  Generic MySQL, read-only user     tenant_id on every tenant row
  Natro Retail ERP, read-only       staging, audit, encrypted secrets
  REST API (future)
```

The PWA calls one versioned API. Source systems reach the catalogue only through read-only connectors and the staging pipeline, and speech, key and language-model services sit behind replaceable ports.

## Remaining blockers

Seven items block the detailed ERD. Four more do not block the ERD but block the build or the pilot go-live.

### Block the detailed ERD

| ID | Blocker | Why it blocks | Needed from |
| --- | --- | --- | --- |
| B1 | Sections 17 onward of the master prompt (F9), including the proposed database structure | The ERD must reconcile with the stated structure and any later requirements | Trigon |
| B2 | A real pilot export and its format: CSV or XLSX (DI-1, Q2) | Fixes the canonical product fields, mapping templates, text encoding handling and the first reader adapter | Pilot customer |
| B3 | Stable product code and multiple-barcode behaviour in the source (Q3, Q5) | Decides the external-entity mapping keys (AD-08) and whether barcode is the only pilot key | Pilot customer |
| B4 | Full or partial export, and any inactive flag (Q4) | Decides the lifecycle states and run types (AD-02) | Pilot customer |
| B5 | Price columns and tax treatment (Q6) | Decides price types and the tax-inclusive attribute (AD-13) | Pilot customer |
| B6 | Apex Neo's confirmation of this document, including primary key type, table naming and the final connector interface shapes | These are ERD conventions that every table depends on | Apex Neo |
| B7 | Tenant-level decisions on proposed defaults: absence count and share thresholds (AD-02), transcript retention (AD-16) | Fields and settings tables need the policy shape, though not the numbers | Trigon with pilot customer |

### Do not block the ERD

| ID | Item | Needed for | Needed from |
| --- | --- | --- | --- |
| B8 | Scanner brand, model and mode (Q8) | The compatibility test plan and the barcode formats to enable | Pilot customer |
| B9 | Stock availability and trust (Q7) | Whether stock display is switched on for the pilot | Pilot customer |
| B10 | Hosting target, speech budget and voice privacy decision (Q11, Q13) | Provider benchmark, deployment and the voice notice | Trigon and pilot customer |
| B11 | Price change frequency and internet reliability (Q9, Q10) | Freshness limits and offline cache sizing | Pilot customer |
