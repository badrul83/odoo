# Test Execution Report — 2026-12-14

All database-backed business tests ran only against the disposable `depo_erp_audit` database through the local PHP HTTP/API server. No real customer/supplier, production database or external payment service was used.

| Check | Result | Evidence / boundary |
|---|---|---|
| PHP syntax scan | PASS (prior static checkpoint) | 85 PHP files; 0 parse errors. No PHP source was modified during this E2E audit. |
| Frontend JavaScript syntax | PASS (prior static checkpoint) | `node --check php-erp/public/app.js`, exit 0. |
| Signup/setup direct request | PASS | GET/POST rejected with 403; test user count unchanged at 1/1. |
| Login failures | PASS | Empty, unknown username and wrong password rejected with clear errors. |
| Valid login / access / logout | PASS | Isolated test user authenticated, assigned company returned, protected dashboard endpoint accessible, logout revoked session access. |
| Purchase → Receipt → Vendor Bill | PASS | RFQ confirmed; 100 units received; vendor bill BDT 50,000 posted. |
| Vendor partial + final payment | PASS | BDT 20,000 + BDT 30,000 reconciled; residual 0. |
| Sales → Delivery → Invoice | PASS | BDT 48,000 sale posted; 60 units delivered; linked invoice posted. |
| Customer partial + final receipt | PASS | BDT 20,000 + BDT 28,000 reconciled; residual 0. |
| Duplicate posting/generation guards | PASS | Fully billed/invoiced documents could not be generated a second time; counts unchanged. |
| Stock & FIFO valuation | PASS | Quantity 40; valuation quantity 40; value BDT 20,000; discrepancy 0. |
| Trial Balance / posted move balancing | PASS | 10 posted moves, 0 unbalanced; debit BDT 50,000 = credit BDT 50,000. |
| P&L / remaining ledger balances | PASS | Revenue 48,000; expenses 30,000; net profit 18,000; AR/AP/clearing 0; bank net credit 2,000. |
| E2E transcript | PASS | `END_TO_END_API_TEST_OUTPUT.txt` includes API and SQL results. |
| Local authenticated ERP UI in browser | NOT RUN | Read-only browser inspection showed the signed-out screen. No saved credentials were submitted; no authenticated module UI was reached. API flow used a separate isolated test server. |
| Active business DB / migrations | NOT RUN | Actual configured DB was deliberately not accessed; test DB was independent. |
| Mobile/responsive comparison | NOT RUN | No local browser viewport run. |
| Full tax, return, partial, multi-company/currency, concurrency suite | NOT RUN | Not covered by the one controlled scenario. |
| All-module UI / regression suite | NOT RUN | No project test manifest found in earlier source scan; only selected paths were checked. |

## Authentication test detail

The isolated HTTP run confirmed public setup/signup endpoints return 403 without creating a user; empty/unknown/wrong-password attempts do not authenticate; valid login receives a session; dashboard access requires that session; logout invalidates it. These checks do not establish visual/browser behavior or all permission roles.

## E2E numeric results

- Purchase: 100 × BDT 500 = BDT 50,000.
- Sale: 60 × BDT 800 = BDT 48,000.
- Closing stock: 40 units × BDT 500 = BDT 20,000.
- COGS: BDT 30,000; net profit: BDT 18,000.
- Supplier payable residual: BDT 0; customer receivable residual: BDT 0.
- Payments and receipts cleared; bank net credit: BDT 2,000 (debit-positive reporting convention).

