# Defect Register — 2026-12-14

| ID | Priority | Finding | State | Evidence / impact / next step |
|---|---|---|---|---|
| ERP-INV-001 | High | Inventory exposes a generic Stock Moves list rather than the focused Deliveries register shown in Runbot. | Confirmed by source/reference comparison; not fixed in this audit | Local list context/columns differ. A dedicated delivery register should reuse stock-move data and preserve the operations view. |
| ERP-INV-002 | High | Delivery list lacks some reference context fields and visible paging. | Confirmed by code reading; runtime unverified | Scheduled date is available but not rendered in inspected list; contact/company/batch columns absent from inspected result path; list capped at 200 with offset zero. Add only where backed by real fields and API. |
| ERP-INV-003 | High | Priority and batch-transfer support absent from inspected stock move model/API. | Confirmed by schema/API scan | Screenshot has priority stars and Batch Transfer references. Add a real model/API only with backward-compatible migration and isolated tests; no fake UI controls. |
| ERP-INV-004 | High | Local move availability/reservation cannot represent Runbot Ready vs Waiting semantics. | Confirmed by source review; runtime not verified | Local reservation requests full quantities and errors when insufficient; generic status mapping is not equivalent to partial reservation/availability. Requires design and migration review. |
| ERP-QA-001 | Medium | No project automated test manifest was found in the earlier source scan. | Confirmed by scan | A one-off isolated HTTP+SQL scenario passed, but repeatable repo-integrated regression tests are still absent. |
| ERP-QA-002 | Medium | Local browser visual verification and responsive comparison are outstanding. | Open | No screenshot/DOM/computed-style check against localhost was run; do not claim visual parity. |
| ERP-QA-003 | Medium | Floating-point rounding boundaries need dedicated regression cases. | Review risk, not a reproduced defect | Selected draft totals use PHP floating values/formatting. Test fractional quantities, tax/discount combinations and currency precision before changing arithmetic. |
| ERP-INV-005 | Medium | Return, partial receipt/delivery, tax, locked-period, concurrency and multi-company edge cases are not covered by the tested flow. | Open verification item | Current successful flow covers one no-tax BDT/FIFO case. Add isolated cases before production readiness. |

## Resolved blockers / controls

- The previous blocker “no isolated DB” is resolved for this checkpoint: `depo_erp_audit` was restored from a verified isolated snapshot; E2E passed. The active application database remains unverified and untouched.
- E2E checks showed no duplicate bill/invoice generation and no unbalanced posted move in the tested path. No financial posting defect was reproduced.
