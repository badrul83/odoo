# DEPO ERP — Final Audit Checkpoint (2026-12-14)

## Verdict: PARTIALLY VERIFIED

The core Purchase → Inventory → Supplier Bill/Payment → Sales → Delivery → Customer Invoice/Receipt scenario passed against an isolated PHP/MySQL test environment. This verifies the tested API and ledger paths, not the full ERP or local browser UI. The actual business database was not accessed.

## Scope inspected

- Target: `C:\xampp\htdocs\odoo\php-erp` (PHP 8.5, PDO/MySQL, SQL migrations, browser JS/CSS; Asia/Dhaka timezone). The root `app.js` is a separate prototype.
- Read selected Purchase, Inventory stock move/valuation, Sales, Invoicing, Accounting report, authentication and API code paths.
- Read-only Runbot review covered the user-provided Inventory → Deliveries register/form and selected Sales/Accounting invoice screens. The Runbot reference is not the target implementation.
- Runbot desktop Inventory styles were measured at 1280×720; no claim of pixel-perfect parity is made.

## Verified isolated business flow

Test database `depo_erp_audit` was independently created/restored from a 317,535-byte pristine SQL snapshot. Test company/user and all test transactions stayed in that database. No production/external payment was made.

| Stage | Verified result |
|---|---|
| Product & Purchase | Test product `AUD-FLOW-001`; 100 units purchased at BDT 500; one linked receipt validated. |
| Supplier billing/payment | Vendor bill BDT 50,000 posted; payments BDT 20,000 + BDT 30,000 reconciled; residual BDT 0. |
| Sales & delivery | Sales order BDT 48,000; 60 units delivered and linked to the order. |
| Customer invoice/payment | Invoice BDT 48,000 posted; receipts BDT 20,000 + BDT 28,000 reconciled; residual BDT 0. |
| Duplicate protection | Re-generating the fully billed vendor bill or fully invoiced customer invoice was rejected; document counts remained unchanged. |
| Inventory & valuation | Remaining stock 40 units; FIFO valuation quantity 40 and value BDT 20,000; discrepancy 0. |
| Accounting | 10 posted moves; all balanced; Trial Balance BDT 50,000 debit = credit; AR/AP and receipt/payment clearing residuals 0. |
| P&L / cash | Revenue BDT 48,000; COGS BDT 30,000; net profit BDT 18,000; bank net credit BDT 2,000. |

Machine-readable API and SQL evidence: [END_TO_END_API_TEST_OUTPUT.txt](END_TO_END_API_TEST_OUTPUT.txt). This was a real PHP HTTP/API run with an isolated database, not a browser-driven UI test.

## Authentication test checkpoint

Earlier isolated HTTP checks passed: public signup/setup rejected with HTTP 403 and did not add a user; empty, unknown-user and wrong-password attempts failed; valid test login opened a protected dashboard endpoint; logout removed access. These were HTTP client checks, not browser verification. The prior console output is summarized in `TEST_EXECUTION_REPORT.md`.

## Confirmed gaps / limits

- Inventory local source presents generic stock moves rather than the Runbot delivery-focused register. Priority and batch transfer are absent from the inspected local schema/API/render path; scheduled date/company/contact columns and pagination also differ. Reservation logic requires full quantity and does not model the Runbot Ready/Waiting availability states. These are source-comparison findings; they were not changed or runtime-tested in this checkpoint.
- Company-data/invoice onboarding and image/address edits were not end-to-end verified in the local browser.
- Local desktop and mobile visual comparison of the server-backed `php-erp` application, all-module navigation/form parity, responsive behavior, console inspection and accessibility checks are **NOT RUN**. A read-only browser inspection showed its signed-out page; no stored credentials were submitted and no authenticated business page was accessed. Browser work documented elsewhere in root `PROGRESS.md` targets a separate localStorage prototype and does not verify this PHP application.
- No return, partial receipt, partial delivery, tax, multi-currency, locked-period, concurrent-posting, or backorder scenario was included.
- Selected calculation code uses PHP floating-point values; boundary/rounding behavior is a QA risk, not a demonstrated error in this scenario.

## Changes made for this audit

- No ERP application source files or schema were changed for the isolated E2E audit. The repository already had unrelated modified files before this audit; they were preserved. See `pre-implementation-git-status.txt` and `pre-implementation-worktree.patch`.
- Audit artifacts and isolated test evidence are stored under this folder. The disposable runtime/database is separate from the application's configured database.

## Required follow-up before client handoff

1. Run the same workflows through the local UI in a browser, including error/permission states and persistence after reload.
2. Implement and test the Inventory delivery register gaps (availability/reservation, batch, priority, columns and paging) if that screen is in scope.
3. Verify the Company Data/onboarding flow and invoice print preview in the browser.
4. Run tests for taxes, partials, returns, lock dates, multiple companies/currencies and concurrent/idempotent requests.
5. Rotate any database credential or encryption key that was exposed during earlier work using an approved maintenance window; do not paste secret values into reports.

Do not interpret this checkpoint as a claim that the entire ERP is client-ready.
