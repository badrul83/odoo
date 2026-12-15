# Reference Feature Matrix — DEPO ERP

**Date:** 2026-12-14 (Asia/Dhaka)  
**Target:** `C:\xampp\htdocs\odoo\php-erp` (PHP 8.5 / PDO MySQL)  
**Reference:** Odoo Runbot 20, read-only, plus screenshots supplied by the user.

| Area | Odoo reference evidence | DEPO implementation evidence | Current status | Boundary |
|---|---|---|---|---|
| Inventory → Deliveries navigation | Operations menu exposes Receipts, Deliveries, Manufacturings, Batch Transfers, Dropships, Physical Inventory, Scrap, Landed Costs, Replenishment and MPS. Deliveries register loaded 35 rows. | `public/app.html` exposes Products, Stock Moves, On Hand, Cycle Counts, Valuation, Accounting Setup, Warehouses, Categories & Units, Settings. | **MISMATCH** — no focused Deliveries register/context or Batch Transfers view. | Runbot read-only; PHP local browser was signed out. |
| Delivery list columns | Reference, Contact, Scheduled Date, Source Document, Batch Transfer, Company, Status, selection/favorite, search/pager/view controls. | `renderStockMoves()` shows reference, product, source/destination, demand/done, valuation, state, origin, actions. | **MISMATCH** — list framing/columns differ. | Source comparison; local authenticated UI not run. |
| Delivery status/availability | Ready, Waiting, Draft badges; form has Validate/Print/Print Labels/Cancel, Done/Ready/Waiting/Draft status bar, Detailed Operations and Batch actions. | API states draft/confirmed/done/cancelled; `confirm()` attempts full-quantity reservation and throws when quantity is unavailable. | **MISMATCH** — not equivalent to Ready/Waiting or partial availability. | Source and Runbot UI review; only full-stock E2E case run. |
| Delivery partner/company/batch | Reference list includes Contact, Batch Transfer and Company. | Inspected search API joins products/locations/companies; does not select contact or batch association; company not rendered in row. | **MISMATCH** — batch model/route absent in inspected schema/API. | Source review. |
| Schedule / priority / pagination | Scheduled Date and priority star visible; 35 rows with pager. | `scheduled_at` exists but not rendered in stock-move list; no priority field found; stock-move request capped at 200/offset zero. | **PARTIAL / MISSING**. | Source review; not changed. |
| Purchase → receipt | Selected Runbot Purchase/receipt references; complete reference transaction behavior not exhaustively mapped. | Isolated E2E confirmed order and validated linked receipt for 100 units. | **E2E VERIFIED for one full receipt**. | No partial/backorder test. |
| Purchase → vendor bill/AP | Runbot vendor bill/accounting screens inspected selectively. | Test bill BDT 50,000 posted; BDT 20,000 + BDT 30,000 supplier payments reconciled; AP residual 0. | **E2E VERIFIED for tested path**. | No tax/refund/lock-date/multi-currency test. |
| Sales → Inventory delivery | Runbot Sales and Delivery forms inspected selectively. | Test sale BDT 48,000; linked delivery validated for 60 units. | **E2E VERIFIED for tested path**. | No partial/out-of-stock/backorder/concurrency test. |
| Customer invoice/AR | Runbot invoice register shows draft/posted and payment states, dates/totals, and onboarding panel. | Test invoice BDT 48,000 posted; BDT 20,000 + BDT 28,000 customer receipts reconciled; AR residual 0. | **E2E VERIFIED for tested path**. | Local UI onboarding/Company Data browser flow not reached. |
| Inventory valuation / COGS | Reference module reports not fully audited. | Test stock ended 40 units; FIFO valuation BDT 20,000; COGS BDT 30,000. | **E2E VERIFIED for tested case**. | One product, BDT, no tax. |
| Duplicate prevention / balanced moves | Reference posting lifecycle reviewed selectively. | Repeat bill/invoice generation rejected after fully processed quantities; 10 posted moves balanced. | **E2E VERIFIED for tested requests**. | Concurrency not tested. |
| Trial Balance / P&L | Only selected Accounting screens observed; full report parity not audited. | Trial Balance BDT 50,000 debit = credit; P&L revenue 48,000, expenses 30,000, net profit 18,000. | **E2E VERIFIED for isolated entries**. | No broad report/UI comparison. |
| Authentication | Runbot auth not audited in this pass. | Isolated HTTP checks rejected signup (403, user count unchanged); rejected empty/unknown/wrong passwords; valid test login, protected route and logout passed. | **HTTP VERIFIED for isolated case**. | Not browser-driven; role matrix incomplete. |
| Other modules / full UI parity | CRM, Contacts, products, all settings/reports and mobile layouts not exhaustively inspected. | Source modules/routes exist; selected paths only were reviewed. | **NOT VERIFIED**. | Follow-on audit required. |

## Runbot visual evidence

- Inventory screenshot and visible menu navigation confirm the delivery list columns and badges. A record was opened read-only; no Runbot data was changed.
- Runbot desktop computed styles at 1280×720: system UI font stack; 14px/21px body; 14px/21px table headings; row 40px, header 40.5px; body text `#374151`; heading `#111827`; New button `#714b67`; Ready badge `#17a2b8`; Waiting badge `#e99d00`. See `UI_UX_AUDIT.md` for measured paddings and weights.
- Smaller Runbot viewports remain unverified.

## Local test evidence and environment

- A separate `depo_erp_audit` database and HTTP server were used for the controlled transaction scenario. Full API/SQL output is `END_TO_END_API_TEST_OUTPUT.txt`; reconciliation is in `FINANCIAL_RECONCILIATION_REPORT.md`.
- The PHP browser tab at `localhost/odoo/php-erp/public/#launcher` displayed the signed-out screen. No stored credentials were submitted. Therefore the local module UI, visuals, and persistence were not verified in a real browser.
- The isolated runtime and test DB files were shut down and removed after the transcript was saved. The actual configured DB was not accessed.
