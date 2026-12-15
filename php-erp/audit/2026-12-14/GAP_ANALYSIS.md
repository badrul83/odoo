# Gap Analysis — 2026-12-14

This audit combines selected Runbot observations, local source review and one isolated E2E API/database test. “Passed E2E” applies only to the tested no-tax BDT/FIFO scenario; it does not establish full module parity.

| Priority | Gap / current state | Evidence | Next action | Risk / status |
|---|---|---|---|---|
| P1 | Delivery UI is generic Stock Moves rather than a delivery-focused register. | Runbot Deliveries list compared to `renderStockMoves()` and inspected local API fields. | Implement dedicated delivery context/columns on existing move records, retaining current operations view. | User-facing parity gap; local browser runtime not verified. |
| P1 | Priority, batch-transfer association, contact/company presentation, scheduled date and pagination do not fully match reference list. | Schema/API/render inspection; reference screenshot/list fields. | Trace data sources; introduce only persisted fields/routes; implement paging and company-safe API behavior. | Priority/batch are missing from inspected schema; schema changes need migration and repeatable tests. |
| P1 | Ready/Waiting availability states are not equivalent to local move states. | `StockMoveRepository::confirm()` reserves full line quantity; insufficient reservation throws. | Design explicit availability/reservation semantics and test partial stock/concurrency. | Avoid labeling a move Ready if unreserved. Not changed. |
| P1 | Full browser verification of the invoice onboarding Company Data flow is outstanding. | Runbot screenshot/reference shows Company Data, Documents Layout, Create Invoice, Online Payments. No local-browser interaction was captured. | Verify local Company Data logo/address save, onboarding completion and invoice preview in a browser. | Do not claim persistence/visual parity from static source. |
| P1 | Test matrix does not cover tax, returns/refunds, partial operations, locks, multi-company/currency, or concurrency. | E2E transcript covers one company, BDT, no tax, FIFO and full receipts/deliveries. | Expand isolated API/DB regression matrix. | Relevant to financial integrity and stock race safety. |
| P2 | Local UI style/responsive parity is unknown. | Runbot desktop computed styles captured at 1280×720; local runtime/browser was not used. | Run browser comparison at desktop/tablet/mobile; record screenshots, DOM and computed styles. | No pixel-perfect claim. |
| P2 | No maintained test runner/manifest was found in earlier scan. | Repository scan. | Add a lightweight repeatable test harness suited to PHP/MySQL and cPanel constraints. | Current scenario is reproducible through temporary audit script, not integrated into project test suite. |
| P2 | Numeric boundary rounding requires targeted verification. | Source review found floating-point draft calculation paths; tested integers reconcile. | Test fractional UOM/prices/taxes/discounts and currency precision before changing implementation. | Risk only; no defect reproduced. |

## Verified strengths in tested path

- Purchase receipt, vendor bill, split payments, sales delivery, customer invoice and split receipts linked correctly.
- Fully billed/invoiced duplicate generation was rejected.
- FIFO closing stock and valuation reconciled; all tested posted moves balanced; AR/AP/clearing residuals were zero.

Detailed numeric evidence: `FINANCIAL_RECONCILIATION_REPORT.md` and `END_TO_END_API_TEST_OUTPUT.txt`.
