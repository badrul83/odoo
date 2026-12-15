# Contacts Module Progress

Updated: 2026-12-11 (Asia/Dhaka)

## Project and Scope

- Target project: `C:\xampp\htdocs\odoo` only.
- Server-backed ERP: `C:\xampp\htdocs\odoo\php-erp` — PHP application, JavaScript/CSS UI, PDO MySQL database, SQL migrations.
- The workspace-root `index.html` and `app.js` are a separate browser-only prototype using `localStorage`. They are not the requested PHP/MySQL target and will not be modified for this Contacts task.
- Local PHP application base URL from `php-erp/.env`: `http://localhost/odoo/php-erp/public`.
- Legacy prototype URL currently open in the local browser: `http://localhost/odoo/`.
- The local PHP URL opens the ERP sign-in page. No credentials were entered.

## Backup Gate

- Code snapshot created before Contacts changes: [`project-code-before-contacts.zip`](C:\xampp\htdocs\odoo\.backups\contacts-audit-20261210\project-code-before-contacts.zip).
- The snapshot excludes `.git`, runtime/output directories, and `php-erp/.env`; it does not contain runtime database data or secrets.
- Database backup: **NOT CREATED**. A dump was attempted, failed, and its partial output was removed. A read-only connectivity check to `127.0.0.1:3306` failed (`TcpTestSucceeded=False`); no `mysqld`/`mariadbd` process was found. Service Control Manager inspection was denied by the current environment.
- No database records were changed. No application code was changed in this checkpoint.
- Do not start database edits, migrations, or data-writing flows until a verified backup of the project's own database exists. Do not connect to or import a different MariaDB project.

## Part 1 — Runbot Reference Audit

Status: **COMPLETE — visual/browser-level inventory**. Reference screenshots were captured and inspected in the current browser session; they were not exported as local image files. Exact computed font metrics and mobile breakpoints are reserved for Part 10.

### Contacts menu and directory

- Navigation entry: Contacts; Configuration menu present.
- Main directory: 198 contacts; pager shows 1–80 of 198.
- Default list columns: Name, Email, Phone, Activities, Country; row selection checkboxes and activity controls are present.
- View switcher: List, Kanban, Map, Hierarchy, Activity.
- Search bar, search panel/custom filter, favorites, pagination, optional-column controls, New action, and record-selection bulk actions are present.
- Optional list columns observed: Created on, Contact, TIN, Next Review, Activation, Partner Level, Email, Phone, Salesperson, Activities, Street, City, State, Country, Pricelist, Stats, Last Reminder Date, Reminder Level, Tags, Company, Total Due, Total Overdue.
- Filter examples observed: Subject to VAT, Customer Invoices, Vendor Bills, Overdue Invoices, Employees, Subcontractors, Archived; custom filters support any/all matching, archived inclusion, field/operator/value, nested rules, and save-search/favorites.
- Kanban cards show avatar, contact/parent name, email, phone, location, tags, activity affordance and related-record counts. Map has address search and zoom controls. Hierarchy shows expandable parent/child contacts. Activity view groups records by To-Do, Email, Call, Meeting, UBO Form Request, Document, and Signature with Schedule Activity.
- Selected-record Actions menu includes Export, spreadsheet, campaign, Duplicate, Archive/Unarchive, Delete, Merge, email, SMS, mailing list, vCard download, Enrich, portal access, activity queue, customer statements, automatic reminders, and UBO form request. These were inspected only; no action was executed.

### Contact form, fields, and actions

- Record toolbar: New breadcrumb/navigation, record Actions menu, 3/80 pager, and smart-button row. Blank New form was opened and discarded without creating a record.
- Avatar/photo area, contact type (Individual/Company), company/parent relation, name, email, phone, address, TIN/extra identifiers, job position, website, partner level, language, and tags were present.
- Address fields: Street, Street 2, City, State, Zip, Country.
- Related child contacts show name, email, phone, job position, and avatar, with Add Related Contacts.
- Tabs verified: Contacts; Sales & Purchase; Accounting; Partner Assignment; Notes; UBO.
- Sales & Purchase fields observed:
  - Sales: Salesperson, Pricelist, Payment Terms, Payment Method, Delivery Method, Incoterm, Incoterm Location, Avalara Code, Avalara Partner Code, Avalara Exemption.
  - Purchase: Group RFQ, Buyer, Payment Terms, Payment Method, 1099 Box, Receipt Reminder, Days Before Receipt, Supplier Currency, Incoterm, Incoterm Location.
  - Fiscal Information: Fiscal Position. Misc: Reference, Company, Website, Website Tags, Industry, Barcode.
- Accounting: Bank accounts, Account Receivable, Account Payable, Auto-post bills, invoice-follow-up settings link, Peppol status, Verify action. Verify was not clicked.
- Partner Assignment: Commission Plan, Activation, Level Weight, Latest Review, Next Review, Partnership Date, Latitude, Longitude, Refresh.
- Notes: Internal notes and Warning on Sales Orders and Invoices.
- UBO: Legal Form, Formation Date, Beneficial Owners table (Name, Control Method, Ownership, Voting Rights, Control Start Date), optional columns, Add a line.
- Smart buttons observed: Opportunities, Sales, PoS Orders, Invoiced, Open Items, Subscriptions; More menu contains Events, Meetings, Tickets, Tasks, Purchases, Reward Cards, Documents, Lots/Serial Numbers, Certifications, Direct Debit Mandates, Repairs, Website, Shareholders. Counts/amounts are record-specific, not static UI labels.
- Chatter actions observed: Send message, Log note, WhatsApp, Activity, Search Messages, Attach files, Followers; message/activity timeline is shown below the form.
- Related-contact dialog inspected without saving. Type tabs: Contact, Invoice, Delivery, Other. Common fields include photo, name, email, phone, notes; address types expose Street, Street 2, City, State, Zip, Country; Delivery exposes GLN. Dialog actions: Save & Close, Save & New, Discard. Discard was used; no contact was created.

### Contacts Configuration lists

- Contact Tags: 9 records; columns Name, Category, Color.
- Website Tags: empty state; columns Category Name, Class, Is Published.
- Industries: 85 records; columns Name, Full Name.
- Countries: 251 records; columns Country Name, Country Code.
- Fed. States: 2,213 records; columns State Name, State Code, Country.
- Cities: 10,000+ records; columns Name, Zip, Country, State.
- Country Group: 11 records; columns Name, Code.
- Configuration records were opened read-only; none were changed.

### Audit limitations

- Runbot was inspected in its current logged-in session. The visible page screenshots document the list, form, tabs, views, configuration lists, and related-contact dialog.
- This browser surface did not provide computed CSS inspection. Exact font family/size/weight/line-height/spacing and a mobile viewport audit remain assigned to Part 10; no pixel values are guessed here.
- This checkpoint establishes the reference inventory only. It does not claim the local implementation matches Runbot.

## Work Queue

### Part 2 — Local Contacts backend/UI source review (read-only)

- PHP route block exposes Contacts list/detail (`GET`), create (`POST`), update (`PATCH`), and archive/restore status (`PATCH`); chatter has timeline, message, activity, and activity-completion endpoints.
- `ContactRepository` accepts company/parent/type/name, job title, email, phone/mobile, website, TIN, reference, language, address, customer/supplier/employee roles, partner level, sales/purchase/accounting defaults, partner assignment, notes, addresses, tags, bank accounts, and UBO owners. It applies company scope, validation, permissions, and audit logging; bank data uses the configured cipher.
- Source migrations include shared contacts/addresses/tags, extended Contact profile, chatter, archive permission, dedicated Contact create permission, and export permission. **Applied migration state is unverified** because the project database is offline.
- Local Contacts UI source currently renders a paged table with search, role/company filters, refresh, active/archive state, open, and archive/restore actions. The form is a modal with a static avatar glyph, primary address and roles, and tabs for Sales & Purchase, Accounting, Partner Assignment, Related Addresses, Notes, and UBO. The form markup has no photo-upload control. This differs from Runbot's multiple directory views and photo-bearing full form; it needs browser comparison after the local app can be opened.
- No code was edited during this review. Existing unrelated and prior-task changes are already present in the worktree; they must be preserved.
- Part 2 result: **source inventory complete; runtime/database verification and any write implementation blocked** by the missing verified DB backup and local app sign-in.

| Part | Scope | Status |
|---|---|---|
| 1 | Runbot reference audit, view/tab/menu/field checklist | **Complete** (see above) |
| 2 | Contacts database/backend audit and implementation | Source review complete; runtime/write implementation blocked pending project DB service, sign-in, and verified DB backup |
| 3 | Add, edit, save, discard | Not started |
| 4 | Photo lifecycle and default avatar | Not started |
| 5 | Contact identity and business fields | Not started |
| 6 | Address behavior | Not started |
| 7 | Child contacts, tabs, smart buttons, chatter/activity | Not started |
| 8 | List, Kanban, search, filters, group-by, pagination | Not started |
| 9 | Archive, duplicate, delete, import/export | Not started |
| 10 | Browser-inspected typography, color, spacing, responsive/mobile match | Not started |
| 11 | Full regression and checklist re-audit | Not started |

## Current Blocker / Resume Point

The configured local PHP application currently requires sign-in, and the project database cannot be reached on `127.0.0.1:3306`. The user's instruction says to stop when a password is needed or database-loss risk exists, so no credentials were requested or entered and no database-dependent implementation was started. Resume after the user starts the correct project MySQL service and signs in to the local PHP application in the browser; then create and verify the project DB backup before any writes. Never include the password in chat.

## Checkpoint — Contacts launcher logo (2026-12-10)

- The target was clarified as the Contacts tile in the application launcher.
- Added an original local vector icon at `php-erp/public/contacts-logo.svg`; it uses the ERP's teal/plum/coral palette and a contact silhouette. No Odoo source, logo, or asset was copied.
- Updated the launcher renderer to show this image only on the Contacts tile. Other application tiles and data behavior are unchanged; an image-load fallback retains the existing generic Contacts glyph.
- This is a static frontend change. No database or business records were accessed or changed.
- Browser visual verification remains pending because the local app requires sign-in; the user instructed not to proceed when a password is needed. The icon markup and stylesheet were reviewed in source, but this checkpoint does not claim a browser-tested visual match.

## Next queued task — Contacts directory screenshot (after current task)

- User asked to defer this work until the current task has been completed and checked.
- Use the newly supplied Runbot Contacts list screenshot as the visual reference. Match the Contacts page header/logo, New action, search bar, pager (reference shows 1–80 / 204), view buttons, and the list's Name, Email, Phone, Activities, and Country columns.
- Preserve local ERP contact data and derive displayed rows/counts from the local dataset; screenshot values are layout references, not values to copy into business records.

## Checkpoint — Cross-module audit request (2026-12-11)

### Module 1 — Contacts

- **Runbot Phase 1 audit:** Inspected the live Contacts record and Sales & Purchase tab in the logged-in Runbot. Confirmed the sales fields (Salesperson, Pricelist, Payment Terms, Payment Method, Delivery Method, Incoterm, Incoterm Location, Avalara Code), purchase fields (Group RFQ, Buyer, Payment Terms, Payment Method, 1099 Box, Receipt Reminder, Supplier Currency, Incoterm, Incoterm Location), Fiscal Position, and Misc (Reference, Company, Website, Website Tags, Industry, Barcode). No reference data was saved or changed.
- **Correct local target:** `http://localhost/odoo/php-erp/public` is the PHP · MySQL ERP. It currently displays its sign-in screen. The already-open `http://localhost/odoo/#/contacts` screen is a separate browser-only prototype and is not being treated as the PHP app target for this task.
- **Local source audit:** The PHP contact form already renders identity/address/roles, Sales & Purchase, Accounting, Partner Assignment, Related Addresses, Notes, UBO, and chatter/activity. Existing migrations and `ContactRepository` include the shared contact defaults and related records. The PHP directory source is a single table with search, role/company filters, archive/restore, and permission-gated CSV export; Runbot additionally shows Kanban, Map, Hierarchy and Activity views, record pager, optional columns, advanced filters/group-by, and a broader selection action menu.
- **Confirmed UI gaps from source review:** No contact photo upload control is present in the PHP form markup. The PHP directory does not currently expose the full Runbot view switcher/pager/optional-column/filter/group-by structure. The local `Sales & Purchase` form has most business defaults but requires a logged-in browser/database audit to confirm which company options are populated and saved correctly. No claim of exact visual match is made.
- **Backup gate:** A code-only snapshot exists at `.backups/contacts-audit-20261210/project-code-before-contacts.zip`; it is not a database backup. A fresh read-only port check on 2026-12-11 found `127.0.0.1:3306` unavailable. No database dump or verified database backup exists. No database records or PHP app data were changed in this audit.
- **Status:** Contacts Phase 1 source/reference audit is checkpointed. Phase 2 implementation and Phase 3 browser/data verification are **BLOCKED** until the correct local MySQL service is available and the user signs into the PHP app. Contacts is not marked `[VERIFIED]`; Modules 2–6 have not started, preserving the requested one-module-at-a-time order.
- **Resume step:** Sign in manually in the kept-open local PHP app tab at `http://localhost/odoo/php-erp/public` and start the project's MySQL service. Then verify a database backup before any database-dependent changes. Do not share a password in chat.
- Start this task only after the current Contacts logo checkpoint is visually verified and closed.

## Later queued task — Contacts Configuration / Contact Tags

- After the current Contacts work and the queued directory screenshot task are closed, audit the Contact Tags configuration view against Runbot.
- The user reports eight dropdown/records. Open each record one by one, inspect every visible field and option, test the available interactions, and report any issue and every control that could not be reached with its reason.
- Do not edit Runbot reference records; implement only approved, matching UI behavior in the local project and preserve its existing data.
- Queue order recorded: current Contacts logo verification → Contacts directory screenshot match → Contact Tags eight-record audit.

## Browser recheck — local PHP sign-in (2026-12-10)

- Runbot Contacts list was reopened and visually checked: Contacts module icon/header, New button, search, pager `1–80 / 204`, List/Kanban/Map/Hierarchy/Activity controls, and Name/Email/Phone/Activities/Country columns are present.
- The local PHP project URL `http://localhost/odoo/php-erp/public/` still displays its Sign in form. The user's signed-in `http://localhost/odoo/#/contracts` tab is the separate root prototype, not the audited PHP app. No credentials were entered.
- The PHP tab was left ready for user sign-in. No application data or database changes were made. Contacts icon/list browser verification and subsequent Contact Tags work remain pending until the PHP app is accessible.

## Checkpoint — Contracts launcher tile removed (2026-12-11)

- Removed only the Contracts tile from the launcher application list in php-erp/public/app.js. The Contracts route and hidden navigation entry remain unchanged.
- Confirmed the launcher list no longer includes Contracts by source inspection. No tests were run.

## Checkpoint — Settings launcher icon added (2026-12-11)

- Added `php-erp/public/settings-logo.svg`, an original vector interpretation of the user-provided Settings tile reference.
- Updated only the Settings launcher mark to render that asset, with the existing glyph as a load-failure fallback; Contacts and other launcher entries are unchanged.
- This was a frontend-only change; no records or database settings were modified. Browser verification has not been performed.

## Checkpoint — Visible launcher Contracts tile removed (2026-12-11)

- The latest marked screenshot identifies the root launcher (`http://localhost/odoo/#/`): Contracts is crossed out, Contacts is marked to remain.
- Removed Contracts from the root launcher's default order and rendered launcher tile list. Existing saved launcher orders are filtered against that list, and Reset layout now also restores an order without Contracts.
- Contacts and the Contracts route/catalog behavior are unchanged; only the launcher tile is hidden. No local business records were changed.
- Refreshed the signed-in root launcher and verified in the browser that Contracts is absent and Contacts remains visible.

## Checkpoint — Purchase receipt and supplier bill workflow (2026-12-11)

- Scope confirmed from the user's screenshot URL and live local browser: `http://localhost/odoo/#/purchase` in the root `app.js` browser-localStorage prototype. The separate `php-erp` PHP/MySQL app was not modified.
- Removed the Purchase dashboard's `Receipt Review` KPI and removed the Receipt Review deep-link tab allowance. Receipt form now exposes Operations, Additional Info, and Note; direct legacy `quality-check` links normalize to Operations. Legacy receipt/QC history is left intact.
- Removed QC/Receipt Review from the visible PO progression. The status path is Purchase Order → Receipt → Vendor Bill → Payment. Goods bills use the configured bill control; the default received-quantity path waits for a confirmed receipt. Reused active linked bills and prevents a second active vendor bill for the same order; bill posting checks received quantities.
- Browser verification after reload: Purchase dashboard shows `To Receive` and `Bill To Confirm` without `Receipt Review`; PO detail shows disabled Create Bill until billable quantities exist and the four-step status path; a receipt editor opened from the screenshot route normalizes the legacy QC tab to Operations and contains no Quality Check tab/panel. No business record was saved or changed during this check.
- `node --check app.js` passed. No test suite was added or run. Fresh pre-edit code backup: `.backups/purchase-workflow-20261211/app.js.before-purchase-workflow.js`. No DB backup was available, and no DB writes were made.
- Remaining accounting limitation: receipt quantities update browser-local inventory, but automatic stock valuation journal/GRNI accrual is explicitly not connected in this prototype. Vendor bill posting creates AP, and registered payments reduce the supplier due. Full inventory valuation requires an agreed valuation method and server-side transaction/DB backup; this portion is not claimed complete.
- Added the user-facing step map and current limits to `PURCHASE_WORKFLOW_MAP_BN.md`.


## Checkpoint — Inventory optional columns and sack-equivalent stock (2026-12-11)

- Scope: root `app.js` / `theme.css` localStorage ERP prototype only. A pre-edit code/CSS/progress backup is stored at `.backups/inventory-sack-20261211/`.
- Receipts list now has the Odoo-style tune control at the far-right header. Its Optional Columns panel lists Priority, Reference, From, To, Contact, Responsible, Scheduled Date, Product Availability, Deadline, Effective Date, Source Document, Back Order of, Tracking Reference, Carrier, Destination, Weight, Shipping Weight, Shipping Volume, Operation Type, Zip, Batch Transfer, Company, Status, TikTok Status, Shopee Status, Lazada Package Status, and Amazon Synchronization Status. The Runbot screenshot's default checked columns are used. Column settings use the shared local persistence and Reset to default behavior.
- Stock report now includes a configurable Sacks column after custom stock fields. Product Inventory settings now include `Track stock in sacks`; enabling it requires a positive Sack/Bag conversion to the product's base stock unit. The base on-hand quantity remains in the stock unit; the display calculates stock-unit quantity divided by configured units per sack, with up to three decimals. No sack weight is assumed.
- Local browser verification: the receipt customize panel showed all fields and expected checked states; toggling Responsible showed/hid its column and persisted across reload; Reset to default restored the reference selection. The stock report showed the Sacks column and its customize checkbox. The detergent product showed the new Inventory checkbox and explanatory note. Its current Bag conversion is blank, so the checkbox was left off and the product was not saved.
- `node --check app.js` passed. No business records were changed and no test suite was added. The local Receipts list currently has zero rows, so populated-row rendering could not be checked in the browser. The Runbot tab had navigated to a To Do fallback; visual matching therefore uses the user's two Runbot screenshots and previously observed Runbot accessibility labels/check states.
- Remaining operator setup: open the detergent product → Unit & Purchasing Price, enter its actual base-stock quantity per Sack/Bag (for example kg per bag only if confirmed from the product specification), save, then enable Track stock in sacks. The Stock report will then show the equivalent bag count. Do not infer or reuse a sample pack weight.

## Checkpoint — Inventory Settings shared implementation (2026-12-12)

- Scope: PHP/MySQL ERP only, Inventory → Settings and Main Settings → Inventory block. The root browser prototype and other ERP modules were left untouched. A pre-edit backup of the changed working files is in `.backups/inventory-settings-phase3-20261212/`.
- Compared the live Odoo Enterprise 20 Inventory Settings panel. Implemented one canonical schema containing 9 sections and 35 controls in the observed order, with captured defaults, options, helper copy where observed, and parent/child dependencies. Helper copy not captured from Runbot was left blank instead of guessed.
- Both screens render from that same schema and read/write the same `inventory_settings` JSON object. Server-side validation is shared; the Inventory endpoint enforces `inventory.read`/`inventory.write`, and Main Settings retains its existing Settings permissions. Partial saves preserve omitted settings and the existing legacy columns/data.
- Added migration `067_inventory_settings_json.sql` using a nullable column; no columns/data are dropped or renamed. The migration was not executed because the project DB credentials are only placeholders in `.env.example`, and no database backup/connection is available.
- All 35 new controls are marked `UI-only`: the settings persist and synchronize, but this PHP project does not currently wire these options into Inventory workflows. Related features such as product lot/serial tracking and UoM conversion exist separately; their new global controls do not govern them yet. Runbot-only carrier-provider and barcode-print actions are not exposed as fake buttons because corresponding local workflows are absent.
- Verification: PHP syntax checks passed for the schema, repository, controller, and front controller; `node --check php-erp/public/app.js` and `git diff --check` passed. Direct schema checks returned 9 sections/35 fields and rejected an out-of-range purchase lead time and invalid annual date. No test runner/package build was found. Localhost served the ERP sign-in page in the browser, but this session is unauthenticated. DB-backed save/reload, dependency toggles in browser, and mobile rendering remain UNVERIFIED; migration was not run. The PHP development-server loopback check could not connect from the shell environment.

## Checkpoint — Periodic inventory valuation closing (2026-12-13)

- Scope: root local prototype at http://localhost/odoo, using app.js browser-localStorage data. Pre-edit backup: .backups/periodic-valuation-implementation-20261213/app.js.before-valuation-20261213.js.
- Runbot reference inspected: Goods category uses Periodic (at closing), Standard Price, Stock Valuation account 110100, Stock Variation 110200 (an asset in that chart), and Expense 600000. The implementation does not fabricate perpetual receipts/delivery journals. If Stock Variation is not an expense, the reviewed closing entry uses the mapped expense account as its P&L/COGS counterpart.
- Added Accounting → Review → Inventory Valuation period-end calculation: dated Goods quantities × product base-unit Standard Price compared with the posted Stock Account balance. It previews the exact debit/credit, requires a review checkbox, checks locked dates, future dates, supported method, costs, active account mappings, active Miscellaneous Operations journal, company scope and duplicate date/company postings, and saves a balanced posted closing journal locally.
- Journal source is preserved as Inventory Valuation Closing. The report now shows physical value, ledger value, adjustment, account mappings, opening/movement/ending values, and the Periodic policy limitation: no per-delivery COGS journal.
- Updated PURCHASE_WORKFLOW_MAP_BN.md with the period-end step and accounting behavior.
- Verification passed: node --check app.js, node --check inventory-valuation.js, git diff --check; isolated Node mock-ledger checks passed for Standard Price calculation, preview mapping, balanced 1,000.00 entry, duplicate guard, locked-date guard, unsupported FIFO guard, missing cost guard, negative delta, and Runbot's asset Stock Variation fallback to mapped expense.
- Browser verification: localhost Accounting → Review → Inventory Valuation loaded after refresh; the layout/style and zero-stock empty state rendered. The active localhost browser data has no Goods stock or mapped inventory balance, so a live preview/post could not be verified and no business journal was created.
- Architecture limit: this root app stores accounting and inventory records in this browser's localStorage. The separate php-erp backend remains without configured database credentials; this change does not provide cross-user/server persistence. The full real Purchase → Receipt → Bill/AP → Sales → Delivery → Invoice/AR → period-end close flow remains NOT RUN against a populated local dataset. No deployment or database migration was performed.
- Final pass: closing book balances now filter to the active company, stock quantity aggregation uses one SKU map, and the post handler checks the existing Accounting access rule before writing. An isolated mock test confirmed that foreign-company ledger balances are excluded, denied Accounting users cannot post, and the allowed adjustment remains balanced and duplicate-protected. This permission check is client-side only; the browser-local prototype has no server endpoint to enforce it.

## Checkpoint — Customer Invoicing dashboard and Purchase source integrity (2026-12-13)

- Scope: root localhost prototype only (`http://localhost/odoo`), which stores business records in this browser's localStorage. No PHP/MySQL code, DB schema, or posting data was changed.
- Customer Invoicing: added the screenshot-referenced four-step onboarding strip in order: Company Data ("Let's start!"), Documents Layout ("Customize"), Create Invoice ("First invoice sent!" only when an invoice is actually sent/posted), and Online Payments ("Activate Stripe"). Existing page routes are reused; Stripe remains explicitly unconfigured in this local prototype. The invoice list headings and compact empty state were aligned to the supplied reference.
- Purchase integrity: opening confirmed PO0010 had shown 0.00 despite its saved 44,978.00 total because draft autosave/empty editor lines recalculated a read-only document. Read-only Purchase Orders and cancelled orders now skip draft autosave restoration and total recomputation. The saved total and amount-in-words render from the order record. Missing source lines now show a warning; the record was not fabricated or edited.
- Verification by browser: local Customer Invoices showed all four onboarding steps and the reference columns; Company Data, Customize, Create Invoice and Activate Stripe routes were exercised; the unsaved draft invoice was discarded. Local PO0010 was reloaded after the fix and displayed 44,978.00, 44,978 Taka in words, and the missing-lines warning. Create Bill remained disabled and Receipt count remained 0. No receipt, invoice, bill or payment was posted.
- Verification by command: `node --check app.js` passed; `git diff --check -- app.js theme.css index.html` passed (only line-ending notices). Browser-local invoice register has 0 rows; populated invoice aggregate behavior is code-reviewed, not verified against local transaction rows.
- Remaining blocker: PO0010 has a header total but no saved product lines, so receiving stock and creating a vendor bill/AP entry safely cannot proceed from that source order. Do not create lines or alter its value without the authorized original order details. The complete Purchase → Receipt → Vendor Bill/AP → Sales → Delivery → Customer Invoice/AR → payment cycle is still not end-to-end verified against a populated dataset. This root prototype is browser-localStorage, not the separately located PHP/MySQL app.

## Checkpoint — Invoice setup steps and draft print preview audit (2026-12-13)

- Scope: root prototype at `http://localhost/odoo` only. Updated the four-step customer invoice onboarding and the shared Company Data / Documents Layout page, plus the draft print preview. `app.js`, `theme.css`, and `index.html` are the only changed code files for this checkpoint. No PHP/MySQL files or database records were changed.
- Onboarding follows the supplied order and copy: Company Data / “Let's start!”, Documents Layout / “Customize”, Create Invoice, and Online Payments / “Activate Stripe”. The icons are original inline SVG illustrations (no Odoo logo/source assets copied). A connecting line animates into view; the step cards scale from 0.86 to 1 with staggered timing. Reduced-motion settings disable these animations. The local register has zero invoices, so it correctly shows “Create Invoice”; “First invoice sent!” is driven by a real sent/posted invoice status and is not fabricated.
- “Let's start!” opens the shared Company Data editor. Its logo, name, address, phone/mobile, email/domain, website, tax/company identifiers, footer and color map into the existing active company profile and shared Sales/Purchase document header. The base currency is read-only here to avoid changing the accounting currency; it is managed from Company Profile. Documents Layout includes Light/Boxed/Bold/Striped, seven selectable font names, primary/text colors, Blank/Geometric/Custom backgrounds, tagline/details, A4/US Letter, and the existing PDF template library. QR Codes Page is explicitly disabled because QR generation is not connected.
- Company/background image uploads accept PNG/JPG/WebP up to 5 MB and are resized to at most 480 px (logo) or 1600 px (background), then stored as WebP. PDF templates accept PDF files up to 10 MB and use browser IndexedDB. Existing template files are: Customer Invoice EN 155,570 B; Customer Invoice BN 131,508 B; Purchase Invoice EN 155,918 B; Delivery Challan EN 105,551 B. Purchase Invoice BN and Delivery Challan BN have no uploaded file. There are no bundled WOFF/TTF font files; the chosen family falls back to Arial if the operating system does not provide it. The existing `company-header.png` contains fixed company name/address text as well as a logo, so it is not used as a dynamic logo (doing so would leave stale embedded company details); the Company Logo field accepts a standalone image.
- Draft Preview uses an existing draft invoice when present; otherwise it creates an in-memory sample preview (`INV/DRAFT-PREVIEW`, zero totals, “PROFORMA · DRAFT INVOICE”) and does not save an invoice. Print preview shows company header, invoice metadata, customer block, account summary, line table, amount-in-words, due/outstanding status and signature block. Print/Save PDF was not activated.
- Fixed the discovered duplicate-country display when a legacy address ends with the same country selected in Country; the preview now shows “Dhaka” and “Bangladesh” once each. Company profile fallback now updates only the matching active company (or the only company if there is exactly one), preventing an unrelated first registry row from being modified.
- Browser verification: local Invoice register displayed all four steps and the empty state; “Let's start!” opened the editor; Draft Print Preview opened the DRAFT modal and closed cleanly. Browser console reported zero errors. At 390 px, onboarding stacks to one column, the layout editor is one column, and document/body width stayed at 375 CSS px with no page-level horizontal overflow. Step and track animations were present in computed styles. No invoice, company settings, logo or background was saved/changed during verification.
- Command verification: `node --check app.js` passed; `git diff --check -- app.js theme.css index.html` passed with only the repository's LF/CRLF notices. No project test suite was run. Successful Save/Reload persistence was not exercised because the page is connected to the active local business profile and no isolated test company/database is available; this remains UNVERIFIED by running.
- Runbot note: the signed-in Runbot customer-invoice register currently has 21 invoices and does not display the setup strip; the provided screenshots were used for the onboarding visual reference. Its Review menu contains Journal Items/Audit items; bank reconciliation is under Accounting → Reconcile, and no item named “Bank Review” is present. This invoice setup checkpoint does not modify or claim completion of a separate Bank Review audit.

## Checkpoint — Inventory-linked Invoice Company Data modal (2026-12-13)

- Scope: root prototype `C:\xampp\htdocs\odoo`, Customer Invoices → Company Data onboarding step, the target area exposed through Inventory’s Invoice Settings link. Other modules and document-layout controls were not changed in this checkpoint.
- Fixed the “Let's start!” action: it now opens the screenshot-shaped “Set your company data” modal instead of sending the user to the full Invoice Layout page. The dialog has Company Name + logo, General Information / Branches tabs, the shown address/tax/LEI/company ID/currency fields, and contact/website/domain/color fields, with Save and Discard.
- Save uses the existing company-profile synchronization path and persists the shared company data plus invoice/Sales document header values. Logo upload uses the existing image validation/resizing. Branches tab lists stored branches and its Add a line action reuses the existing branch form. Currency remains the local base code `BDT`; the Runbot example displays `USD` (code, not a `$` amount), so no symbol was added to this code field.
- Visual comparison against the user screenshot: 978 px dialog width, compact company identity row, 90 px logo box, tab sizing, two-column field order, Roboto/Segoe UI typography, teal input rules and existing purple action styling. Adjusted the identity/address spacing and modal bottom spacing after the browser screenshot review. A responsive single-column field layout remains active below 680 px.
- Browser verification on localhost: invoice-register “Let's start!” opened the modal; visible field names/order, BDT code, General Information and Branches tabs, and Add a line were present. Save closed the modal and showed “Company data saved and synchronized with invoice documents.” After page reload the company name/address/currency and other fields reappeared. Discard closed without applying additional edits. Save was performed with the existing unchanged local company values; no test values or logos were introduced.
- Runbot was inspected read-only. The signed-in register contained 21 invoices and no setup strip, so exact field labels/layout were compared to the supplied Runbot screenshot; its example currency remains USD and its business values were not copied.
- Verification commands: `node --check app.js` passed; `git diff --check` passed (Git emitted only line-ending notices). Browser visual state and persistence after reload were checked. No accounting amounts, invoice records, database schema, or other modules were altered.
## Checkpoint — Isolated ERP flow audit (2026-12-14)

- Target audited: `php-erp` (PHP/PDO MySQL), separate from the root localStorage prototype. Read selected purchase, stock/valuation, sales, invoicing, accounting and authentication paths; compared the supplied Inventory Deliveries screen with the live Runbot reference.
- Used a newly created isolated `depo_erp_audit` database and test-only HTTP session. Purchase 100 × BDT 500 → receipt → posted supplier bill → split payments; then sale 60 × BDT 800 → delivery → posted invoice → split receipts. Both payment residuals reconciled to zero; duplicate bill/invoice generation was blocked.
- Reconciliation passed: closing stock 40 units / BDT 20,000 FIFO value; COGS BDT 30,000; revenue BDT 48,000; net profit BDT 18,000; 10 posted moves balanced; Trial Balance debit/credit both BDT 50,000; AR/AP/clearing residuals zero.
- Test transcript and audit reports are under `php-erp/audit/2026-12-14/`. No application source or business database was changed in this audit pass. Pre-existing modified work was preserved.
- Read-only browser inspection of `localhost/odoo/php-erp/public/#launcher` showed the sign-in page; stored credentials were not submitted. The authenticated PHP UI still needs a user sign-in to continue visual verification.
- The temporary isolated DB/runtime directory was removed after verifying its PHP/MariaDB processes and test ports were stopped. The reconciliation transcript remains in the audit folder.
- The PHP-target UI was not exercised in a real browser. Inventory delivery register gaps, mobile/reference parity, taxes, partials, returns, periods, concurrency and other module regressions remain open. Verdict: **PARTIALLY VERIFIED**, not client-handoff complete.
