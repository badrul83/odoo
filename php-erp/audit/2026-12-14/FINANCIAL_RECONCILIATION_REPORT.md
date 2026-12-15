# Financial Reconciliation Report — Isolated Test Flow

## Scope / environment

This is a controlled test-only run against `depo_erp_audit`, restored from its verified pristine snapshot. The actual configured business database was not accessed. No external payment was initiated. Currency: BDT; test product used perpetual FIFO valuation with no tax.

## Scenario

1. Receive 100 units at BDT 500 each against a confirmed Purchase Order.
2. Post the supplier bill for BDT 50,000; settle in BDT 20,000 and BDT 30,000 payments.
3. Confirm a sale for 60 units at BDT 800 each; validate the linked delivery.
4. Post a BDT 48,000 customer invoice; settle in BDT 20,000 and BDT 28,000 receipts.

## Observed results

| Measure | Observed |
|---|---:|
| Supplier bill posted | BDT 50,000.00 |
| Supplier amount residual after payments | BDT 0.00 |
| Customer invoice posted | BDT 48,000.00 |
| Customer amount residual after receipts | BDT 0.00 |
| Ending on-hand stock | 40 units |
| FIFO stock value | BDT 20,000.00 |
| Quantity/valuation quantity variance | 0 units |
| Inventory valuation balance | BDT 20,000 debit |
| Cost of goods sold | BDT 30,000 debit |
| Revenue | BDT 48,000 credit |
| Net profit for this scenario | BDT 18,000 |
| Net bank movement | BDT 2,000 credit (debit-positive convention) |
| Posted accounting moves | 10; debit and credit total each BDT 324,000 |
| Unbalanced posted moves | 0 |
| Trial Balance totals | BDT 50,000 debit = BDT 50,000 credit |
| Payable, receivable, payment-clearing and receipt-clearing residual | BDT 0.00 each |

## Idempotency checks

- Attempting to generate another supplier bill after all PO quantities were billed was rejected; bill count remained unchanged.
- Attempting to generate another customer invoice after delivered quantities were fully invoiced was rejected; invoice count remained unchanged.

## Evidence

Full response payloads, document IDs, stock valuation, trial balance, P&L and SQL checks are in [END_TO_END_API_TEST_OUTPUT.txt](END_TO_END_API_TEST_OUTPUT.txt). All values are from test fixtures in the sandbox only.

## Limits

This test did not exercise taxes, refunds/returns, partial receipt/delivery, multiple currencies, multi-company restrictions, locked periods, bank statement matching, concurrency or UI-entered transactions. Customer/vendor sub-ledger and general-ledger API flows were reconciled for the tested invoices/bill and payments, but no separate broad Partner Ledger report was run. Do not infer production balances from this sandbox result.
