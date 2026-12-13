# Purchase → Inventory → Accounts workflow map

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
  I --> J[Register Payment]
  J --> K[Payment journal-এ রেকর্ড; payable কমে]
  K --> L[Bank / cash statement-এর সঙ্গে Reconcile]
```

## করণীয়: এক ধাপের পরে পরের ধাপ

1. **Purchase Order তৈরি করুন।** Vendor, product, ordered quantity, agreed unit price, tax, payment terms এবং expected arrival দিন। Draft-টি Save করুন, তারপর **Confirm Order** চাপুন। Confirm Order নিজে stock বা payable তৈরি করে না।
2. **পণ্য হাতে এলে receipt করুন।** Confirmed order থেকে **Receive Products** খুলে প্রতিটি product-এর বাস্তবে পাওয়া quantity লিখুন। Partial delivery হলে ওই অংশ দিন; বাকি quantity পরে আরেকটি receipt-এ নেওয়া যাবে।
3. **Receipt যাচাই করে Confirm Receipt করুন।** এই ধাপে অপ্রয়োজনীয় Quality Check / Receipt Review gate নেই। Confirm Receipt-এর পর receipt `Done` হয়, actual received quantity order-এর সঙ্গে যুক্ত হয় এবং Goods-এর inventory balance-এ stock যোগ হয়। Service line stock-এ যোগ হয় না।
4. **Create Bill খুলুন।** Default `Received` bill control-এ আগে receipt validate না হলে Goods-এর vendor bill তৈরি হবে না। Bill-এ receipt-সমর্থিত quantity, supplier, price ও tax যাচাই করুন। পুরোনো bill থাকলে নতুন duplicate না বানিয়ে সেই linked bill খোলে।
5. **Post Bill করুন।** Draft bill ঠিক থাকলে **Post Bill** চাপুন। Posting vendor bill-টি Accounting-এ পোস্ট করে, supplier-এর Accounts Payable balance তৈরি করে এবং bill-টি edit থেকে lock করে। ভুল হলে পোস্ট করার আগে সংশোধন করুন; posted bill correction-এর জন্য credit/debit note workflow ব্যবহার করুন।
6. **Register Payment করুন।** Vendor bill থেকে payment amount, date, cash/bank journal, method এবং reference দিন। Register করলে bill-এর due কমে এবং payment Accounting-এ রেকর্ড হয়। আংশিক payment হলে বাকি payable খোলা থাকবে।
7. **Reconcile করুন।** Cash/bank statement এলে Accounting-এর reconciliation-এ payment line-টি সংশ্লিষ্ট statement transaction-এর সঙ্গে মিলিয়ে নিন। Reconciliation-এর আগে payment register করা আর bank statement match করা আলাদা ধাপ।

## বর্তমান implementation-এর সীমা ও audit note

- Purchase receipt-এর **physical quantity** local browser-এর Inventory balance-এ যায়; line-এ दर्ज actual quantity ব্যবহার হয়। Partial receipt-ও সমর্থিত।
- Received-quantity bill control-এ linked vendor bill-এর Goods quantity confirmed receipt ও order quantity-এর বেশি হলে posting block হয়। একই Purchase Order-এ active vendor bill থাকলে নতুন duplicate bill-ও block হয়।
- **Inventory valuation / GL accrual এখনো স্বয়ংক্রিয়ভাবে যুক্ত নয়।** Settings-এর Accounting capability-তেও stock movement থেকে valuation journal entry সংযোগকে “Limited/Unavailable” বলা আছে। Receipt-এ quantity বাড়ে, কিন্তু purchase cost দিয়ে Inventory Valuation debit ও GRNI credit entry স্বয়ংক্রিয়ভাবে তৈরি হয় না; ফলে শুধু receipt-এর সময় GL-এ stock asset বাড়ে না।
- Vendor bill পোস্ট হলে AP তৈরি হয়, কিন্তু receipt ও bill-এর মাঝের **GRNI / Bills To Receive accrual** স্বয়ংক্রিয় নয়। এটি চালু করতে valuation method (যেমন FIFO বা moving average), stock valuation account, GRNI account, expense/price variance treatment, tax treatment এবং backdated/return rules নির্ধারণ করে server-side transactional posting দরকার। কোনো accounting policy অনুমান করে এই অংশ চালু করা হয়নি।
- `http://localhost/odoo/#/purchase` হলো `app.js`-এর browser-localStorage prototype। এটি PHP/MySQL server-backed app নয়; তাই বহু ব্যবহারকারী/একাধিক browser-এ একই record ভাগ হয় না এবং production accounting database হিসেবে ব্যবহার করা উচিত নয়। আলাদা `php-erp` backend-এর MySQL বর্তমানে offline; সেখানে database write/migration করা হয়নি।

## নিরাপদ operational rule

**প্রথমে Confirm Order → বাস্তবে পাওয়া পণ্য Confirm Receipt → bill মিলিয়ে Post Bill → payment Register → bank/cash Reconcile।** Receipt-এর পরপরই পৃথক “Confirm Inventory” বা “Confirm Accounts” button চাপতে হয় না। Inventory update receipt validation-এর কাজ; Accounts Payable তৈরি bill posting-এর কাজ। এতে একই stock বা payable দুবার পোস্ট হওয়ার ঝুঁকি কমে।
