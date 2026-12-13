# Purchase → Inventory → Accounts → Sales workflow map

এই নথিটি local Purchase prototype-এর বর্তমান workflow বোঝার জন্য। পথ: `http://localhost/odoo/#/purchase`।

## এক নজরে ধাপ

```mermaid
flowchart TD
  A[Vendor বাছুন এবং RFQ / Purchase Order তৈরি করুন] --> B[Save করে Confirm Order]
  B --> C[Receive Products খুলে বাস্তবে পাওয়া পরিমাণ লিখুন]
  C --> D[Confirm Receipt]
  D --> E[Inventory-তে received stock যোগ হয়]
  E --> F[Create Bill]
  F --> G[Vendor, received quantity, price ও tax যাচাই]
  G --> H[Post Bill]
  H --> I[Accounts Payable-এ supplier liability তৈরি]
  I --> J[ঐচ্ছিক: Register Payment]
  J --> K[Sales Order তৈরি ও Confirm]
  K --> L[বাস্তবে পাঠানো quantity Delivery করুন]
  L --> M[Create Draft Invoice]
  M --> N[Invoice যাচাই করে Post / credit terms বাছুন]
  N --> O[Accounts Receivable debit; Sales Revenue / tax credit]
  O --> P[Payment এলে Register ও Reconcile করুন]
```

## করণীয়: এক ধাপের পরে পরের ধাপ

0. **একটি shared Product/SKU configure করুন।** Goods type, SKU, stock unit, purchase/sales unit conversion, agreed purchase cost, sales price, এবং product/category-র expense, income ও stock account mapping যাচাই করুন। Conversion অজানা হলে সংখ্যা আন্দাজ করবেন না; supplier label/pack specification থেকে নিশ্চিত করে দিন।
1. **Purchase Order তৈরি করুন।** Vendor, configured product, ordered quantity, agreed unit price, tax, payment terms এবং expected arrival দিন। Draft-টি Save করুন, তারপর **Confirm Order** চাপুন। Confirm Order নিজে stock বা payable তৈরি করে না।
2. **পণ্য হাতে এলে receipt করুন।** Confirmed order থেকে **Receive Products** খুলে প্রতিটি product-এর বাস্তবে পাওয়া quantity লিখুন। Partial delivery হলে ওই অংশ দিন; বাকি quantity পরে আরেকটি receipt-এ নেওয়া যাবে।
3. **Receipt যাচাই করে Confirm Receipt করুন।** এই ধাপে অপ্রয়োজনীয় Quality Check / Receipt Review gate নেই। Confirm Receipt-এর পর receipt `Done` হয়, actual received quantity order-এর সঙ্গে যুক্ত হয় এবং Goods-এর inventory balance-এ stock যোগ হয়। Service line stock-এ যোগ হয় না।
4. **Create Bill খুলুন।** Default `Received` bill control-এ আগে receipt validate না হলে Goods-এর vendor bill তৈরি হবে না। Bill-এ receipt-সমর্থিত quantity, supplier, price ও tax যাচাই করুন। পুরোনো bill থাকলে নতুন duplicate না বানিয়ে সেই linked bill খোলে।
5. **Post Bill করুন।** Draft bill ঠিক থাকলে **Post Bill** চাপুন। Posting vendor bill-টি Accounting-এ পোস্ট করে, supplier-এর Accounts Payable balance তৈরি করে এবং bill-টি edit থেকে lock করে। ভুল হলে পোস্ট করার আগে সংশোধন করুন; posted bill correction-এর জন্য credit/debit note workflow ব্যবহার করুন।
6. **Register Payment করুন।** Vendor bill থেকে payment amount, date, cash/bank journal, method এবং reference দিন। Register করলে bill-এর due কমে এবং payment Accounting-এ রেকর্ড হয়। আংশিক payment হলে বাকি payable খোলা থাকবে।
7. **Reconcile করুন।** Cash/bank statement এলে Accounting-এর reconciliation-এ payment line-টি সংশ্লিষ্ট statement transaction-এর সঙ্গে মিলিয়ে নিন। Reconciliation-এর আগে payment register করা আর bank statement match করা আলাদা ধাপ।
8. **একই shared product-এ Sales Order তৈরি করুন।** Inventory-তে থাকা একই SKU, সঠিক sales unit/conversion, customer, agreed price এবং tax বেছে Draft save করে **Confirm** করুন। Confirm Order কেবল order-টি নিশ্চিত করবে; এটি invoice পোস্ট বা stock কমাবে না।
9. **পণ্য পাঠান।** Sales Order-এর Delivery action থেকে actual quantity দিন এবং validate করুন। Inventory-র stock কমে, delivery move সংরক্ষিত হয় এবং order-এর delivered quantity/status বদলায়। Partial delivery হলে বাকি quantity পরে পাঠানো যায়।
10. **Invoice তৈরি ও পোস্ট করুন।** Delivery-এর পর **Create Invoice** থেকে draft খুলে customer, quantity, price ও tax মিলিয়ে নিন। Credit sale হলে payment না নিয়েই invoice post করা যাবে; এতে Customer Accounts Receivable debit হয়, Sales Revenue credit হয় এবং প্রযোজ্য output tax payable credit হয়। টাকা পেলে পরে payment register/reconcile করুন।
11. **Period শেষে Inventory Valuation close করুন।** সব receipt, delivery, vendor bill ও customer invoice ওই period-এর জন্য শেষ হলে Accounting → Review → Inventory Valuation খুলুন। As-of date বাছুন, physical stock quantity ও পণ্যের Standard Price মিলান, Stock Account এবং expense/COGS mapping দেখুন, Preview Adjustment খুলে debit/credit ও opening stock যাচাই করুন, তারপর checklist নিশ্চিত করে Post Adjustment দিন। Periodic policy-তে delivery-র সময় COGS স্বয়ংক্রিয়ভাবে হয় না; closing entry ending stock-এর পার্থক্য হিসাব করে।

## বর্তমান implementation-এর সীমা ও audit note

- Purchase receipt-এর **physical quantity** local browser-এর Inventory balance-এ যায়; line-এ दर्ज actual quantity ব্যবহার হয়। Partial receipt-ও সমর্থিত। Runbot Goods category-এর policy Periodic (at closing) / Standard Price; তাই receipt ও delivery-তে perpetual valuation journal তৈরি করা হয়নি।
- Received-quantity bill control-এ linked vendor bill-এর Goods quantity confirmed receipt ও order quantity-এর বেশি হলে posting block হয়। একই Purchase Order-এ active vendor bill থাকলে নতুন duplicate bill-ও block হয়।
- Vendor bill পোস্টে current mapping অনুযায়ী purchase expense debit, recoverable input tax debit (থাকলে), এবং ঐ supplier-এর Accounts Payable credit হয়। Periodic policy-তে **Receipt-এর সময় Inventory valuation debit ও GRNI credit স্বয়ংক্রিয়ভাবে হয় না**—এটি perpetual valuation policy থেকে আলাদা।
- Vendor bill পোস্ট হলে AP তৈরি হয়, কিন্তু receipt ও bill-এর মাঝের **GRNI / Bills To Receive accrual** স্বয়ংক্রিয় নয়। এটি চালু করতে valuation method (যেমন FIFO বা moving average), stock valuation account, GRNI account, expense/price variance treatment, tax treatment এবং backdated/return rules নির্ধারণ করে server-side transactional posting দরকার। কোনো accounting policy অনুমান করে এই অংশ চালু করা হয়নি।
- Sales invoice post হলে code path balanced journal snapshot তৈরি করে: Accounts Receivable debit; Sales Revenue credit; tax থাকলে output tax payable credit। Delivery-তে physical stock কমে, কিন্তু Periodic policy অনুযায়ী delivery-ভিত্তিক COGS journal হয় না। এখন Inventory Valuation-এ as-of date অনুযায়ী physical closing stock (Goods × Standard Price) ও posted Stock Account তুলনা করে reviewable, balanced closing adjustment করা যায়। এটি per-delivery COGS নয়; FIFO/AVCO, perpetual stock journals, GRNI accrual এবং multi-company allocation এই local valuation screen-এ সমর্থিত নয়।
- Closing adjustment category-র Stock Variation account expense হলে সেটি ব্যবহার করে; Runbot-এ দেখা 110200 Stock Interim (Received) asset account হলে closing COGS-কে asset-এ credit না করে category Expense account fallback নেয় (যেমন 600000 Expenses). Preview-তে account line-গুলো দেখা যাবে; mapping business-appropriate কিনা পোস্টের আগে যাচাই করুন।
- Sales flow audit-এ Confirm Order এবং Invoice action-এর দুটিতে undefined `autoConfirmSalesInvoiceForOrder()` call পাওয়া গিয়েছিল। Confirm Order এখন auto-post না করে order save করে; Delivery আগে করা যায়, পরে Invoice draft খোলা যায়। এই flow change source-এ করা হয়েছে, তবে localhost চালু না থাকায় runtime-এ এখনো যাচাই করা যায়নি।
- `http://localhost/odoo/#/purchase` হলো `app.js`-এর browser-localStorage prototype। এটি PHP/MySQL server-backed app নয়; তাই বহু ব্যবহারকারী/একাধিক browser-এ একই record ভাগ হয় না এবং production accounting database হিসেবে ব্যবহার করা উচিত নয়। আলাদা `php-erp` backend-এর MySQL বর্তমানে offline; সেখানে database write/migration করা হয়নি।
- Audit run-এর সময় `http://localhost/odoo/` সাড়া দেয়নি এবং `127.0.0.1:3306`-এ MySQL পাওয়া যায়নি। তাই কোনো purchase/sales test record তৈরি বা পোস্ট করা হয়নি। নিচের flow/accounting mapping source-code reading থেকে যাচাই করা; browser/ledger runtime verification বাকি।

## নিরাপদ operational rule

**Product/SKU ও account mapping যাচাই → Purchase Order Confirm → বাস্তবে পাওয়া পণ্য Confirm Receipt → bill মিলিয়ে Post Bill → Sales Order Confirm → Delivery validate → Draft Invoice review/Post → period-end Inventory Valuation preview/review/post → customer payment Register/Reconcile।** Receipt-এর পরপরই পৃথক “Confirm Inventory” বা “Confirm Accounts” button চাপতে হয় না। Receipt quantity stock-এ দেয়; Post Bill supplier payable তৈরি করে; delivery quantity stock থেকে কমায়; Posted customer invoice receivable/revenue দেয়; period-end close stock-to-ledger adjustment পোস্ট করে।

## Customer invoice dashboard checkpoint — 2026-12-13

Customer Invoices now has the four screenshot-referenced onboarding positions: Company Data → Documents Layout → Create Invoice → Online Payments. “First invoice sent!” is shown only when a saved invoice is in a sent/posted-or-later state; otherwise the step routes to creating an invoice. Online Payments routes to existing setup and says credentials are not configured; no connection is faked. The list presents Number, Customer, Invoice Date, Due Date, Activities, Tax Excluded, Total, Total in Currency, Payment and Status. Current local invoice register contains no rows, so populated totals/payment rows were not browser-verified.

## Purchase source record blocker — 2026-12-13

Confirmed PO0010's read-only form now preserves its saved total of 44,978.00 and amount-in-words rather than recalculating to zero from an empty editor table. The form warns that persisted purchase lines are missing. Receipt and Create Bill remain unavailable, with Receipt count 0; no data was invented or posted. Restore the actual PO line items through the authorized source correction process before continuing receipt → vendor bill/AP. Do not infer product, quantity or unit cost from the header total.
