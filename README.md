# Laravel Financial Posting Engine — Invoice & Credit Note Demo

A portfolio-grade **Laravel 13 + MySQL 8.0 (InnoDB)** financial posting engine demonstrating real-world invoice issuance, VAT calculation (`ROUND_HALF_UP` in integer minor units), categorized operational Sub-Ledger posting, full credit note reversals, three-layer duplicate posting prevention using **MySQL virtual generated columns + composite unique indexes**, InnoDB row-level concurrency control, idempotent issuance (`Idempotency-Key`), an append-only audit trail, native Arabic RTL PDF/Print/CSV exports, and an Arabic-first RTL Blade + Tailwind CSS interface.

---

## Important Architectural & Scope Notice

- **Categorized Operational Sub-Ledger (Not a Full Double-Entry GL):** The persisted financial engine stores categorized financial movements (`posting_batches` and `posting_lines`) linked to the Chart of Accounts via `account_code` and `cost_center`. It is **not** a complete Double-Entry General Ledger / Trial Balance system.
- **Illustrative Debit / Credit View Only:** Account `1130` (*Accounts Receivable*) is **never** persisted in `posting_lines` to simulate a debit entry. All Debit / Credit tables in the UI and API are **read-only illustrative accounting interpretations** derived dynamically from the document and its persisted Sub-Ledger movements (`is_illustrative_only: true`, `persisted_as_gl: false`).
- **No ZATCA Compliance / Signing:** This demonstration does **not** implement ZATCA Phase 1/2 integration, UBL XML generation, QR TLV encoding, cryptographic stamping, or production tax authority reporting.

---

## 1. Project Overview

This system models a clean operational billing and financial posting pipeline in **SAR** (integer halalas):

1. Create customers and multi-line draft invoices with explicit `account_code`, `cost_center`, and explicit `tax_treatment`.
2. Recalculate and validate all line totals and VAT (`ROUND_HALF_UP`, configurable rate, 15% default) on the backend using integer arithmetic — zero floating-point math.
3. Issue invoices atomically inside a MySQL InnoDB transaction with row-level locking (`SELECT ... FOR UPDATE`), generating immutable Sub-Ledger movements.
4. Track owner pass-through liabilities (`2190`, `is_passthrough = true`) separately and exclude them from Net Revenue reporting.
5. Issue full credit notes linked to issued invoices, posting new negative reversal movements while leaving original invoices and historical movements untouched.
6. Guarantee zero duplicate postings across retries, replays, and concurrent requests via Business Logic + MySQL Generated-Column Unique Indexes + Savepoint Recovery + `Idempotency-Key`.
7. Trace every financial movement back to its originating document (`source_type`, `source_id`, `invoice_id`, `posting_batch_id`) and audit every financial lifecycle event without logging sensitive PII.

---

## 2. Architecture Explanation

### System Architecture Diagram

```mermaid
flowchart LR
    UI["Arabic RTL Blade UI + JSON API"] --> REQ["Form Requests & Policies"]
    REQ --> IDEM["IdempotencyService (SHA-256 + Unique Key)"]
    IDEM --> INVSVC["InvoiceIssuanceService"]
    REQ --> CNSVC["CreditNoteIssuanceService"]

    INVSVC --> CALC["InvoiceCalculationService (Integer Minor Units / ROUND_HALF_UP)"]
    INVSVC --> POST["FinancialPostingService (3-Layer Duplicate Protection)"]
    CNSVC --> POST

    POST --> DB[("MySQL 8.0 InnoDB")]
    INVSVC --> AUDIT["AuditTrailService (Sanitized Append-Only Log)"]
    CNSVC --> AUDIT
    IDEM --> AUDIT

    DB --> DASH["FinancialDashboardService (Excludes Pass-Through from Revenue)"]
    DB --> INTERP["AccountingInterpretationService (Read-Only Debit/Credit View)"]
```

### Repository Structure (`backend/` & `frontend/`)

```text
.
├── backend/                     # Laravel 13 PHP backend, MySQL 8.0 migrations, Services, Policies, API, Tests
│   ├── app/
│   ├── config/                  # config/view.php resolves Blade views from ../frontend/views
│   ├── database/
│   ├── public/                  # Compiled Vite assets are emitted to backend/public/build
│   ├── routes/
│   └── tests/
├── frontend/                    # Arabic RTL Blade views, Tailwind CSS v4, Vite 8
│   ├── views/
│   ├── css/
│   ├── js/
│   ├── package.json
│   └── vite.config.js
├── docker/
└── docker-compose.yml
```

### Clean Layer Separation

| Layer | Directory | Responsibility |
|---|---|---|
| Domain Enums | `backend/app/Enums/` | Explicit document states, account categories, tax treatments, source types, audit events |
| Value Helpers | `backend/app/Support/Money.php` | Float-free parsing (`parseToMinor`), `ROUND_HALF_UP` via `bcmath`, SAR formatting |
| Domain Exceptions | `backend/app/Exceptions/` | Explicit HTTP-mapped financial errors (`409` conflicts, `422` invalid state, `403` immutability) |
| Services | `backend/app/Services/` | `InvoiceCreationService`, `InvoiceCalculationService`, `InvoiceIssuanceService`, `CreditNoteIssuanceService`, `FinancialPostingService`, `IdempotencyService`, `AccountingInterpretationService`, `FinancialDashboardService`, `FinancialDocumentPdfService`, `FinancialCsvExportService`, `AuditTrailService`, `DocumentNumberGenerator` |
| Validation & Auth | `backend/app/Http/Requests/`, `backend/app/Policies/` | Form Requests & domain state Policies |
| Controllers | `backend/app/Http/Controllers/` | Thin Web, Export & REST API (`v1`) controllers — zero financial math |
| Presentation | `frontend/views/`, `frontend/css/`, `frontend/js/` | Arabic-first RTL Blade views styled with Tailwind CSS v4 & Vite 8 |

---

## 3. Database Schema & MySQL 8.0 Integrity Guarantees

### Seeded Chart of Accounts (`accounts`)

| Account Code | Account Name (EN) | Account Name (AR) | Category | Sub-Ledger Role |
|---|---|---|---|---|
| `1130` | Accounts Receivable | الذمم المدينة (العملاء) | Asset | **Illustrative Debit/Credit view only** (never persisted in `posting_lines`) |
| `2170` | Output VAT | ضريبة القيمة المضافة المستحقة | Liability | Auto-generated from taxable line VAT |
| `2190` | Property Owner Payables | مستحقات ملاك العقارات (مبالغ عابرة) | Liability | Pass-through (`is_passthrough = true`), excluded from revenue |
| `4210` | Property Management Fees | رسوم إدارة العقارات | Revenue | Operational revenue |
| `4320` | Commercial Rental Revenue | إيرادات التأجير التجاري | Revenue | Operational revenue |
| `4420` | Other Revenue | إيرادات أخرى | Revenue | Operational revenue |

### Core Tables & MySQL 8.0 Constraints

- **`customers`** — Customer directory (`code` unique, name, optional VAT number & contact details).
- **`document_sequences`** — Row-locked atomic counters for unique document numbers (`INV-YYYY-00001`, `CN-YYYY-00001`, `PB-YYYY-00001`, `CUST-0001`).
- **`invoices`** & **`invoice_lines`** — Monetary columns stored as `BIGINT` minor units (`*_minor`), with **MySQL 8.0.16+ `CHECK` constraints** enforcing positive quantity/unit prices and `total_minor = subtotal_minor + vat_total_minor`.
- **`credit_notes`** — Full credit notes referencing `invoices.id`. Because MySQL does not support partial unique indexes (`WHERE status = 'issued'`), uniqueness is enforced with a **virtual generated column + composite unique index**:
  ```sql
  ALTER TABLE credit_notes
  ADD COLUMN issued_lock TINYINT UNSIGNED
  GENERATED ALWAYS AS (IF(status = 'issued', 1, NULL)) VIRTUAL;

  CREATE UNIQUE INDEX credit_notes_unique_issued_invoice_idx
  ON credit_notes (invoice_id, issued_lock);
  ```
- **`posting_batches`** — Posting batch header (`source_type`, `source_id`, `invoice_id`, `status`, `posted_at`, `deleted_at`). Because MySQL treats `NULL` values as distinct in `UNIQUE` indexes, active-only uniqueness across soft deletes is enforced via a **virtual generated column + composite unique index**:
  ```sql
  ALTER TABLE posting_batches
  ADD COLUMN active_flag TINYINT UNSIGNED
  GENERATED ALWAYS AS (IF(deleted_at IS NULL, 1, NULL)) VIRTUAL;

  CREATE UNIQUE INDEX posting_batches_unique_active_source_idx
  ON posting_batches (source_type, source_id, active_flag);
  ```
  - Active row (`deleted_at IS NULL`) → `active_flag = 1` → duplicate `(source_type, source_id, 1)` is rejected by InnoDB (`Error 1062`).
  - Audited voided/soft-deleted row (`deleted_at IS NOT NULL`) → `active_flag = NULL` → history stays preserved while allowing a single active recovery batch if ever needed.
- **`posting_lines`** — Immutable categorized Sub-Ledger movements (`account_code`, `amount_minor`, `cost_center`, `is_passthrough`, `source_type`, `source_id`, `invoice_id`, `posting_batch_id`), guarded at **both** the Eloquent model layer (`ImmutableFinancialRecordException`) **and** MySQL `BEFORE UPDATE` / `BEFORE DELETE` triggers (`trg_prevent_posting_line_update` and `trg_prevent_posting_line_delete` raising `SQLSTATE '45000'`).
- **`idempotency_keys`** — Unique `idempotency_key`, `operation`, SHA-256 `request_hash`, `status`, stored `response_code` & JSON `response_body`.
- **`audit_logs`** — Append-only JSON audit trail (`event_type`, `entity_type`, `entity_id`, `actor`, sanitized `metadata`, `occurred_at`).

---

## 4. Invoice Lifecycle

1. **Draft Creation (`InvoiceCreationService`)**: Validates lines, enforces explicit `tax_treatment` (including on pass-through `2190` lines), calculates line net/VAT/gross in halalas, assigns a unique `invoice_number`, saves `status = draft`, and logs `invoice_created`. Zero financial postings are created while in draft.
2. **Atomic Issuance (`InvoiceIssuanceService`)**:
   - Opens `DB::transaction(..., attempts: 3)`.
   - Locks the invoice row with `SELECT ... FROM invoices WHERE id = ? FOR UPDATE`.
   - If already `issued`, retrieves the existing active `PostingBatch`, logs `duplicate_posting_attempt`, and returns safely without creating new movements.
   - Recalculates and verifies every line and VAT calculation on the backend (`InvoiceCalculationService`).
   - Calls `FinancialPostingService::postInvoice()` to create one `PostingBatch` and categorized `PostingLine` records (`4xxx`/`2190` + `2170`).
   - Updates `status = issued`, `issued_at`, and verified totals.
   - Logs `posting_batch_generated` and `invoice_issued`, then commits.

---

## 5. Credit Note Lifecycle

1. **Validation**: Must reference an **issued** invoice (`draft` invoices are rejected with `InvalidDocumentStateException`), requires a non-empty `reason`, and rejects invoices already credited (`DuplicateCreditNoteException`).
2. **Deterministic Lock Ordering**: Inside `DB::transaction()`, `CreditNoteIssuanceService` always locks the parent `Invoice` row **first**, then the `CreditNote` row, preventing lock-order deadlocks.
3. **Immutable Reversal**: Generates new negative `PostingLine` rows by negating each line of the original invoice's `PostingBatch` (`-$line->amount_minor`) with `source_type = credit_note`, `source_id = credit_note.id`, and `invoice_id = invoice.id`.
4. **Original History Preserved**: Original invoice totals, lines, and posting records are **never** updated or deleted. Only `invoice.credit_status` transitions from `none` to `credited`.

---

## 6. Posting Workflow Diagram

```mermaid
sequenceDiagram
    participant Client
    participant API as Controller
    participant Idem as IdempotencyService
    participant Issue as InvoiceIssuanceService
    participant Post as FinancialPostingService
    participant DB as MySQL 8.0 InnoDB

    Client->>API: POST /api/v1/invoices/{id}/issue (Idempotency-Key)
    API->>Idem: execute(key, operation, fingerprint)
    Idem->>DB: BEGIN + SAVEPOINT -> INSERT idempotency_keys
    alt Key exists (1062 Duplicate entry)
        DB-->>Idem: ROLLBACK TO SAVEPOINT
        Idem->>DB: SELECT ... FOR UPDATE idempotency_keys
        alt Hash mismatch
            Idem-->>Client: HTTP 409 IDEMPOTENCY_CONFLICT
        else Hash matches & completed
            Idem-->>Client: HTTP 200 Cached Response (X-Idempotent-Replayed: true)
        end
    else New key reserved
        Idem->>Issue: issue(invoiceId)
        Issue->>DB: SELECT ... FROM invoices WHERE id = ? FOR UPDATE
        Issue->>Issue: Recalculate & verify VAT (ROUND_HALF_UP)
        Issue->>Post: postInvoice(invoice)
        Post->>DB: SAVEPOINT -> INSERT posting_batches (active_flag generated unique index)
        Post->>DB: INSERT posting_lines (4420: +100000, 2170: +15000)
        Issue->>DB: UPDATE invoices SET status = 'issued'
        Idem->>DB: UPDATE idempotency_keys SET status = 'completed' + COMMIT
        Idem-->>Client: HTTP 200 Issued + PostingBatch
    end
```

---

## 7. Example Financial Calculations

### Standard Taxable Invoice (Backend Services)

| Item | Account | Tax Treatment | Net (SAR) | VAT 15% (SAR) | Total (SAR) |
|---|---|---|---:|---:|---:|
| Backend Services | `4420` | `taxable` (1500 bps) | 1,000.00 (`100000`) | 150.00 (`15000`) | 1,150.00 (`115000`) |

- **Persisted Sub-Ledger Movements (`posting_lines`) — Invoice Issuance:**
  - `4420` (Other Revenue): `+100000` (`+SAR 1,000.00`)
  - `2170` (Output VAT): `+15000` (`+SAR 150.00`)
- **Persisted Sub-Ledger Movements (`posting_lines`) — Full Credit Note Reversal:**
  - `4420` (Other Revenue): `-100000` (`-SAR 1,000.00`)
  - `2170` (Output VAT): `-15000` (`-SAR 150.00`)
- **Read-Only Illustrative Debit / Credit View — Invoice:**
  - Debit `1130 – Accounts Receivable`: `SAR 1,150.00`
  - Credit `4420 – Other Revenue`: `SAR 1,000.00`
  - Credit `2170 – Output VAT`: `SAR 150.00`
- **Read-Only Illustrative Debit / Credit View — Credit Note:**
  - Debit `4420 – Other Revenue`: `SAR 1,000.00`
  - Debit `2170 – Output VAT`: `SAR 150.00`
  - Credit `1130 – Accounts Receivable`: `SAR 1,150.00`

### Integer `ROUND_HALF_UP` Example

VAT is computed via `bcmath` exact rational arithmetic over basis points (`1500 / 10000`):

- `30` halalas (SAR 0.30) × `15%` = `4.5` halalas → remainder `5000 * 2 >= 10000` → rounds **UP** to **`5` halalas** (SAR 0.05), strictly following `ROUND_HALF_UP` rather than banker's rounding (`ROUND_HALF_EVEN`).

### Pass-Through Owner Payables (`2190`)

- Lines mapped to `2190` require `is_passthrough = true` **and** an explicit `tax_treatment` (`out_of_scope`, `exempt`, `zero_rated`, or `taxable`).
- Dashboard Net Revenue queries strictly filter `accounts.category = 'revenue' AND posting_lines.is_passthrough = false`, excluding `2190` from company revenue while surfacing Owner Payables in their own KPI card.

---

## 8. Idempotency Strategy

- Clients supply an `Idempotency-Key` HTTP header (or `idempotency_key` form field on the UI).
- `IdempotencyService` stores the key in `idempotency_keys` (unique index on `idempotency_key`) together with a deterministic SHA-256 `request_hash` over `(operation, canonicalized payload)`.
- **Identical retry:** Returns the original `response_code` and `response_body` with header `X-Idempotent-Replayed: true` without re-invoking `InvoiceIssuanceService`.
- **Payload mismatch (`409 Conflict`):** Reusing the same key for a different invoice or different payload returns HTTP `409` (`IDEMPOTENCY_CONFLICT`) and records an `idempotency_conflict` audit log entry.
- **Concurrent identical retries:** InnoDB's unique index blocks the second transaction until the first commits; the second transaction catches MySQL `1062` inside its savepoint, locks the committed row, validates the hash, and replays the exact result.

---

## 9. Concurrency Protection

1. **InnoDB Row-Level Locking (`lockForUpdate()`):** `InvoiceIssuanceService` locks the invoice row before checking status or posting; `CreditNoteIssuanceService` locks parent `Invoice` then `CreditNote` in a consistent order.
2. **Savepoints & Deadlock Retries:** Nested `DB::transaction()` calls emit `SAVEPOINT` / `ROLLBACK TO SAVEPOINT` around recoverable `1062` unique violations, while outer transactions configure `attempts: 3` to automatically retry transient InnoDB gap-lock deadlocks (`Error 1213`).
3. **Verified with Real Multi-Process Tests:** `backend/tests/Feature/ConcurrentInvoiceIssuanceTest.php` uses `DatabaseTruncation` and spawns synchronized OS-level PHP processes (`proc_open`) hitting MySQL 8.0 simultaneously to prove only one `PostingBatch` is ever created.

---

## 10. Source Linking & Duplicate Prevention (Extensibility)

Every active posting batch is uniquely identified by `(source_type, source_id, active_flag)` where `active_flag = IF(deleted_at IS NULL, 1, NULL)`:

- **Layer 1 (Business Logic):** Checks for an existing active batch for `(source_type, source_id)` and rejects invalid source transitions or non-Sub-Ledger accounts (`1130`).
- **Layer 2 (Database Constraint):** MySQL 8.0 virtual generated column `active_flag` + composite unique index `posting_batches_unique_active_source_idx`. Soft-deleting a batch via an explicit audited administrative void (`voidBatchAudited`) sets `deleted_at`, automatically transitioning `active_flag` to `NULL` so history is preserved while releasing the uniqueness lock.
- **Layer 3 (Transaction + Lock + Savepoint):** Serializes concurrent callers and recovers cleanly from race-condition `1062` duplicate-key conflicts.

### Extending to Rent Payments & Commission Transactions

To prevent duplicate financial impact when adding new workflows (e.g., `rent_payment` or `commission_transaction`):

1. Add `case RentPayment = 'rent_payment';` and `case CommissionTransaction = 'commission_transaction';` to `PostingSourceType`.
2. Enforce a **single canonical posting source per economic event** — e.g., if a rent collection posts owner payable (`2190`) via `source_type = rent_payment`, the invoice workflow checks whether that originating receivable/event already has an active posting batch before posting, and links via a shared `event_key` or `invoice_id`.
3. Reuse `FinancialPostingService::postBatch()` so all new workflows automatically inherit the generated-column unique index, savepoint recovery, immutability triggers, and audit logging.

---

## 11. Installation & Docker Setup

### Prerequisites
- Docker & Docker Compose
- Node.js 20+ & npm (for rebuilding Tailwind CSS assets locally)

### Quick Start

```bash
# 1. Copy backend environment file
cp backend/.env.example backend/.env

# 2. Build and start PHP 8.4 + MySQL 8.0 containers
docker compose up -d --build

# 3. Install PHP dependencies & generate app key (entrypoint also auto-generates APP_KEY if empty)
docker compose exec app composer install
docker compose exec app php artisan key:generate

# 4. Run MySQL 8.0 migrations and seed realistic demo data
docker compose exec app php artisan migrate:fresh --seed

# 5. Build frontend Tailwind CSS assets (outputs to backend/public/build)
npm --prefix frontend install --ignore-scripts
npm --prefix frontend run build
```

Open the Arabic RTL application at: **http://localhost:8000**

---

## 12. Environment Configuration

Key variables in `backend/.env` (see `backend/.env.example`):

```env
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=financial_posting
DB_USERNAME=financial
DB_PASSWORD=secret

FINANCIAL_CURRENCY=SAR
FINANCIAL_DEFAULT_VAT_RATE_BPS=1500
FINANCIAL_DEFAULT_COST_CENTER=GENERAL
```

MySQL automatically initializes both `financial_posting` (application) and `financial_posting_testing` (PHPUnit test suite) via `docker/mysql/init-databases.sql`.

---

## 13. Database Migration & Seeding Commands

```bash
# Run migrations
docker compose exec app php artisan migrate

# Reset and seed Chart of Accounts + realistic demo invoices & credit note
docker compose exec app php artisan migrate:fresh --seed

# Seed only the Chart of Accounts
docker compose exec app php artisan db:seed --class=AccountSeeder
```

---

## 14. Test Execution Commands

All tests execute directly against **MySQL 8.0** (`financial_posting_testing` configured with `force="true"` in `backend/phpunit.xml` so tests never touch the live `financial_posting` database):

```bash
# Run full test suite (Unit + Feature + MySQL Generated-Column/Trigger Constraints + Real Concurrency Tests)
docker compose exec app php artisan test

# Run only the real multi-process MySQL concurrency test
docker compose exec app php artisan test --filter=ConcurrentInvoiceIssuanceTest

# Validate composer.json & check Laravel Pint code style
docker compose exec app composer validate --strict
docker compose exec app ./vendor/bin/pint --test
```

---

## 15. API Endpoints

Base prefix: `/api/v1`

| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/v1/dashboard` | Financial KPIs (Net Revenue excluding pass-through, Output VAT, Owner Payables) |
| `GET` | `/api/v1/customers` | List customers |
| `POST` | `/api/v1/customers` | Create customer |
| `GET` | `/api/v1/invoices` | List invoices |
| `GET` | `/api/v1/invoices/export/csv` | Stream UTF-8 BOM CSV export of invoices (optional `?status=draft\|issued`) |
| `POST` | `/api/v1/invoices` | Create draft invoice (backend calculates net, VAT, total) |
| `GET` | `/api/v1/invoices/{invoice}` | Invoice details + posting batches + credit notes |
| `GET` | `/api/v1/invoices/{invoice}/pdf` | Download native Arabic RTL PDF (`?inline=1` for browser preview) |
| `GET` | `/api/v1/invoices/{invoice}/csv` | Download UTF-8 BOM CSV of a single invoice's lines and totals |
| `POST` | `/api/v1/invoices/{invoice}/issue` | Issue invoice atomically (supports `Idempotency-Key` header) |
| `GET` | `/api/v1/invoices/{invoice}/accounting-interpretation` | Read-only illustrative Debit / Credit view |
| `POST` | `/api/v1/invoices/{invoice}/credit-notes` | Create (and optionally issue) a full credit note |
| `GET` | `/api/v1/credit-notes/export/csv` | Stream UTF-8 BOM CSV export of credit notes |
| `GET` | `/api/v1/credit-notes/{creditNote}` | Credit note details + reversal movements |
| `GET` | `/api/v1/credit-notes/{creditNote}/pdf` | Download native Arabic RTL PDF for a credit note (`?inline=1` for preview) |
| `POST` | `/api/v1/credit-notes/{creditNote}/issue` | Issue draft credit note (supports `Idempotency-Key` header) |
| `GET` | `/api/v1/credit-notes/{creditNote}/accounting-interpretation` | Read-only illustrative Debit / Credit reversal view |
| `GET` | `/api/v1/postings` | Paginated posting batches and Sub-Ledger lines |
| `GET` | `/api/v1/postings/export/csv` | Stream filtered UTF-8 BOM CSV of Sub-Ledger movements (`source_type`, `account_code`, `cost_center`, `passthrough`) |
| `GET` | `/api/v1/accounts/{accountCode}/movements` | Movements and net balance for an account code |
| `GET` | `/api/v1/audit-logs` | Append-only sanitized audit log entries |

### Example `curl` Request with `Idempotency-Key`

```bash
curl -X POST http://localhost:8000/api/v1/invoices/4/issue \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: issue-inv-4-demo-001" \
  -d '{"issue_note": "Initial issuance"}'
```

---

## 16. Known Limitations

- **Full Credit Notes Only:** The current version supports full credit notes (reversing 100% of an issued invoice). Partial credit notes (per-line or partial quantity adjustments) are intentionally left for a future iteration.
- **Single Demo Currency (`SAR`):** Multi-currency FX conversion and exchange gain/loss accounts are out of scope.
- **No Authentication Wall:** Policies are wired for domain state authorization, while authentication/RBAC user management is omitted to keep the technical demonstration focused and immediately runnable.
- **Operational Sub-Ledger Only:** Does not maintain a full General Ledger, Trial Balance, Fiscal Period Close, or Accounts Receivable aging/receipt allocation ledger.
- **No ZATCA Integration:** Does not generate ZATCA XML, cryptographic stamps, or Phase 2 clearance/reporting API calls.
