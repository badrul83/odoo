/* Periodic inventory closing for the root browser-local ERP prototype.
 * Uses posted ledger balances and current inventory records; it never creates
 * movement-level valuation entries (Runbot category policy is Periodic).
 */
function inventoryValuationAccountCode(value) {
  const match = String(value || "").trim().match(/^([A-Za-z0-9.-]+)/);
  return match ? match[1] : "";
}

function inventoryValuationCurrentCompany() {
  return String(state.settings?.companyName || "Arafat Chemical Works").trim();
}

function inventoryValuationAccountingItems(options = {}) {
  const company = inventoryValuationCurrentCompany();
  return accountingItems(options).filter((item) => String(item.company || company).trim() === company);
}

function inventoryValuationClosingSnapshot(asOf) {
  const date = String(asOf || "");
  const blockers = [];
  const today = inputLocalDate();
  const company = inventoryValuationCurrentCompany();
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || Number.isNaN(new Date(date + "T12:00:00").getTime())) {
    blockers.push("Choose a valid closing date.");
  }
  if (date > today) blockers.push("A future date cannot be valued from today's stock records.");
  if (state.accountingSettings?.lockDate && date <= String(state.accountingSettings.lockDate)) {
    blockers.push("This date is locked through " + invoiceDateText(state.accountingSettings.lockDate) + ".");
  }

  const balances = Array.isArray(state.inventoryBalances) ? state.inventoryBalances : [];
  const products = Array.isArray(salesProducts) ? salesProducts : [];
  const quantityBySku = new Map();
  balances.forEach((row) => {
    const sku = String(row.sku || "");
    if (sku) quantityBySku.set(sku, (quantityBySku.get(sku) || 0) + Number(row.qty || 0));
  });
  const productsBySku = new Map(products.map((product) => [String(product.sku || ""), product]).filter(([sku]) => sku));
  const orphanSkus = [...new Set(balances.filter((row) => Number(row.qty || 0) > 0 && !productsBySku.has(String(row.sku || ""))).map((row) => String(row.sku || "")))];
  if (orphanSkus.length) blockers.push("Stock exists for SKU(s) without a product record: " + orphanSkus.join(", ") + ".");

  const buckets = new Map();
  const mappings = [];
  const mappingNotes = new Set();
  for (const product of products) {
    if (inventoryStockProductType(product) !== "Goods") continue;
    const sku = String(product.sku || "");
    const currentQty = quantityBySku.get(sku) || 0;
    const historicalProduct = Object.assign({}, product, { onHand: currentQty });
    const qty = Math.max(0, Number(inventoryStockHistoricalQty(historicalProduct, date) || 0));
    const category = categories.find((item) => String(item.name || "").trim().toLowerCase() === String(product.category || "").trim().toLowerCase()) || {};
    const categoryCompany = String(product.company || category.company || "").trim();
    if (categoryCompany && categoryCompany !== company) {
      if (qty > 0) blockers.push(product.name + " belongs to another company; company-scoped valuation is not supported in this local view.");
      continue;
    }
    const valuation = String(product.inventoryValuation || category.inventoryValuation || "periodic").toLowerCase();
    const costing = String(product.costingMethod || category.costingMethod || "standard").toLowerCase();
    const stockCode = inventoryValuationAccountCode(product.stockAccount || category.stockAccount || "1200");
    const configuredVariationCode = inventoryValuationAccountCode(product.stockVariationAccount || category.stockVariationAccount || "");
    const configuredVariation = configuredVariationCode ? accountingAccount(configuredVariationCode) : null;
    const expenseCode = inventoryValuationAccountCode(product.expenseAccount || category.expenseAccount || "500000");
    const expenseAccount = expenseCode ? accountingAccount(expenseCode) : null;
    if (configuredVariationCode && !configuredVariation) {
      const warning = (product.name || sku) + " has an unmapped Stock Variation account (" + configuredVariationCode + ").";
      if (qty > 0) blockers.push(warning);
    }
    const counterAccount = configuredVariation?.type === "expense" && configuredVariation.active !== false
      ? configuredVariation
      : expenseAccount?.type === "expense" && expenseAccount.active !== false ? expenseAccount : null;
    if (configuredVariation && configuredVariation.active !== false && configuredVariation.type !== "expense" && expenseAccount?.type === "expense" && expenseAccount.active !== false && qty > 0) {
      mappingNotes.add(configuredVariationCode + " (" + configuredVariation.name + ") is an asset account; periodic closing uses the mapped Expense account " + expenseCode + " (" + expenseAccount.name + ") as the P&L counterpart.");
    }
    const counterCode = String(counterAccount?.code || "");
    const key = stockCode + "|" + counterCode;
    let bucket = buckets.get(key);
    if (!bucket) {
      bucket = { stockCode, counterCode, counterAccount, productCount: 0, quantity: 0, value: 0, products: [], warnings: [] };
      buckets.set(key, bucket);
    }
    bucket.products.push(product.name || sku || "Product");
    if (qty > 0) {
      bucket.productCount += 1;
      bucket.quantity += qty;
      if (valuation !== "periodic") bucket.warnings.push((product.name || sku) + " uses " + valuation + " valuation; only periodic closing is supported.");
      if (costing !== "standard") bucket.warnings.push((product.name || sku) + " uses " + costing + " costing; only Standard Price is supported.");
      const rawCost = product.cost ?? product.purchasePrice ?? product.purchaseUnitPrice;
      const unitCost = Number(rawCost);
      if (rawCost === undefined || rawCost === null || String(rawCost).trim() === "" || !Number.isFinite(unitCost) || unitCost <= 0) {
        bucket.warnings.push((product.name || sku) + " has stock but no positive Standard Price in the product's base stock unit.");
      } else {
        bucket.value += qty * unitCost;
      }
    }
    if (!stockCode) bucket.warnings.push((product.name || sku) + " has no Stock Account mapping.");
    if (!accountingAccount(stockCode) || accountingAccount(stockCode).type !== "asset" || accountingAccount(stockCode).active === false) {
      bucket.warnings.push((product.name || sku) + " must map to an active asset Stock Account.");
    }
    if (!counterAccount) {
      bucket.warnings.push((product.name || sku) + " needs an active expense account for the closing COGS/stock variation.");
    }
    mappings.push({ category: product.category || "Uncategorized", stockCode, counterCode });
  }

  const allItems = date ? inventoryValuationAccountingItems({ end: date }) : [];
  const candidates = [...buckets.values()].map((bucket) => {
    const account = accountingAccount(bucket.stockCode);
    const book = account ? accountingNaturalBalance(allItems, account) : 0;
    return Object.assign(bucket, { stockAccount: account || null, book, target: roundAccounting(bucket.value) });
  }).filter((bucket) => bucket.productCount > 0 || Math.abs(bucket.book) >= 0.005);
  const activeStockCodes = new Map();
  candidates.forEach((bucket) => activeStockCodes.set(bucket.stockCode, (activeStockCodes.get(bucket.stockCode) || 0) + 1));
  candidates.forEach((bucket) => {
    if (activeStockCodes.get(bucket.stockCode) > 1) bucket.warnings.push("The same Stock Account is paired with multiple closing expense accounts; the ledger balance cannot be allocated safely.");
    bucket.warnings.forEach((message) => blockers.push(message));
    bucket.difference = roundAccounting(bucket.target - bucket.book);
  });

  if (!candidates.length && !orphanSkus.length) blockers.push("No Goods stock or mapped inventory balance is available for closing valuation.");
  const journal = accountingUsableJournals().find((item) => item.type === "misc" && item.active !== false) || null;
  if (!journal) blockers.push("An active Miscellaneous Operations journal is required.");
  const duplicate = date && (state.accountingEntries || []).find((entry) =>
    entry.status === "Posted"
    && entry.sourceType === "inventory_valuation_closing"
    && String(entry.inventoryValuationAsOfDate || entry.date || "") === date
    && String(entry.company || company) === company);
  if (duplicate) blockers.push("A posted inventory closing adjustment already exists for this company and date (" + duplicate.ref + ").");

  const groups = candidates.map((bucket) => ({
    stockCode: bucket.stockCode,
    stockAccount: bucket.stockAccount,
    counterCode: bucket.counterCode,
    counterAccount: bucket.counterAccount,
    productCount: bucket.productCount,
    quantity: roundAccounting(bucket.quantity),
    target: bucket.target,
    book: roundAccounting(bucket.book),
    difference: bucket.difference,
    products: bucket.products,
  }));
  const totalPhysical = roundAccounting(groups.reduce((sum, group) => sum + group.target, 0));
  const totalBook = roundAccounting(groups.reduce((sum, group) => sum + group.book, 0));
  const totalDifference = roundAccounting(groups.reduce((sum, group) => sum + group.difference, 0));
  const signature = JSON.stringify({ date, company, groups: groups.map((group) => [group.stockCode, group.counterCode, group.quantity, group.target, group.book, group.difference]) });
  return { date, company, journal, blockers: [...new Set(blockers)], notes: [...mappingNotes], groups, totalPhysical, totalBook, totalDifference, signature, mappings };
}

function inventoryValuationSplit(value) {
  const amount = roundAccounting(value);
  return { debit: amount > 0 ? amount : 0, credit: amount < 0 ? Math.abs(amount) : 0 };
}

function inventoryValuationClosingTable(snapshot, includeHeader) {
  const rows = snapshot.groups.map((group) => {
    return "<tr><td><strong>" + escapeHtml(group.stockCode + " · " + (group.stockAccount?.name || "Stock Account")) + "</strong><small>" + escapeHtml(group.productCount + " stocked product(s) · " + group.quantity.toLocaleString("en-US", { maximumFractionDigits: 3 }) + " units") + "</small></td><td>" + escapeHtml(group.counterCode + " · " + (group.counterAccount?.name || "Expense")) + "</td><td>" + accountingAmount(group.book) + "</td><td>" + accountingAmount(group.target) + "</td><td>" + accountingAmount(group.difference) + "</td></tr>";
  }).join("");
  return "<div class=\"accounting-inventory-close-table-wrap\"><table class=\"accounting-inventory-close-table\"><thead><tr><th>Stock Account</th><th>Closing COGS / Variation</th><th>Ledger Value</th><th>Physical Value</th><th>Adjustment</th></tr></thead><tbody>" + rows + "</tbody></table></div>";
}

function openInventoryValuationCloseModal() {
  const snapshot = inventoryValuationClosingSnapshot(state.accountingRange.end || inputLocalDate());
  if (snapshot.blockers.length || Math.abs(snapshot.totalDifference) < 0.005) {
    showToast(snapshot.blockers[0] || "The stock ledger already matches the physical valuation.");
    return;
  }
  const lines = [];
  snapshot.groups.forEach((group) => {
    if (Math.abs(group.difference) < 0.005) return;
    if (group.difference > 0) {
      lines.push({ accountCode: group.stockCode, label: "Periodic inventory closing · " + snapshot.date, debit: group.difference, credit: 0 });
      lines.push({ accountCode: group.counterCode, label: "Closing stock reduces COGS · " + snapshot.date, debit: 0, credit: group.difference });
    } else {
      lines.push({ accountCode: group.counterCode, label: "Closing stock / COGS adjustment · " + snapshot.date, debit: Math.abs(group.difference), credit: 0 });
      lines.push({ accountCode: group.stockCode, label: "Periodic inventory closing · " + snapshot.date, debit: 0, credit: Math.abs(group.difference) });
    }
  });
  const totalDebit = roundAccounting(lines.reduce((sum, line) => sum + line.debit, 0));
  const totalCredit = roundAccounting(lines.reduce((sum, line) => sum + line.credit, 0));
  const ref = "INV/VAL/" + snapshot.date.replaceAll("-", "");
  const detailRows = lines.map((line) => "<tr><td>" + escapeHtml(line.accountCode) + " · " + escapeHtml(accountingAccountName(line.accountCode)) + "</td><td>" + escapeHtml(line.label) + "</td><td>" + accountingAmount(line.debit) + "</td><td>" + accountingAmount(line.credit) + "</td></tr>").join("");
  const content = "<header class=\"modal-header\"><div><h2>Review Inventory Closing Adjustment</h2><p>" + escapeHtml(ref + " · " + snapshot.date + " · " + snapshot.journal.name) + "</p></div><button class=\"modal-close\" type=\"button\" data-inventory-valuation-action=\"close\" aria-label=\"Close\">×</button></header>"
    + "<div class=\"modal-body accounting-inventory-close-body\"><p class=\"modal-help\">Periodic valuation · Standard Price. Review the opening inventory, product costs, and account mappings before posting this closing entry.</p>"
    + (snapshot.notes.length ? "<div class=\"accounting-note\"><strong>Account mapping note</strong><span>" + snapshot.notes.map(escapeHtml).join(" ") + "</span></div>" : "")
    + "<section class=\"accounting-inventory-close-summary\"><div><span>Physical stock value</span><strong>" + accountingAmount(snapshot.totalPhysical) + "</strong></div><div><span>Stock ledger value</span><strong>" + accountingAmount(snapshot.totalBook) + "</strong></div><div><span>Adjustment</span><strong>" + accountingAmount(snapshot.totalDifference) + "</strong></div></section>"
    + inventoryValuationClosingTable(snapshot, true)
    + "<div class=\"accounting-inventory-close-table-wrap\"><table class=\"accounting-inventory-close-lines\"><thead><tr><th>Account</th><th>Label</th><th>Debit</th><th>Credit</th></tr></thead><tbody>" + detailRows + "</tbody><tfoot><tr><th colspan=\"2\">Balanced total · " + accountingAmount(totalDebit) + "</th><th>" + accountingAmount(totalDebit) + "</th><th>" + accountingAmount(totalCredit) + "</th></tr></tfoot></table></div>"
    + "<label class=\"accounting-inventory-close-confirm\"><input type=\"checkbox\" data-inventory-valuation-confirm><span>I reviewed the stock quantities, standard costs, account mappings, and opening inventory balance.</span></label>"
    + "<p class=\"accounting-inventory-close-warning\">This posts one dated closing adjustment to the local browser ledger. Periodic valuation does not post COGS on each delivery; this entry recognizes the closing stock adjustment for the selected date.</p></div>"
    + "<footer class=\"modal-footer\"><button type=\"button\" class=\"action-button secondary\" data-inventory-valuation-action=\"close\">Discard</button><button type=\"button\" class=\"action-button\" data-inventory-valuation-action=\"post\" data-valuation-ref=\"" + escapeHtml(ref) + "\" data-valuation-signature=\"" + escapeHtml(snapshot.signature) + "\" disabled>Post Adjustment</button></footer>";
  openModal(content, false);
}

function postInventoryValuationClosing(button) {
  if (typeof localAuthCanUse === "function" && !localAuthCanUse("accounting", state.page)) {
    showToast("Your account does not have access to post accounting entries.");
    return;
  }
  if (!modalRoot?.querySelector("[data-inventory-valuation-confirm]")?.checked) {
    showToast("Review the valuation and confirm the checklist before posting.");
    return;
  }
  const snapshot = inventoryValuationClosingSnapshot(state.accountingRange.end || inputLocalDate());
  if (snapshot.blockers.length) {
    showToast(snapshot.blockers[0]);
    return;
  }
  if (snapshot.signature !== button.dataset.valuationSignature) {
    openInventoryValuationCloseModal();
    showToast("Stock or ledger values changed. Review the updated adjustment before posting.");
    return;
  }
  if (Math.abs(snapshot.totalDifference) < 0.005) {
    showToast("The stock ledger already matches the physical valuation.");
    closeModal();
    render();
    return;
  }
  const reference = "INV/VAL/" + snapshot.date.replaceAll("-", "");
  if ((state.accountingEntries || []).some((entry) => entry.status === "Posted" && entry.sourceType === "inventory_valuation_closing" && String(entry.inventoryValuationAsOfDate || entry.date || "") === snapshot.date && String(entry.company || snapshot.company) === snapshot.company)) {
    showToast("This closing date has already been posted.");
    return;
  }
  const lines = [];
  snapshot.groups.forEach((group) => {
    if (Math.abs(group.difference) < 0.005) return;
    if (group.difference > 0) {
      lines.push({ accountCode: group.stockCode, label: "Periodic inventory closing · " + snapshot.date, debit: group.difference, credit: 0 });
      lines.push({ accountCode: group.counterCode, label: "Closing stock reduces COGS · " + snapshot.date, debit: 0, credit: group.difference });
    } else {
      lines.push({ accountCode: group.counterCode, label: "Closing stock / COGS adjustment · " + snapshot.date, debit: Math.abs(group.difference), credit: 0 });
      lines.push({ accountCode: group.stockCode, label: "Periodic inventory closing · " + snapshot.date, debit: 0, credit: Math.abs(group.difference) });
    }
  });
  const debit = roundAccounting(lines.reduce((sum, line) => sum + Number(line.debit || 0), 0));
  const credit = roundAccounting(lines.reduce((sum, line) => sum + Number(line.credit || 0), 0));
  if (debit <= 0 || Math.abs(debit - credit) >= 0.005) {
    showToast("The adjustment is not balanced. No journal entry was saved.");
    return;
  }
  const entry = {
    id: "inventory-valuation-" + Date.now() + "-" + Math.random().toString(36).slice(2, 7),
    ref: reference,
    date: snapshot.date,
    inventoryValuationAsOfDate: snapshot.date,
    journal: snapshot.journal.name,
    company: snapshot.company,
    partner: "",
    status: "Posted",
    source: "Inventory Valuation Closing",
    sourceType: "inventory_valuation_closing",
    sourceId: reference,
    lines,
  };
  state.accountingEntries.push(entry);
  if (!persistAccountingCollection("odooAccountingEntries", state.accountingEntries)) {
    state.accountingEntries.pop();
    return;
  }
  closeModal();
  render();
  showToast("Inventory closing adjustment " + reference + " posted to the local browser ledger.");
}

function renderAccountingInventoryValuation() {
  const end = String(state.accountingRange.end || inputLocalDate());
  const snapshot = inventoryValuationClosingSnapshot(end);
  const canPreview = !snapshot.blockers.length && Math.abs(snapshot.totalDifference) >= 0.005;
  const blockers = snapshot.blockers.length
    ? "<div class=\"accounting-note accounting-caution\"><strong>Review required before posting</strong><span>" + snapshot.blockers.map(escapeHtml).join(" ") + "</span></div>"
    : Math.abs(snapshot.totalDifference) < 0.005
      ? "<div class=\"accounting-note\"><strong>Valuation is balanced</strong><span>Physical stock value matches the posted Stock Account balance as of this date.</span></div>"
      : "<div class=\"accounting-note\"><strong>Ready for review</strong><span>Preview the dated closing adjustment and confirm the opening stock and account mappings before posting.</span></div>";
  const mappingNote = snapshot.notes.length ? "<div class=\"accounting-note\"><strong>Account mapping note</strong><span>" + snapshot.notes.map(escapeHtml).join(" ") + "</span></div>" : "";
  const toolbar = "<section class=\"page-toolbar accounting-toolbar accounting-bs-toolbar accounting-inventory-valuation-toolbar\"><div class=\"toolbar-title\"><button class=\"action-button accounting-inventory-generate\" type=\"button\" data-inventory-valuation-action=\"preview\" " + (canPreview ? "" : "disabled") + " title=\"" + escapeHtml(canPreview ? "Review the proposed periodic closing adjustment." : snapshot.blockers[0] || "No adjustment is required.") + "\">Preview Adjustment</button><span class=\"page-title\">Inventory Valuation</span></div><div class=\"accounting-bs-filter-bar\"><label class=\"accounting-bs-filter-chip accounting-bs-as-of\"><span class=\"accounting-bs-filter-icon\">" + icon("calendar") + "</span><span>As of</span><input type=\"date\" data-accounting-range=\"end\" value=\"" + escapeHtml(end) + "\" aria-label=\"Inventory valuation as-of date\"></label></div></section>";
  const summary = "<section class=\"accounting-inventory-close-summary accounting-inventory-close-summary-page\"><div><span>Physical stock value</span><strong>" + accountingAmount(snapshot.totalPhysical) + "</strong></div><div><span>Stock ledger value</span><strong>" + accountingAmount(snapshot.totalBook) + "</strong></div><div><span>Closing adjustment</span><strong>" + accountingAmount(snapshot.totalDifference) + "</strong></div></section>";
  const fiscalStart = accountingFiscalStart(end, state.accountingSettings.fiscalYearStart);
  const dayBefore = new Date(fiscalStart + "T12:00:00");
  dayBefore.setDate(dayBefore.getDate() - 1);
  const openingEnd = dayBefore.getFullYear() + "-" + String(dayBefore.getMonth() + 1).padStart(2, "0") + "-" + String(dayBefore.getDate()).padStart(2, "0");
  const movementItems = inventoryValuationAccountingItems({ start: fiscalStart, end }).filter((item) => snapshot.groups.some((group) => String(group.stockCode) === String(item.accountCode)));
  const valueCell = (value) => "<td class=\"accounting-inventory-value" + (Math.abs(Number(value || 0)) < 0.005 ? " is-zero" : "") + "\">" + accountingAmount(value) + "</td>";
  const section = (title, expandable) => "<tr class=\"accounting-inventory-section\"><th colspan=\"3\">" + (expandable ? "<button type=\"button\" data-inventory-valuation-expand aria-expanded=\"" + String(Boolean(state.accountingInventoryValuationExpanded)) + "\"><span aria-hidden=\"true\">" + (state.accountingInventoryValuationExpanded ? "▾" : "▸") + "</span>" + escapeHtml(title) + "</button>" : escapeHtml(title)) + "</th></tr>";
  const rowsForAccounts = (kind) => snapshot.groups.map((group) => {
    const account = group.stockAccount;
    let debit = 0, credit = 0, label = group.stockCode + " " + (account?.name || "Stock Account");
    if (kind === "opening") {
      const opening = account ? accountingNaturalBalance(inventoryValuationAccountingItems({ end: openingEnd }), account) : 0;
      const split = inventoryValuationSplit(opening); debit = split.debit; credit = split.credit;
    } else if (kind === "movement") {
      const items = movementItems.filter((item) => String(item.accountCode) === String(group.stockCode));
      debit = roundAccounting(items.reduce((sum, item) => sum + Number(item.debit || 0), 0));
      credit = roundAccounting(items.reduce((sum, item) => sum + Number(item.credit || 0), 0));
    } else {
      const split = inventoryValuationSplit(group.target); debit = split.debit; credit = split.credit;
      label += " · Physical ending value";
    }
    return "<tr class=\"accounting-inventory-account-row\"><td><span>" + escapeHtml(label) + "</span></td>" + valueCell(debit) + valueCell(credit) + "</tr>";
  }).join("") || "<tr class=\"accounting-inventory-detail-row\"><td colspan=\"3\">No mapped inventory accounts for this date.</td></tr>";
  const expandedEntries = state.accountingInventoryValuationExpanded
    ? movementItems.map((item) => "<tr class=\"accounting-inventory-detail-row\"><td><span>" + escapeHtml(invoiceDateText(item.date) + " · " + item.ref + " · " + item.journal + " · " + (item.partner || "—") + " · " + (item.label || "")) + "</span></td>" + valueCell(item.debit) + valueCell(item.credit) + "</tr>").join("")
      || "<tr class=\"accounting-inventory-detail-row\"><td colspan=\"3\">No posted stock-account movements in this fiscal period.</td></tr>"
    : "";
  const spacer = "<tr class=\"accounting-inventory-spacer\" aria-hidden=\"true\"><td colspan=\"3\"></td></tr>";
  const table = "<section class=\"accounting-inventory-valuation-card\" aria-label=\"Inventory Valuation\"><table class=\"accounting-inventory-valuation-table\"><thead><tr><th scope=\"col\" aria-label=\"Valuation line\"></th><th scope=\"col\">Debit</th><th scope=\"col\">Credit</th></tr></thead><tbody>" + section("Initial Balance", false) + rowsForAccounts("opening") + spacer + section("Stock Account Movements", true) + rowsForAccounts("movement") + expandedEntries + spacer + section("Ending Stock · Physical Value", false) + rowsForAccounts("ending") + "</tbody></table></section>";
  const mappingRows = snapshot.groups.map((group) => "<tr><td>" + escapeHtml(group.stockCode + " · " + (group.stockAccount?.name || "")) + "</td><td>" + escapeHtml(group.counterCode + " · " + (group.counterAccount?.name || "")) + "</td><td>" + escapeHtml(String(group.productCount)) + "</td></tr>").join("");
  const mappings = "<section class=\"accounting-inventory-mappings\"><h2>Closing account mapping</h2><div class=\"accounting-inventory-close-table-wrap\"><table class=\"accounting-inventory-close-table\"><thead><tr><th>Stock Account</th><th>Expense / COGS Account</th><th>Products with stock</th></tr></thead><tbody>" + (mappingRows || "<tr><td colspan=\"3\">No closing account mappings available.</td></tr>") + "</tbody></table></div></section>";
  const note = "<p class=\"accounting-inventory-valuation-note\">Periodic (at closing) · Standard Price. Purchase receipts and deliveries update physical stock but do not post perpetual valuation journals. This report compares ending physical stock with the Stock Account; the reviewed closing adjustment offsets the mapped expense/COGS account. It does not create a separate COGS entry for every delivery.</p>";
  return toolbar + blockers + mappingNote + summary + table + mappings + note;
}

document.addEventListener("click", (event) => {
  const control = event.target.closest?.("[data-inventory-valuation-action]");
  if (!control) return;
  event.preventDefault();
  event.stopPropagation();
  event.stopImmediatePropagation();
  const action = control.dataset.inventoryValuationAction;
  if (action === "preview") openInventoryValuationCloseModal();
  else if (action === "post") postInventoryValuationClosing(control);
  else if (action === "close") closeModal();
}, true);

document.addEventListener("change", (event) => {
  if (!event.target.matches?.("[data-inventory-valuation-confirm]")) return;
  const button = modalRoot?.querySelector("[data-inventory-valuation-action=\"post\"]");
  if (button) button.disabled = !event.target.checked;
}, true);

if (typeof state !== "undefined" && state.page === "accounting-inventory-valuation" && typeof render === "function") render();
