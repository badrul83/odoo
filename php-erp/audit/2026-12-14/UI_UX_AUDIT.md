# UI/UX Audit — Initial Checkpoint

## Reference screen (user-provided Odoo Runbot screenshot)

- Inventory module navigation: Overview, Operations, Products, Reporting, Configuration.
- Deliveries register toolbar: New, Deliveries title/settings, centered search/filter, record count and pager, list/alternate view controls.
- Visible columns: selection, favorite, Reference, Contact, Scheduled Date, Source Document, Batch Transfer, Company, Status.
- Status badges visible include Ready and Waiting; rows show relative schedule labels such as Today, 30 days ago and 18 days ago.
- Table uses compact light rows, fine horizontal dividers, dark/navy text, blue links, red overdue dates, cyan Ready badges, amber Waiting badge, and yellow filled favorite stars.
- Values and counts in the screenshot are reference data only and are not to be copied into DEPO.

## Local source comparison

- Inventory page uses horizontal view buttons and shared toolbar/table patterns.
- Stock Moves view renders a different operational table: reference, product, from, to, demand, done, valuation, raw state and origin, plus Open/Confirm/Process/Cancel actions.
- Search is available; the current view loads up to 200 rows in one request with offset zero. The inspected list has no page navigation.
- `scheduled_at` is present in API data but not rendered in this list. Company is selected as page context but not rendered as a row field. Contact and batch transfer are absent in the inspected result/render path.
- The existing code may be useful for the operations workspace but does not provide the screenshot's Delivery register context.

## Measured Runbot styles

Measured in the live Runbot browser at 1280×720 using computed styles (not estimated from screenshot pixels):

- Font stack: `-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Ubuntu, "Noto Sans", Arial, "Odoo Unicode Support Noto", sans-serif` plus emoji fallbacks.
- Body: 14px / 21px, weight 400, text `rgb(55,65,81)` / `#374151`, background `rgb(249,250,251)` / `#f9fafb`.
- Table headings: 14px / 21px, weight 500, text `rgb(17,24,39)` / `#111827`; 40.5px header height; 8px 4px 8px 16px padding.
- Data cells: 14px / 21px, weight 400, `#374151` on white; row height 40px; 8px 4.8px cell padding (selector cell has 16px left padding).
- New button: 14px / 21px, weight 500; `#714b67` background/border, white text, 4px radius, 5px 10px padding.
- Ready badge: 12px / 13.2px, weight 500; `#17a2b8` background, white text. Waiting badge: same typography, `#e99d00` background and black text. Both are pill-shaped with 3px 9.84px padding.
- The list showed 35 records and the screenshot's same columns. Small-screen behavior remains **UNVERIFIED**.

Local computed styles remain **UNVERIFIED** for the server-backed PHP application. The PHP API test server was used only for the functional sandbox workflow; it was not controlled through a browser, so it provides no DOM, screenshot, console, responsive, or visual-parity evidence. Any browser checks recorded elsewhere in the repository's `PROGRESS.md` refer to the separate root localStorage prototype and are not counted as verification of `php-erp`.

## Verification status after the isolated workflow

- Functional API verification: the Purchase/Inventory/Sales/Invoice flow passed; see `END_TO_END_API_TEST_OUTPUT.txt`.
- UI parity for the PHP target: **NOT VERIFIED** locally.
- Reference styling: desktop computed styles remain the measured 1280×720 values above; smaller Runbot viewports remain **UNVERIFIED**.
- This audit made no style/source change, so there is no before/after claim.

## Next UI audit actions

Capture Runbot smaller viewports and the remaining module screens; then implement the Delivery register using existing DEPO design tokens and verify behavior with a running isolated dataset.
