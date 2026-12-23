# Natro Retail AI - Architecture Decision Document v3

Dec 10, 2026

## Status and how to read this version

Version 3 applies Apex Neo's mandatory corrections to Architecture Decision Document v2, keeps the approved architecture, and adds AD-17 on source data provenance and freshness. It goes to Apex Neo for final architecture review before the detailed ERD.

- **Status:** draft for final review. It contains no code, migrations, Symfony entities or controllers.
- **Nothing is redesigned:** the modular monolith, shared database, staging import, provider-independent voice and source-owned prices stand. Each decision below ends with a line naming what changed from v2.
- **Evidence classes:** **Confirmed facts** are F1 to F16. **Recommendations** are AD-01 to AD-17. **Assumptions** are A1 to A9. **Unanswered questions** are Q1 to Q16 and the open pilot discovery item DI-1, each tagged with the blocker class (A, B or C) it affects.
- **Source ERP rule:** facts about Natro Retail ERP come only from the zip supplied. Nothing is stated about the pilot billing software's fields, and no source field or business rule is invented.
- **Proposed defaults:** every number (thresholds, leases, retention periods) is a configurable proposal for security and privacy review, not a fact.
- **Blockers:** an unanswered customer question does not block designing the canonical schema, which is source-agnostic. Blockers are split into A (before the conceptual ERD), B (before final source mapping) and C (before pilot go-live).

## Revised evidence register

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
| F16 | Apex Neo approved the v2 architecture in principle and required the 17 corrections applied in this version. | Review instruction |

### Assumptions

| ID | Assumption | Used by |
| --- | --- | --- |
| A1 | The pilot is one shop with one internal default branch. | AD-11, AD-12 |
| A2 | The export holds at least a product name and a price. A barcode column is likely but not guaranteed. | AD-01, AD-02, AD-07, AD-08 |
| A3 | The pilot catalogue is in the low thousands up to about 10,000 products (the brief's example), used for sizing only. | AD-06, AD-07, AD-09 |
| A4 | The shop has internet most of the day with occasional drops. | AD-05, AD-06 |
| A5 | Staff use Android phones or tablets and a Windows PC with a current Chrome-based browser. | AD-04, AD-05, AD-10 |
| A6 | A Linux host that runs PHP, MySQL and a background worker is available. | AD-11, AD-15 |
| A7 | The prices in the export are the prices staff should quote. Tax treatment is unknown and is preserved as reported. | AD-13 |
| A8 | The hosting database supports generated columns with unique indexes (MySQL 5.7 or later, MariaDB 10.2 or later). A fallback exists if not (AD-01). | AD-01 |
| A9 | Server clocks are synchronised and record time in UTC. Device clocks are not trusted. | AD-06, AD-17 |

### Unanswered questions and the blocker class they affect

| ID | Question | Class |
| --- | --- | --- |
| DI-1 | **Open pilot discovery item.** Is the pilot export CSV, XLSX, or both? Settled only by a real export file. The design supports both through one reader abstraction, and neither is assumed. | B |
| Q1 | What are the billing software's name, version and vendor, and may its database be read directly? | B |
| Q2 | Can we get a sample export of at least 50 rows? Which columns, which text encoding, and is Tamil text present? | B |
| Q3 | Does the export carry a stable product code or ID separate from the barcode? | B |
| Q4 | Is each export the full catalogue or a filtered or partial one? Does it declare its scope or row count? Does it flag inactive products? | B |
| Q5 | Can one product have several barcodes in the billing software? | B |
| Q6 | Which price columns exist (MRP, selling, other), and does the source state whether they include tax? | B |
| Q7 | Does the export include stock, and does the owner trust it? | B |
| Q8 | What are the scanner's brand, model and mode? Does the shop sell loose or weighed goods with printed barcodes? | C |
| Q9 | How often do prices change, who changes them, and how soon must the app reflect a change? | C |
| Q10 | How reliable is the shop's internet, and which devices and browsers will staff use? | C |
| Q11 | Where will it be hosted, which database version runs there, and what budget exists for speech services? | C |
| Q12 | Who will run imports: the owner or Trigon staff? | C |
| Q13 | Is it acceptable to send staff voice recordings to a cloud speech provider, and how long may transcripts be kept? | C |
| Q14 | Does the export carry a last-modified or price-effective date per product? | B |
| Q15 | How are prices and units stated for loose or weighed goods (per kilogram, per piece)? | B |
| Q16 | Who will hold the key-recovery custody roles for the master key (AD-03)? | C |

## AD-01 Barcode uniqueness

**Evidence:** F10, F5. **Assumes:** A2, A8. **Open:** Q5, Q8.

**Problem.** A scan must resolve to exactly one product, one product may carry several barcodes, and uniqueness must hold even when two imports or users write at the same moment. The ERP allows one barcode per product, unique across its database (F10).

**Options.**

- Unique across the whole platform.
- Unique among active barcodes within a tenant.
- Unique per tenant and branch.
- No uniqueness, resolved at lookup time.

**Recommended approach.** For v1, a barcode is unique among **active** barcode records across the whole tenant. A product may have many barcodes, and exactly one may be marked primary. v1 has no branch-specific barcode overrides.

**How MySQL enforces it.** The barcode table holds a normalised barcode column and a status column. A generated column, `active_barcode_key`, equals the normalised barcode when the status is active and NULL otherwise. A unique index on `tenant_id` plus `active_barcode_key` then rejects a second active record with the same code in a tenant. MySQL unique indexes allow many NULLs, so inactive records never collide and a retired barcode keeps its history. The barcode column uses a binary, ASCII-only collation, so comparison is exact and case-sensitive, because Code 128 can be alphanumeric and case folding could merge two different codes. This needs generated-column support (A8). If the hosting database lacks it, a small active-barcode registry table with the same unique key, written in the same transaction, provides the same guarantee.

**How leading zeros are preserved.** Barcodes are text everywhere: in the database, in API payloads, in the browser and in staging, never numbers. CSV columns mapped as barcodes are read as strings with no type inference. In XLSX, a numeric cell has already lost its leading zeros, and scientific notation such as 8.9E+12 has lost digits. The reader therefore flags numeric barcode cells as warnings and scientific notation as errors. An administrator may choose an explicit, audited per-mapping padding rule (pad to a stated length), off by default. Nothing is padded silently.

**How conflicts are handled transactionally.** The unique index is the final arbiter. Pre-checks in staging and preview are advisory because data can change before commit. During commit, each row is written inside a savepoint within the batch transaction. A duplicate-key error on a barcode does not fail the batch: that row is rolled back to its savepoint, marked as a conflict, and sent to the identity conflict queue (AD-08), while the other rows commit. Moving a barcode from one product to another is one explicit transaction that deactivates the old record and inserts the new one, with a bounded retry on deadlock, and it is audited. Imports are idempotent (AD-07), so a retry cannot create a second record.

**Reasoning.** Tenant-wide active uniqueness is the simplest rule that is safe for a single-shop pilot and still supports several barcodes per product. A database constraint makes the rule hold under concurrency, which application checks alone cannot.

**Trade-offs.** A tenant with branch-specific products cannot reuse a barcode for different items in v1. The generated-column technique depends on database version (A8).

**Database implications.** `product_barcodes` with tenant, product, raw and normalised barcode, type as detected, primary flag, source reference, status and timestamps, plus the generated key and its unique index. A composite foreign key to the product includes the tenant.

**API implications.** `GET /api/v1/lookup/barcode/{code}` returns found or unknown. Barcode mapping returns a clear conflict response naming the existing product when allowed for the caller. Barcodes are always strings in JSON.

**Future migration (branch-specific scope).** A later version may add an optional branch scope column and change the unique key to tenant, scope and active barcode, with branch-specific records looked up before tenant-wide ones. v1 data stays valid because every existing record is tenant-wide.

**Change from v2.** Branch-specific barcode exceptions are removed from v1 and recorded as a future extension. The enforcement, leading-zero and transaction rules are now specified.

## AD-02 Product disappearance and missing-record reconciliation

**Evidence:** F5, F6, F14. **Assumes:** A2. **Open:** Q4, DI-1.

**Problem.** A product missing from an import may be discontinued, or the export may simply be incomplete or filtered. Treating absence as removal could hide live products from staff.

**Options.**

- Deactivate whatever is absent.
- Leave absent products untouched.
- Reconcile absence only after the import is proven complete.

**Recommended approach.** Keep three states: active, missing, inactive. **Absence alone never changes a product.** Reconciliation runs only on an import that has been verified as a complete snapshot.

**Verification before reconciliation.** An import is a verified full snapshot only when all of these pass:

1. **Declared type and source scope.** The administrator declares the run a full snapshot and records its source scope (for example all products, one branch, a category filter). The scope must match the last verified full snapshot, or the run is held.
2. **Row-count comparison.** The parsed row count is compared with the last verified full snapshot, and with an expected count the administrator may enter from the source system or that the file declares, when either exists.
3. **Import checksum.** The file's SHA-256 is stored. An identical file already imported raises a warning, and a content checksum of the normalised rows detects files that differ only in format. A file whose declared or detected structure is truncated is rejected.
4. **Large-drop safeguard.** If absences exceed a configurable share or absolute count of active products, the run is held for explicit administrator approval and nothing is reconciled until then.
5. **Baseline.** The first full snapshot establishes the baseline and reconciles nothing.

All thresholds, including share, absolute count, tolerated row-count variance and the number of consecutive absences required, are configurable per tenant. Proposed defaults for review: two consecutive verified absences move a product from missing to inactive, and a drop above 10% of active products holds the run.

**Transitions.** Active to missing on the first verified absence. Missing to inactive after the configured number of consecutive verified absences. A source-supplied inactive flag, if the source has one, deactivates directly. A reappearing product returns to active. Staff lookup hides inactive products. Administrators still see them with the reason.

**Audit.** Every reconciliation action is recorded in the audit log: verification outcome and the checks behind it, holds and approvals, each state transition with the run ID and counts, overrides with a stated reason, and rollbacks.

**Reasoning.** The source's completeness cannot be assumed, so the system needs evidence before treating absence as meaningful. Hiding nothing without verification is the safe failure.

**Trade-offs.** Discontinued products stay visible longer. Administrators must declare scope correctly, and the checks add friction to the first imports.

**Database implications.** Import runs carry snapshot type, declared scope and its hash, verification status and the individual check results, parsed and expected row counts, file and content checksums and drop metrics. Products carry lifecycle status, first and last seen run IDs, consecutive-absence count, and deactivation time and reason.

**API implications.** A run's verification report endpoint, approve and reject endpoints for held runs, and an administrator list of missing and inactive products.

**Future migration.** Connectors with delete flags or change timestamps feed the same states without depending on absence.

**Change from v2.** Full-snapshot verification, source scope, row-count and checksum checks, large-drop safeguards, fully configurable thresholds and complete audit of reconciliation are new.

## AD-03 Credential security, key recovery and rotation

**Evidence:** F6, F7. **Open:** Q1, Q11, Q16.

**Problem.** Connector credentials must stay secret, yet losing the master key must not silently destroy access, and no database engine can be assumed to report its permissions the same way.

**Options.**

- One application key encrypting every secret.
- Envelope encryption behind a key provider interface.
- A cloud key service from the start.

**Recommended approach.** Retain envelope encryption behind the `KeyProvider` interface. Each secret has its own data key sealed with an authenticated cipher, the data key is wrapped by a master key held outside the database and its backups, and every ciphertext records its key version.

**Master-key recovery and disaster recovery.**

- The master key is escrowed in at least two independent protected copies, kept apart from the database backups and from the application server, under split custody so no single person can use it alone. Named custodians are a prerequisite (Q16).
- Key versions are never deleted while any backup that needs them is retained, so older backups remain decryptable.
- Database backups hold ciphertext only. Recovery restores the database, then the master key separately, then verifies by decrypting a test secret.
- A recovery drill into a clean environment is run before go-live and on a schedule set by review.
- If the master key is lost beyond recovery, no other data depends on it: connectors are disabled and customers re-enter their source credentials. This is a stated, tested fallback.

**Rotation and rewrapping.** Master-key rotation creates a new key version and rewraps every data key in a resumable, idempotent background job, each step audited, with the old version retired only after verification. A secret's data key is replaced whenever the credential changes. Source password rotation is two-phase: test the new credential, then swap. An emergency rotation runbook covers suspected compromise.

**Source credentials.** Each connector requires a **dedicated read-only credential created for Natro Retail AI**. Reusing the billing application's own account is refused by the interface wording and flagged during setup. Read/write mode is off by default and needs separate explicit approval.

**Verifying permissions without assuming metadata.** Grant metadata differs between engines, versions and managed services, so verification is capability-based, through one inspector adapter per engine. If an adapter can read the account's grants, it checks them and refuses activation when write privileges are present. If grants cannot be read or are inconclusive, the connector is marked **unverified**, a test write is never attempted against a customer database, and activation needs the owner's recorded confirmation that the account is read-only. Defence does not rest on grants alone, because of the next control.

**Controlled read operations only.** Connectors never run free-form SQL. They run generated, parameterised SELECT statements against an administrator-approved list of tables and columns, in a read-only transaction where the engine supports one, with row limits and timeouts. A statement guard rejects anything that is not a single SELECT. Stored procedures and functions are not called. Remote connections require TLS.

**Reasoning.** Separating the master key from the database, planning for its loss, and limiting what connectors can ask keep a credential or key incident small.

**Trade-offs.** Split custody and drills add operating effort. Unverified connectors need a human confirmation.

**Database implications.** Credentials table (ciphertext, nonce, wrapped data key, key version, timestamps), a key version registry, a per-connector access policy (approved tables and columns), and a permission-verification status with its method and time.

**API implications.** Write-only credential endpoints, test-connection returning pass, fail or unverified with a safe message, and no endpoint that returns a secret.

**Future migration.** Cloud key service, per-tenant keys or customer-managed keys by replacing the provider and rewrapping.

**Change from v2.** Master-key recovery and DR, rotation and rewrapping procedure, dedicated read-only credentials, engine-neutral permission verification and allow-listed controlled queries are new.

## AD-04 Provider-independent voice architecture and privacy

**Evidence:** F8. **Assumes:** A5. **Open:** Q11, Q13.

**Problem.** Tamil recognition quality varies by provider, and providers differ in what they do with audio. The product must not depend on one vendor, and it must never move a tenant's audio to a provider whose privacy behaviour the tenant has not accepted.

**Options.**

- Browser recognition only.
- One vendor's SDK in the frontend.
- A provider-neutral gateway with adapters, and per-provider privacy profiles.
- A self-hosted model.

**Recommended approach.** Retain the Voice module with provider-independent ports for speech-to-text and text-to-speech and one adapter per provider. **Cloud speech through the gateway is the initial supported recognition path.** The PWA records a short clip and sends it to the backend. The backend returns a neutral result (transcript, language, confidence if available, alternatives), which enters the normal search pipeline (AD-09).

**Privacy profile and no silent switching.** Each adapter declares a privacy profile: where audio is processed, whether the provider retains it, whether it may be used for training, and any sub-processors. A tenant approves each provider explicitly, and the approval is recorded. Automatic failover is allowed only between providers the tenant has approved whose profiles are equivalent or stricter. If no approved provider is available, the request fails visibly. The system never switches to a provider with different privacy behaviour without the tenant's approval.

**Retention.** Voice audio is **not retained by default**, by us or by a provider where the provider's terms permit that to be requested. Transcripts are minimised: by default only the outcome, language, confidence, latency and provider are stored, and transcript text is stored only if the tenant enables it, for a short period. Proposed default for review: transcript text kept 7 days, configurable from 0 (never stored) to 90 days.

**Voice failure never blocks lookup.** Barcode and text search have no dependency on the Voice module. If recognition fails, times out or is disabled, the screen keeps scan and text input available and shows a plain message.

No provider is chosen here. Candidates are benchmarked on a pilot test set spoken by actual users, scored by whether the right product appears among the candidates.

**Reasoning.** Making privacy behaviour part of provider selection, and tenant approval a precondition, prevents the quiet risks that arise when an outage triggers a switch.

**Trade-offs.** Failover is narrower because it is limited to approved providers. Upload adds latency and cost.

**Database implications.** Tenant voice settings, provider privacy profiles, tenant provider approvals with who and when, and a voice event log (provider, language, confidence, latency, outcome, optional transcript with an expiry time). No audio column.

**API implications.** `POST /api/v1/voice/transcribe`, `POST /api/v1/voice/search`, optional `POST /api/v1/voice/speak`, and a capability endpoint reporting active providers and modes.

**Future migration.** Add providers, add Malayalam, supply catalogue terms as recognition hints, or self-host, with no client change.

**Change from v2.** Cloud is the initial supported path, privacy profiles with tenant approval replace implicit failover, audio is not retained, transcripts are minimised with a short default, and voice failure is isolated from scan and text lookup.

## AD-05 Cloud-first voice with tenant-enabled browser fallback

**Evidence:** F8. **Assumes:** A4, A5. **Open:** Q10, Q13.

**Problem.** Browser speech recognition varies across Android browsers and computers, may send audio to the browser vendor, and cannot be assumed to work offline. It must not become a hidden second recognition path.

**Options.**

- Cloud only.
- Browser first, cloud second.
- Cloud first, with a browser fallback that the tenant must enable.
- Offline on-device voice.

**Recommended approach.** Cloud recognition (AD-04) is the supported path in v1. Browser recognition is **off by default** and available only if the tenant administrator enables it in configuration after reading what it means for privacy. When enabled and the cloud path fails, the client does not switch quietly: it shows a visible notice that browser speech is in use and that its audio is handled by the browser vendor, and the result is tagged with its source and treated as lower confidence. A tenant can also disable voice entirely.

**No offline voice in v1.** Offline voice is not promised. When the device is offline, voice is shown as unavailable and scan and text lookup against the cached catalogue stay available (AD-06). An on-device model can be evaluated later and would use the same fallback slot only if proven for Tamil and approved by the tenant.

A transcript from any source goes through the same matching service. An ambiguous result asks the user to choose.

**Reasoning.** Making the fallback an explicit tenant decision, with visible notice each time, respects both reliability and privacy.

**Trade-offs.** Two recognition paths to test where the fallback is enabled. Fallback results are less reliable.

**Database implications.** Tenant voice mode (cloud only, cloud with browser fallback, disabled) and a source field on each voice event (cloud, browser).

**API implications.** The capability endpoint reports the tenant's mode. Client-supplied transcripts are accepted only when the tenant has enabled browser fallback, and they carry their source tag.

**Future migration.** Promote an on-device model, add health checks and managed failover among approved cloud providers.

**Change from v2.** Browser fallback is explicitly tenant-enabled and off by default, with a visible notice. Offline voice is not offered in v1. Barcode and text lookup stay available when voice fails.

## AD-06 Offline catalogue with authorization lease and device revocation

**Evidence:** F5. **Assumes:** A3, A4, A9. **Open:** Q9, Q10.

**Problem.** Offline lookup requires catalogue data on the device. That data must not stay usable indefinitely on a lost or shared device, must not leak between users, and must never show a half-updated catalogue or mislead staff about price age.

**Options.**

- Online only.
- A device snapshot with no expiry.
- A device snapshot that works only while a server-issued lease is valid.
- A native app with its own storage.

**Recommended approach.** Retain the service worker and browser-database snapshot, and add the following controls.

**Authorization lease.** While online, the server issues a signed lease naming the device, user, tenant, permitted branches and role scope, with issue and expiry times. Offline lookups work only while the lease is valid. When it expires, cached data is locked until the device reconnects and the user is re-authorised. Any successful online sync renews the lease. **Proposed default: 72 hours, configurable per tenant from 12 hours to 30 days, subject to security review.** Because a device clock can be wrong, the client also stores the last server time it saw and treats a clock that moves backwards as an expired lease. Clock tampering cannot be fully prevented on a device we do not control, so the cached fields are limited to what staff need, with no cost prices.

**Scope.** Cached data lives in a storage namespace keyed by tenant, user and branch set. A different user or tenant on the same device never reads another's cache.

**Clearing.** The cache is cleared on logout and on tenant switch, locally and even when offline.

**Device revocation.** Each device is registered. An owner can revoke a device. On the next reconnection the lease request is refused, the app wipes its cache, and the device can no longer download snapshots or changes. While a revoked device stays offline, exposure is bounded by the lease expiry.

**Atomic snapshot replacement.** A new snapshot downloads into a separate staging store, is verified against its catalogue version, record count and checksum, and only then becomes active in one switch. The previous snapshot remains in use until then, so an interrupted download never shows partial data. Incremental changes apply in one transaction with a version check, and a version gap triggers a full snapshot.

**Two different times.** Every price shows its **source data time**, meaning how fresh the source's data was. The device separately shows its **last synchronisation time**. Freshness warnings use source data time (AD-17), and the two are never merged into one label.

**Reasoning.** A lease bounds the damage from a lost device, scoped storage prevents leakage, and atomic replacement removes a class of confusing offline bugs.

**Trade-offs.** Staff offline longer than the lease cannot look up until they reconnect. Device registration adds setup.

**Database implications.** A device registry (tenant, user, device, status, last seen, revoked time), lease records, and catalogue version counters.

**API implications.** Lease issue and renew, device list and revoke, snapshot and changes endpoints that require a valid, non-revoked device, and responses that carry catalogue version and checksum.

**Future migration.** Background sync, push-based revocation while online, or a native wrapper if browser storage proves unreliable.

**Change from v2.** Lease and expiry, user-and-branch scoping, cleanup on logout and tenant switch, revocation on reconnection, atomic replacement and explicit separation of source and device times are new.

## AD-07 Staging-based asynchronous Excel/CSV import

**Evidence:** F3, F5, F6. **Assumes:** A2, A3. **Open:** DI-1, Q2, Q3, Q4, Q12.

**Problem.** The pilot import must handle thousands of rows safely: untrusted files, text encodings that can corrupt Tamil, spreadsheet formulas, partial success, retries that must not duplicate, rollback, and failures that nobody notices.

**Open pilot discovery item DI-1.** Whether the export is CSV or XLSX is unresolved. Neither is assumed, and the pipeline works for both through one reader port. The format is recorded when the first sample arrives.

**Options.**

- Parse and write in the web request.
- Staging tables with background processing.
- A third-party import service.

**Recommended approach.** Retain staging-based asynchronous processing: upload, parse into staging, map columns, validate, preview and select, commit in batches, report. The following changes apply.

**Private storage.** Uploaded files go to private storage outside the web root, in tenant-scoped paths, served only through an authorised service, encrypted at rest where the host allows, with a configurable retention period. The original is never modified, and its SHA-256 is recorded.

**Formula handling.** Formulas are never evaluated. XLSX cells are read as stored cached values, and a formula with no cached value is a warning in a mapped field. CSV or text values beginning with `=`, `+`, `-` or `@` are kept as plain text and neutralised in any export. Macro-enabled files, external links and embedded objects are rejected or ignored.

**Encoding validation.** Text is decoded strictly. Invalid byte sequences are errors, never silently replaced. A byte-order mark is honoured, and when the encoding is uncertain the administrator is shown candidate encodings with a Tamil text preview and must choose before parsing continues. Decoded text is normalised to Unicode NFC, and replacement characters or typical mojibake patterns raise a warning on the row.

**Filtering and explicit selection.** The administrator can filter staged rows by status or field value and select rows explicitly. Selection is stored as a set of row IDs. A "first N rows" option exists only as a convenience that creates such an explicit selection for test imports.

**Idempotent retries.** Each staged row has an idempotency key from run, row and content hash. Commit writes through the external mapping (AD-08), so repeating a batch updates rather than duplicates. A run's state machine refuses a second commit, and queue handlers are safe to run twice. Retrying failed rows processes only the failed rows.

**Rollback with version checks.** Each committed change is journalled at field level: entity, field, old value, new value, run and row. A rollback restores a field only if the entity's current version still equals the version this run wrote. Entities changed since are listed as conflicts for the administrator, never overwritten. A rollback is itself an audited run and touches only Natro Retail AI data, never the source.

**Operational monitoring.** Runs report status, durations, row counts and failures. A heartbeat detects stuck runs. Failed and stuck imports appear in the administrator view and in the platform operations view, and are logged with run IDs. Alert thresholds are configurable, and the notification channel is decided with hosting (Q11).

**Reasoning.** Each control closes a specific failure seen in file imports: corrupted text, silent duplicates, partial writes and unnoticed failures.

**Trade-offs.** More states and tables than a direct import. Large files finish later.

**Database implications.** Import files, runs, mapping templates, staging rows, row errors and selections, a field-level change journal and entity version counters. Staging is purged after a retention period.

**API implications.** `POST /api/v1/imports`, `GET /imports/{id}`, `PUT /imports/{id}/mapping`, `PUT /imports/{id}/encoding`, `POST /imports/{id}/validate`, `PUT /imports/{id}/selection`, `POST /imports/{id}/commit`, `GET /imports/{id}/errors`, `POST /imports/{id}/retry`, `POST /imports/{id}/rollback`.

**Future migration.** Database and API connectors feed staging directly, and the same checks apply.

**Change from v2.** Private storage, formula and encoding handling, explicit selection with first-N demoted to a convenience, version-checked field-level rollback, idempotent retries and operational monitoring are new.

## AD-08 Product identity and the conflict queue

**Evidence:** F10, F14. **Assumes:** A2. **Open:** Q3, Q5.

**Problem.** A re-import must update the same product, and cases where identity is unclear must reach a person, not be guessed.

**Options.**

- Barcode or name as the key.
- An internal ID with external mappings, and automatic merging on similarity.
- An internal ID with external mappings, and human resolution of unclear cases.

**Recommended approach.** Retain the immutable internal product ID and the separate external-entity mapping model: source connection, entity type, external ID, match method, first and last seen, status. Matching order is an existing mapping, then the source's own stable code if the source designates one, then a barcode match proposed for confirmation where anything conflicts. A name match never changes data.

**Identity conflict queue.** Any unclear case becomes a queue item instead of an automatic decision: a barcode that belongs to another product (AD-01), one external ID matching several products, one product matching several external IDs, a changed code on a known product, and a name that resembles an existing product. Each item records the candidates, the evidence, its state (open, resolved, dismissed), who resolved it and the chosen outcome. Imports continue for the other rows while conflicts wait.

**No fuzzy automatic merging.** Name similarity can create a queue suggestion but can never merge, link or update a product by itself.

**Merge and split history.** Merges and splits are explicit administrator actions with a reason. A merge record names the surviving and absorbed products and what moved (barcodes, aliases, mappings, price history references). The absorbed ID remains as a redirect. A split reverses a merge. The history is append-only and audited.

**Reasoning.** Wrong merges damage price data and are hard to see, and unclear cases are rare enough for human review.

**Trade-offs.** Early imports need some manual resolution. The queue needs an owner (Q12).

**Database implications.** Products, external mappings with a unique key on tenant, source connection, entity type and external ID, a conflict queue with candidates and resolution, and a merge and split log.

**API implications.** List and resolve conflicts, merge, split and view a product's mappings, all permission-checked and audited.

**Future migration.** Another source for the same shop adds mapping rows to existing products.

**Change from v2.** The conflict queue, the explicit ban on fuzzy automatic merging and the merge and split audit history are new.

## AD-09 Tamil and English product search and normalisation

**Evidence:** F8, F11. **Assumes:** A3. **Open:** Q2.

**Problem.** Staff will search in Tamil, English or a mix, and speech transcripts are imperfect. The system must find the right product, ask when several are close, and never guess. Whether database n-gram matching handles Tamil well is not known.

**Options.**

- MySQL n-gram or full-text indexing.
- Deterministic matching with application-level similarity ranking.
- A dedicated search engine.
- A language model choosing products.

**Recommended approach.** Retain deterministic matching and approved aliases. **MySQL n-gram support is not assumed to suit Tamil.** It is benchmarked on pilot data before it may be used.

Behind a `SearchPort`, the first implementation proceeds in this order:

1. **Exact normalised match** on barcode, then on product name.
2. **Alias match** on approved aliases.
3. **Prefix and token match** through indexed normalised token columns, which narrows the candidates cheaply.
4. **Application-level similarity ranking** over those candidates, using token-overlap and edit-distance measures computed in the application. Tamil text is compared by grapheme cluster (a base letter with its vowel signs), not by byte or code point, because vowel signs combine with consonants. A tenant catalogue of the pilot's size fits comfortably in a per-tenant memory cache (A3).

Normalisation applies to catalogue text and to every query: Unicode NFC, case folding for Latin text, space and punctuation cleaning, and a reviewed unit-spelling table built from real pilot data. Tamil and English forms of a product are connected through approved aliases (manual, imported, generated or learned), and generated or learned aliases take effect only after administrator approval.

**Clarification rule.** The system selects a product automatically only when the best candidate passes a high threshold and leads the runner-up by a margin. Otherwise it lists the close candidates and asks. Thresholds are configurable.

**Pilot testing.** Tamil spelling variants and English transliterations are tested on actual pilot data: a labelled set of typed and spoken queries with the correct product, measuring top-one and top-three hit rates and the rate of wrong automatic selections, which must be near zero. A dedicated engine or database n-gram indexing is adopted only if this test shows the simple approach insufficient.

**AI use.** A language model may only choose or explain among candidates the service already retrieved. It cannot invent a product or query the database (F8).

**Reasoning.** Deterministic steps are explainable and testable, and measuring on real Tamil data avoids relying on a database feature we have not verified.

**Trade-offs.** Application-level scoring costs processing and cache memory. It needs tuning and alias review.

**Database implications.** Aliases (tenant, product, text, normalised text, language, source, status), normalised name and token columns, a unit-synonym table, and a search log for tuning that excludes sensitive content.

**API implications.** `GET /api/v1/search?q=&lang=&branch=` returns ranked candidates with the match reason and a decision flag, and alias create and approve endpoints.

**Future migration.** Swap the engine behind the port, add semantic retrieval as an extra retriever, add Malayalam as a locale.

**Change from v2.** n-gram is no longer the starting point, similarity ranking is application-level and grapheme-aware, pilot-data testing is mandatory, and close candidates always trigger a question.

## AD-10 Barcode scanner input

**Evidence:** F4. **Assumes:** A5. **Open:** Q8.

**Problem.** Scanners differ in how they connect and what they send, and the pilot scanner is unknown (F4). Two identical items scanned one after another is normal and must not be dropped, but a single scan must never be processed twice.

**Options.**

- Keyboard-wedge capture with timing and an end key.
- Browser serial or HID device APIs.
- Camera scanning.
- A native Android wrapper.

**Recommended approach.** Retain `BarcodeScannerInput` with USB HID, 2.4 GHz dongle HID, Bluetooth HID, camera and manual entry behind one interface.

**Repeated scans.** There is **no default suppression of repeated identical scans**. Scanning the same code twice in a row is processed twice. Input debouncing exists only to stop one physical scan from raising duplicate events, for example the same keystroke burst delivered through two browser events. It keys on event identity and timing within one burst, never on the code value.

**Prefix and suffix.** A scanner profile holds a configurable prefix to strip and a configurable suffix (Enter, Tab or custom characters) that ends a scan, plus a minimum length and the maximum gap between characters. Profiles can be saved per device or per tenant.

**Bluetooth modes.** A Bluetooth scanner in HID (keyboard) mode works in a PWA. A scanner in serial profile (SPP) mode does not, and must be switched to HID mode by its configuration barcodes. Setup guidance and the test plan name the difference, and browser serial or HID device APIs are not assumed.

**Camera and manual entry.** Camera scanning uses a pluggable decoder with the formats the shop actually uses, confirmed in Q8. Manual entry is always available.

**Test plan.** A matrix of device (Windows PC, Android phone, Android tablet) by scanner type (wired, dongle, Bluetooth HID, OTG, camera) by browser. Each cell tests: leading zeros preserved, rapid successive scans including identical ones, long codes, prefix and suffix handling, focus loss and recovery, on-screen keyboard behaviour on Android, and non-English keyboard layouts that can corrupt scanner output. The pilot's own scanner is tested first.

**Reasoning.** Keyboard-wedge covers most retail scanners with no special permission. Removing value-based suppression matches how a shop actually scans.

**Trade-offs.** Timing-based detection can misfire on slow scanners. Camera scanning is slower in poor light.

**Database implications.** Optional scanner profile settings and an optional scan event log (source, result, time).

**API implications.** The lookup and unknown-barcode endpoints of AD-01 serve every input mode, with no scanner-specific server logic.

**Future migration.** A native Android wrapper only if testing shows the PWA cannot read the pilot scanner reliably.

**Change from v2.** The repeated-scan suppression window is removed in favour of event-level debouncing, scanner prefix and suffix are configurable, the Bluetooth HID versus serial-profile distinction is explicit, and the test list now names leading zeros, rapid scans, focus loss and Android.

## AD-11 Shared-database multi-tenant architecture

**Evidence:** F5, F14. **Assumes:** A1, A6.

**Problem.** Many businesses share one platform with isolated data, and the first customer is a single small shop with a small team.

**Options.**

- One shared database and schema with a tenant key on every row.
- One schema or one database per tenant.
- One deployment per tenant.

**Recommended approach.** Retain one MySQL database with a shared schema. Every tenant-owned table has a mandatory `tenant_id`. Indexes lead with it. **Foreign keys and unique keys are composite and tenant-aware**: a child row references its parent by tenant and ID together, so a row cannot point at another tenant's row even by mistake. A small set of platform tables (tenants, plans, platform administrators, system configuration) has no tenant key. Source-system databases are external and unrelated.

The tenant is resolved once per request from the authenticated principal and never from a client value (AD-12). Data access goes through tenant-scoped repositories, which keeps a later move to per-tenant databases possible by routing on tenant.

**Reasoning.** It is the cheapest to run and change for a pilot-stage product, with one schema version. Isolation risk is handled in AD-12 rather than by multiplying databases.

**Trade-offs.** A heavy tenant can affect others. A scoping defect would cross tenants, which is why AD-12 layers its defences. Per-tenant backup and deletion need tooling.

**Database implications.** Tenants and tenant settings tables, conventions for non-null `tenant_id` and composite keys on every tenant table, and the primary key type and naming fixed in the ERD.

**API implications.** The tenant comes from the authenticated principal. A URL may carry a tenant slug for readability, but it must match the principal or the request is refused.

**Future migration.** A large or regulated tenant can move to its own database by routing on tenant. A per-tenant export supports offboarding.

**Change from v2.** Composite tenant-aware foreign keys and unique keys are stated explicitly, and platform tables are named as the only exception.

## AD-12 Tenant and branch isolation

**Evidence:** F14, F15. **Assumes:** A1.

**Problem.** In a shared database one missed condition exposes another tenant's or branch's data, and the ERP's own audit found exactly that class of defect (F15). A framework query filter is one layer, and a filter that is disabled, bypassed by raw SQL or forgotten in a background job fails silently.

**Options.**

- Manual tenant conditions in each query.
- An ORM filter alone.
- Several independent layers, none of them sufficient alone.

**Recommended approach.** **Doctrine filters are one layer, not the control.** Isolation rests on all of these together:

1. **Tenant-scoped repositories** are the only data access path. Each requires a tenant context and applies it, including for raw SQL, which goes through a scoped connection helper that demands the tenant. Architecture tests forbid direct entity-manager or connection use outside them.
2. **Authorization** decides both what the caller may do and which row they may touch. Policy checks run on the object, and branch access is enforced in one place.
3. **Background-job context.** Every queued message carries the tenant, and middleware restores it before the handler and clears it after. A handler with no tenant context refuses to run.
4. **Cache keys, search indexes and file paths** all carry the tenant, including offline-cache namespaces (AD-06).
5. **Security tests.** A two-tenant, two-branch fixture runs against every endpoint and every message handler and asserts no cross-tenant or cross-branch read or write. A query-inspection test fails the build if a tenant table is read without a tenant condition.
6. An object outside the caller's scope returns **404**, so existence is not revealed.

**The client never supplies authority.** A tenant or branch identifier sent by the client is never trusted for access. The tenant and permitted branches come from the authenticated principal. A client-supplied value is at most a request to narrow the view, validated against the principal.

Single-branch tenants have one internal default branch the interface hides. Owners may span branches. Staff and managers are limited to assigned branches. MySQL has no row-level security, so enforcement is in the application and its tests, a known limit.

**Reasoning.** Independent layers mean one mistake does not become a breach, and tests make the rule checkable.

**Trade-offs.** Discipline on raw SQL and extra test work. Platform support access needs its own audited path.

**Database implications.** User-to-branch assignment, role and permission tables with tenant scope, and tenant and branch IDs on every tenant-owned row.

**API implications.** No endpoint treats a client tenant ID as authority. Cross-branch owner views need an explicit all-branches scope and a permission.

**Future migration.** Per-tenant databases (AD-11) add a second boundary without changing these rules.

**Change from v2.** Filters are explicitly not relied on alone, tenant-scoped repositories, job context, cache keys, file paths and security tests are required, and client-supplied tenant IDs are never authority.

## AD-13 Price ownership, money and tax treatment

**Evidence:** F5, F12. **Assumes:** A7. **Open:** Q6, Q9, Q15.

**Problem.** Staff will quote what Natro Retail AI shows. It must be clear who owns a price, when it applied, how money is stored without rounding errors, and what the source said about tax, without us guessing.

**Options.**

- Price columns on the product, as in the ERP (F12).
- A separate price table with history.
- Natro Retail AI owns and edits prices.

**Recommended approach.** Retain **source-owned prices for v1** (F5) and the **separate price table with history**: tenant, product, optional branch, price type, amount, currency, tax treatment, source reference and times. A branch row overrides the tenant default, and the pilot fills only the default. Price types are those the source provides. MRP, selling and wholesale are candidates, not assumed. v1 has no price editing.

**Two different times.** Each price carries a **source effective time**, which the source supplied (nullable, and never inferred), and an **ingestion time** generated by Natro Retail AI when the price was committed. They are stored separately and labelled differently everywhere (AD-17).

**Decimal money.** Amounts use fixed-point decimal types in the database and decimal handling in the application, never floating point. Precision and scale are fixed in the ERD and must not be narrower than any confirmed source (the ERP uses two decimal places). Currency is stored on every amount. Rounding happens only for display and is never applied to stored values.

**Tax treatment preserved.** Each price records the source's tax treatment as reported: inclusive, exclusive or **unknown**. Unknown is a valid stored value and is not defaulted to either. Natro Retail AI never converts, adds or backs out tax and shows the price exactly as the source gave it. Where the source states a treatment, the interface can label it, and where it does not, the interface makes no tax claim. Q6 asks the source's behaviour.

**Field ownership.** Source-owned fields (name, price, unit, source barcodes) are updated by each import. Natro-owned fields (aliases, locally mapped barcodes, voice names, notes) are never overwritten by an import. Previous prices are kept as history.

**Reasoning.** Separating the two times and refusing to infer tax avoids showing a confident but wrong price.

**Trade-offs.** One more join per lookup, hidden by the offline catalogue. History grows with every change.

**Database implications.** Price table with history, decimal amount and currency, tax treatment, source effective time (nullable), ingestion time, run reference, and a connector-level field ownership definition.

**API implications.** Lookup returns the branch's price, its tax treatment as reported, and both times, with no write endpoint in v1.

**Future migration.** Ownership can flip per tenant later. Write-back only through an approved integration, never directly to a source database.

**Change from v2.** Source effective and ingestion times are separated, money is decimal, tax treatment is stored as reported with unknown as a valid value, and nothing about tax is assumed.

## AD-14 Stock as optional snapshot data

**Evidence:** F13, F6. **Open:** Q7.

**Problem.** A stock figure shown to staff must be trustworthy. A copy of a source's stock can be old, partial or wrong, and showing a stale zero can lose a sale.

**Options.**

- Always show stock when present.
- Never show stock.
- Show stock only under explicit reliability rules.
- Build a stock ledger in Natro Retail AI.

**Recommended approach.** Retain stock as **optional snapshot data**, hidden by default, with no movement ledger of our own. A snapshot holds tenant, branch, product, quantity (decimal, because loose goods sell by weight or volume), source time and reliability state.

The interface and API distinguish four states and never collapse them:

- **Zero:** the source reports a quantity of zero, within the freshness limit.
- **Unknown:** the source gave no figure. This is never shown as zero.
- **Stale:** a figure exists but is older than the tenant's limit. It may be shown with a clear warning or withheld, by tenant setting.
- **Hidden:** display is off for the tenant, or an administrator marked the data unreliable.

Negative quantities are shown as flagged anomalies, not hidden.

**Natro Retail ERP connector.** It reads **only the `stock` cache** (F13), using its `updated_at` as the source time. The connector's approved table list excludes `stock_ledger`, so the ledger is never read. The connector **never writes to the source stock ledger or the stock cache**, which is the ERP's single-writer rule. Read-only access is enforced by the controls in AD-03.

**Reasoning.** A wrong zero is worse than no figure, and owning a ledger would duplicate the hardest part of an ERP.

**Trade-offs.** Stock will often be blank in the pilot. Freshness limits need tuning with the owner.

**Database implications.** A stock snapshot table (tenant, branch, product, quantity, source time, ingestion time, state) and tenant stock-display and freshness settings.

**API implications.** Lookup returns a stock object with quantity, source time and state, never a bare number.

**Future migration.** Any decision for Natro Retail AI to own stock movements needs its own decision record that addresses the ERP's single-writer ledger rule first.

**Change from v2.** The four-state distinction (zero, unknown, stale, hidden) is explicit, and the ERP connector's read-only, cache-only scope is stated and enforced by an approved-table list.

## AD-15 Modular Symfony architecture and operations

**Evidence:** F5, F6. **Assumes:** A6. **Open:** Q11.

**Problem.** The product must grow without tangling, a small team must be able to run it, and background work (imports, syncs, voice) must fail visibly and safely.

**Options.**

- One unstructured application.
- A modular monolith with enforced boundaries and operational tooling.
- Microservices.

**Recommended approach.** Retain the **modular monolith**: one deployable Symfony app with modules **Platform**, **Access control**, **Catalogue**, **Search**, **Voice**, **Connectors**, **Import and sync**, **Audit**, and later **Reporting** and an **AI assistant** with controlled tools. Modules talk through application services and events, and architecture tests check the dependency rules. External dependencies (speech, search engine, key provider, file storage, file readers) sit behind ports. **No microservices are introduced.**

**Queue and job operations.**

- **Retries:** each message type has a bounded retry policy with increasing delay, and non-retryable errors skip retries.
- **Failed jobs:** messages that exhaust retries move to a failed-message store that platform operators can inspect, retry or discard, with every action audited.
- **Idempotency:** every handler is safe to run twice. Handlers use the idempotency keys of AD-07 and check state before acting.
- **Queue monitoring:** depth, age of the oldest message, throughput, failures and worker heartbeat are exposed to operators, and stuck work is detected and surfaced.
- **Tenant context:** every message carries its tenant (AD-12).

**Health checks.** A liveness endpoint, and a readiness endpoint covering database reachability, queue transport, private file storage, disk space, scheduler lag and worker heartbeat. Voice provider reachability is reported as informational so that a voice outage never marks the whole app unhealthy. Logs are structured with correlation IDs. Alert thresholds are configurable, and the notification channel is decided with hosting (Q11).

The database-backed queue transport suits the pilot and can be replaced by a dedicated broker without changing handlers.

**Reasoning.** A monolith suits the team size, and explicit retry, failure and health design turns silent background failures into visible ones.

**Trade-offs.** Boundaries need tooling and discipline. Operators need a view of failed jobs.

**Database implications.** One schema with module ownership fixed in the ERD, plus the queue transport tables, failed-message store and job heartbeat records.

**API implications.** One versioned `/api/v1` surface. Operations endpoints (health, queue, failed jobs) are restricted to platform operators and kept apart from tenant APIs.

**Future migration.** Voice or Search can later be extracted behind their ports. The queue transport can change without changing handlers.

**Change from v2.** Queue monitoring, retry and failed-job handling, idempotency rules and health checks are added. The decision against microservices is stated.

## AD-16 Security and privacy baseline

**Evidence:** F6, F7, F8. **Open:** Q12, Q13, Q16.

**Problem.** The system holds business pricing data, connector secrets, staff accounts and possibly voice data, and it is used remotely and on shared devices. Controls must stop attackers without letting attackers lock real owners out.

**Options.**

- Basic login and role checks.
- A defined baseline with layered controls.
- Enterprise controls (single sign-on, formal certification) from the start.

**Recommended approach.** Retain the v2 baseline and add the following.

**Retained.** Modern password hashing through Symfony's password hasher, HTTPS everywhere with strict transport security, same-site secure session cookies with CSRF protection, API tokens for machine clients, permission-based roles per tenant (owner, manager, staff to start) held in data, no cost or wholesale prices for staff, audited and time-bound platform-staff access, encrypted secrets (AD-03), encrypted and drilled backups, AI guardrails (no credentials or database access for a model, tenant-scoped tools, product text treated as data), and rate limits on voice and import endpoints.

**Offline authorization expiry and device revocation.** As in AD-06: a signed lease limits offline use, devices are registered, and an owner can revoke a device, with the cache wiped on the next reconnection.

**Throttling instead of permanent lockout.** Login protection uses rate limiting and progressive throttling per account, per address and per device, with increasing delays and automatic expiry. No account is permanently locked by failed attempts, because attackers could use that to lock out a real owner. Repeated failures notify the owner, and an optional second factor is available for owner and administrator roles.

**Credential and account recovery.** Two kinds are covered. For connector credentials, recovery follows AD-03: key escrow under split custody, tested restore, and the fallback of re-entering source credentials. For user accounts, recovery is by a time-limited single-use reset link, with the owner as recovery authority for staff and managers, and a documented identity-verification process through platform support for owners. There are no knowledge-based security questions. Every recovery is audited and notifies the account holder.

**Transcript retention controls.** Audio is not retained (AD-04). Tenants choose whether transcript text is stored at all and for how long, from 0 to 90 days, with a proposed default of 7 days. Expiry is enforced by a scheduled purge, and purges are logged.

**Audit-log retention and access.**

- The log is append-only, and the application database user has no update or delete rights on it. Tamper evidence through chained hashes is an option.
- Retention is configurable per tenant with a platform minimum (proposed: 12 months, subject to review). Older entries are archived rather than silently dropped, and purges are themselves recorded.
- Owners see their tenant's log, managers see a limited view, and staff see none. Platform staff access is separately logged and reviewed.
- Secrets and full transcripts never appear in audit entries.

Applicable Indian data-protection obligations are to be reviewed with counsel. This document makes no legal assessment.

**Reasoning.** Throttling resists guessing without creating a denial-of-service lever, and tenant-set retention keeps sensitive data short-lived.

**Trade-offs.** More settings to explain to shop owners, and an archive process for old audit entries.

**Database implications.** Audit log with retention and archive markers, throttling state, device registry and lease records, recovery request records, and transcript expiry times.

**API implications.** Authentication endpoints with progressive throttling, device and lease endpoints, account recovery endpoints, an owner-visible audit query endpoint with role-limited views, and security headers on every response.

**Future migration.** Single sign-on, enforced second factor, per-tenant keys and independent security assessment.

**Change from v2.** Offline lease and device revocation, progressive throttling in place of permanent lockout, credential and account recovery, transcript retention controls and stronger audit retention and access rules are added.

## AD-17 Source data provenance and freshness (new)

**Evidence:** F3, F5, F13. **Assumes:** A9. **Open:** Q2, Q4, Q9, Q14.

**Problem.** Staff act on prices and stock they see, so every value must be traceable to where it came from, and the system must say how old it is. Times from different clocks are easy to confuse: the time a source says a price took effect, the time we ingested it and the time a device synced are three different facts.

**Options.**

- One "last updated" time per record.
- Separate, labelled times with explicit provenance.

**Recommended approach.** Every catalogue value carries provenance and is described with the separate times below. Provenance fields are nullable where the source may not provide them, and they are never filled by inference.

| Concept | Meaning | Generated by | Reliability |
| --- | --- | --- | --- |
| Source system identity | Which connector or file source the value came from, within the tenant | Natro Retail AI, from configuration | Trusted |
| Source record identity | The source's own ID for the record (external mapping, AD-08) | The source | As good as the source |
| Import or sync run identity | The run that wrote the value, with its type, snapshot verification and file checksum | Natro Retail AI | Trusted |
| Source effective time | When the source says the value applies or last changed, if it supplies one (Q14) | **The source** | Nullable, never inferred |
| Source data as-of time | When the source's extract was produced. Recorded with how we know: read from the source, declared by the administrator, or taken from file metadata and marked unverified | Source, administrator or file | Labelled by origin |
| Ingestion time | When Natro Retail AI committed the value | **Natro Retail AI** (server, UTC) | Trusted |
| Catalogue version | A per-tenant counter that increases on every committed change batch | **Natro Retail AI** | Trusted |
| Device synchronisation time | When a device last completed a sync, as observed by the server | **Natro Retail AI** (the device clock is not trusted) | Trusted when server-observed |

**Price change history.** Price rows are append-only. A change adds a row and closes the previous one, recording the run, source effective time (if any) and ingestion time. The interface shows "changed" using the source effective time only when the source supplied one, and otherwise shows the ingestion time with a different label. It never presents an ingestion time as though the source had stated it.

**Data freshness status.** Freshness is computed from the **source data as-of time**, against tenant-configurable limits, as fresh, ageing, stale or unknown. Ingestion time and device sync time do not make old source data fresh: a device that synced a minute ago with a week-old export shows a week-old price. If no as-of time is known, status is unknown, not fresh. Limits are set once the owner states how often prices change (Q9).

**Offline stale-price warnings.** The device stores source as-of time with each price and evaluates freshness locally while offline. The warning is shown in words as well as colour, and it names the source data time. When the lease is near expiry, or the device clock looks wrong, the device says so (AD-06). The device sync time is shown separately and does not alter the freshness status.

**Reasoning.** Separate names and labelled origin prevent the most damaging mistake: believing a price is current because the app recently synced.

**Trade-offs.** More columns and more explanation in the interface. Some sources will provide no effective time, and the status for them is honestly unknown or based on administrator-declared times.

**Database implications.** Source connection and run references on every ingested value, nullable source effective time and as-of time with an origin tag, ingestion time, catalogue version counters per tenant and branch, append-only price history, and device sync records.

**API implications.** Lookup and catalogue responses carry source effective time (nullable), source as-of time with its origin, ingestion time, catalogue version, and a computed freshness status, and field names make the origin of each time unmistakable.

**Future migration.** Connectors with change feeds supply real effective times, and the same fields hold them. Incremental sync adds per-record source cursors.

**Change from v2.** This decision is new. It collects the provenance, price history, catalogue version and freshness rules that were spread across v2 and separates source-generated from Natro-generated times.

## Updated architecture diagram

```text
CLIENT: responsive PWA (desktop and Android)
  Barcode scan | Text search | Voice | Offline catalogue with lease | Owner view
        |  HTTPS, /api/v1
        v
SYMFONY MODULAR MONOLITH (one deployable app)                      EXTERNAL
  Access control   | Catalogue (barcodes, provenance) | Voice gateway ---> Speech providers (tenant-approved)
  Import and sync  | Search (normalise and rank)      | Connectors   <--- Key store (KEK, split custody)
  Async worker     | Audit log (append-only)          | AI assistant - -> LLM provider (tools only, no DB)
        ^ read-only          |  tenant-scoped queries      |  uploads     (dashed = optional or future)
        |                    v                             v
SOURCE SYSTEMS          NATRO RETAIL AI DATABASE        PRIVATE FILE STORAGE
  Excel or CSV (pilot)    one shared schema               uploaded exports, originals
  Generic MySQL (RO)      composite tenant keys           tenant paths, no web access
  Natro ERP stock cache   staging, audit, provenance      retention policy
  REST API (future)
```

New in v3: private file storage for uploads, device and lease handling in access control, retry and health in the async worker, tenant-approved speech providers, and allow-listed, read-only connector queries.

## Revised database-domain overview

This is a conceptual grouping of data, not an ERD. It names domains and their main concepts so the ERD stage can start from agreed boundaries. Table names, keys and column types are decided in the ERD. Every domain except Platform is tenant-scoped with composite tenant-aware keys (AD-11).

| Domain | Main concepts | Decisions | Notes |
| --- | --- | --- | --- |
| Platform and tenancy | Tenants, tenant settings, plans, platform operators | AD-11, AD-15 | The only non-tenant-scoped domain. Holds voice mode, freshness limits, lease length, retention settings and reconciliation thresholds as tenant settings. |
| Identity and access | Users, branch assignments, roles and permissions, throttling state, recovery requests, API tokens | AD-12, AD-16 | Branch access is data. A default branch exists for single-branch tenants. |
| Devices and offline leases | Device registry, leases, revocations, device sync records | AD-06, AD-16, AD-17 | Server-observed sync times. Revocation checked on reconnection. |
| Catalogue | Products, product barcodes, aliases, optional category and brand text as supplied, unit of sale as supplied | AD-01, AD-09 | Barcodes are text with a generated active-key unique index. Source-owned and Natro-owned fields are marked separately. |
| Pricing | Price rows with history, tax treatment, source effective time, ingestion time | AD-13, AD-17 | Decimal amounts with currency. Branch rows optional and empty in the pilot. |
| Stock snapshots | Quantity, state, source time, ingestion time | AD-14 | Optional. Never a ledger. |
| Sources and connectors | Source connections, capabilities, approved tables and columns, field ownership, encrypted credentials, key versions, permission verification status | AD-03, AD-13 | Credentials are write-only. Recovery relies on escrowed master key and re-entry fallback. |
| Identity mapping | External entity mappings, identity conflict queue, merge and split log | AD-08, AD-01 | No automatic fuzzy merging. History is append-only. |
| Import and sync | Import files (private storage references), runs, verification results, mapping templates, staging rows, selections, row errors, field-level change journal, entity versions | AD-02, AD-07 | Runs carry snapshot type, scope, checksums and drop metrics. Staging is purged on a schedule. |
| Search | Normalised search text, token columns, unit-synonym table, search events | AD-09 | Search events exclude sensitive content and exist for tuning. |
| Voice | Provider configuration, provider privacy profiles, tenant approvals, voice events with optional expiring transcripts | AD-04, AD-05 | No audio storage. |
| Audit and operations | Audit log, failed-message store, job heartbeats, retention and archive markers | AD-02, AD-15, AD-16 | The audit log is append-only. Operations tables are for platform operators only. |

## Updated risk register

Likelihood and impact are qualitative judgements (low, medium, high) for review, not measurements.

| ID | Risk | Likelihood | Impact | Mitigation | Decision |
| --- | --- | --- | --- | --- | --- |
| R1 | The pilot export has no stable product code, so barcode is the only key and a barcode correction looks like a delete plus an add. | Medium | Medium | Conflict queue, merge and split with audit, barcode keyed pilot flagged as known risk. | AD-08 |
| R2 | A partial or filtered export is treated as a full catalogue and live products are hidden. | Medium | High | Verified full snapshots, scope match, row-count and checksum checks, large-drop hold, baseline run, audit. | AD-02 |
| R3 | Tamil text is corrupted by a wrong encoding during import. | Medium | High | Strict decoding, candidate encodings with Tamil preview, NFC normalisation, mojibake warnings. | AD-07 |
| R4 | Barcodes lose leading zeros or become scientific notation in XLSX. | Medium | High | Text-only handling, numeric-cell warnings, scientific-notation errors, explicit audited padding rule. | AD-01 |
| R5 | Two writers claim the same barcode at the same moment. | Low | Medium | Database unique index on active barcodes, savepoints per row, conflict queue. | AD-01 |
| R6 | Tamil speech recognition is not good enough on the pilot's real speech. | Medium | Medium | Provider-independent gateway, benchmark by product hit rate, scan and text always available. | AD-04 |
| R7 | Voice audio goes to a provider whose privacy behaviour the tenant has not accepted. | Low | High | Provider privacy profiles, tenant approval, no silent failover, audio not retained. | AD-04, AD-05 |
| R8 | The pilot scanner is in serial-profile mode or behaves unexpectedly on Android. | Medium | Medium | HID versus serial guidance, configurable prefix and suffix, test matrix with the pilot scanner first, camera fallback. | AD-10 |
| R9 | A stale price is quoted offline. | Medium | High | Source data time shown separately, freshness status from source time, offline warnings in words, lease expiry. | AD-06, AD-17 |
| R10 | A lost or shared device exposes cached catalogue data. | Medium | Medium | Authorization lease, scoped cache, wipe on logout, device revocation, no cost prices cached. | AD-06, AD-16 |
| R11 | Data leaks across tenants or branches through unscoped queries, jobs, caches or files. | Low | High | Tenant-scoped repositories, job context, scoped cache keys and paths, composite keys, isolation test suite, 404 for out-of-scope objects. | AD-11, AD-12 |
| R12 | The master key is lost or exposed. | Low | High | Split-custody escrow, tested recovery drill, key versions kept, rotation runbook, re-entry fallback. | AD-03 |
| R13 | A source database account labelled read-only can in fact write, or its grants cannot be read. | Medium | High | Dedicated credentials, engine-neutral inspector, unverified status with owner confirmation, allow-listed SELECT-only queries, read-only transactions. | AD-03 |
| R14 | Background jobs fail unnoticed and the catalogue goes stale. | Medium | High | Retry policy, failed-message store, queue and heartbeat monitoring, health checks, run-level alerts. | AD-07, AD-15 |
| R15 | An attacker locks the owner out of their account by failed logins. | Medium | Medium | Progressive throttling, no permanent lockout, owner notification, recovery process. | AD-16 |
| R16 | The hosting database lacks generated-column support for the barcode unique index. | Low | Medium | Active-barcode registry table fallback with the same unique key. | AD-01 |
| R17 | Similar product names lead to a wrong automatic selection. | Medium | High | Auto-select only with a high score and margin, otherwise ask, wrong-selection rate measured on pilot data, no LLM-invented products. | AD-09 |
| R18 | Browser storage is cleared or limited on staff devices. | Medium | Low | Atomic snapshot, full re-sync on version gap, storage checks in the device test plan. | AD-06 |
| R19 | The source states no tax treatment and staff assume one. | Medium | Medium | Tax treatment stored as reported with unknown allowed, no conversion, no tax claim when unknown. | AD-13 |
| R20 | Speech or import usage drives unexpected cost or load. | Low | Medium | Rate limits, per-tenant settings, usage metrics. | AD-16, AD-15 |

## Updated blockers

The canonical schema is source-agnostic: staging keeps raw rows as given, provenance fields are nullable, and identity runs through a mapping table. A missing customer answer therefore does not block designing it. Blockers are grouped by what they actually stop.

### A. Required before the conceptual ERD

| ID | Blocker | Why | Needed from |
| --- | --- | --- | --- |
| A1 | Sections 17 onward of the master prompt (F9), including the proposed database structure | The ERD must reconcile with the stated structure and any later requirements | Trigon |
| A2 | Apex Neo's final review of this version, including the primary key type, naming conventions, timestamp and money types, and the connector interface shapes | These conventions apply to every table | Apex Neo |

No customer answer is in class A.

### B. Required before final source mapping

These shape the mapping from the pilot's export into the canonical model. They do not change the canonical model itself.

| ID | Blocker | Affects | Needed from |
| --- | --- | --- | --- |
| B1 | A real pilot export and its format, CSV or XLSX (DI-1, Q2), with encoding and whether Tamil text appears | Reader adapter, encoding rules, column mapping | Pilot customer |
| B2 | Billing software name, version and vendor, and whether its database may be read (Q1) | Whether a database connector is possible later | Pilot customer |
| B3 | Stable product code, and multiple barcodes per product (Q3, Q5) | External mapping keys, barcode handling | Pilot customer |
| B4 | Full or partial export, declared scope or row count, inactive flag (Q4) | Snapshot verification and reconciliation rules | Pilot customer |
| B5 | Price columns, tax statement and price basis for loose goods (Q6, Q15) | Price types, tax treatment values | Pilot customer |
| B6 | Per-record last-modified or effective date (Q14) | Whether source effective time can be filled | Pilot customer |
| B7 | Stock in the export and its trustworthiness (Q7) | Whether stock snapshots are used in the pilot | Pilot customer |

### C. Required before pilot go-live

| ID | Blocker | Affects | Needed from |
| --- | --- | --- | --- |
| C1 | Scanner brand, model and mode, then the compatibility test (Q8) | Scanner profile, formats, test sign-off | Pilot customer |
| C2 | Devices, browsers and internet reliability (Q10) | Offline defaults, device test plan | Pilot customer |
| C3 | Hosting target, database version and speech budget (Q11) | Barcode index technique (A8), deployment, provider choice | Trigon |
| C4 | Voice privacy decision and transcript retention (Q13), and provider benchmark result | Voice enablement and provider approval | Trigon with pilot customer |
| C5 | Price change frequency and freshness limits (Q9) | Freshness thresholds and lease length | Pilot customer |
| C6 | Who runs imports (Q12) | Training, permissions, monitoring ownership | Trigon with pilot customer |
| C7 | Key-recovery custodians and a completed recovery drill (Q16) | AD-03 operating readiness | Trigon |
| C8 | Security and privacy review of proposed defaults: 72-hour lease, 7-day transcripts, 12-month audit retention, absence and drop thresholds | Final default values | Trigon security review |
| C9 | Tamil search benchmark on pilot data and the wrong-automatic-selection rate | Search thresholds | Trigon with pilot data |

## Change summary from v2 to v3

The approved architecture is unchanged. These are the corrections applied.

| Decision | v2 | v3 |
| --- | --- | --- |
| AD-01 Barcodes | Tenant uniqueness with branch exceptions | Tenant-wide active uniqueness only, many barcodes per product, branch scope deferred. Enforcement by generated active key and unique index, leading-zero handling, transactional conflict handling. |
| AD-02 Disappearance | Absence after two full snapshots | Absence counts only after verified full snapshots: scope match, row count, checksums, large-drop hold. Thresholds configurable. All actions audited. |
| AD-03 Credentials | Envelope encryption and KeyProvider | Adds master-key recovery and DR, rotation and rewrapping, dedicated read-only credentials, engine-neutral permission checks and allow-listed SELECT-only queries. |
| AD-04 Voice | Provider gateway, cloud first | Cloud is the initial path. Provider privacy profiles with tenant approval and no silent switching. Audio not retained, minimal transcripts, voice failure never blocks scan or text. |
| AD-05 Fallback | Automatic browser fallback | Browser fallback is tenant-enabled, off by default, visibly announced. No offline voice in v1. |
| AD-06 Offline | Snapshot, cache clearing | Adds authorization lease (proposed 72 hours), user, tenant and branch scoping, wipe on logout and tenant switch, device revocation, atomic snapshot replacement, separate source and device times. |
| AD-07 Import | Staging pipeline | Adds private storage, formula and encoding handling, explicit selection with first-N as a convenience, version-checked field-level rollback, idempotent retries, operational monitoring. |
| AD-08 Identity | Mapping and merge log | Adds the identity conflict queue, a ban on fuzzy automatic merging, and merge and split audit history. |
| AD-09 Search | MySQL n-gram first | Deterministic steps with application-level, grapheme-aware similarity ranking. n-gram only after benchmarking on pilot data. Clarification when candidates are close. |
| AD-10 Scanners | Duplicate-scan window | No suppression of identical scans. Event-level debouncing only. Configurable prefix and suffix. Explicit HID versus serial profile and expanded tests. |
| AD-11, AD-12 Tenancy | Shared database, Doctrine filter | Composite tenant-aware keys and layered isolation: scoped repositories, authorization, job context, cache and file scoping, tests. Client tenant IDs never authority. |
| AD-13 Prices | Price table | Separates source effective time from ingestion time, decimal money, tax treatment as reported with unknown allowed. |
| AD-14 Stock | Snapshot data | Zero, unknown, stale and hidden are distinct. ERP connector reads only the stock cache and never the ledger. |
| AD-15 Symfony | Modular monolith | Adds queue monitoring, retries, failed-job handling, idempotency, health checks. No microservices. |
| AD-16 Security | Baseline | Adds offline expiry and revocation, progressive throttling instead of permanent lockout, credential and account recovery, transcript retention controls, audit retention and access rules. |
| AD-17 Provenance | Not present | New decision on source identity, run identity, source and ingestion times, price history, catalogue version, device sync time and freshness. |
| Blockers | One list, 11 items | Three classes (A before conceptual ERD, B before final source mapping, C before go-live). Class A has no customer dependency. |
| Register and risks | 15 facts, 7 assumptions, 13 questions | 16 facts, 9 assumptions, 16 questions tagged by class, plus a 20-item risk register and a domain overview. |
