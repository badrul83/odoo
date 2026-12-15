(function () {
    'use strict';

    const scriptUrl = document.currentScript?.src || window.location.href;
    const stylesheetUrl = new URL('./shared-document-print.css', scriptUrl).href;

    function text(value) {
        return value === null || value === undefined || value === '' ? '' : String(value);
    }

    function escapeHtml(value) {
        return text(value).replace(/[&<>"']/g, (character) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        })[character]);
    }

    function amount(value) {
        const parsed = Number(value);
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function numberText(value, digits = 3) {
        return new Intl.NumberFormat('en-US', { maximumFractionDigits: digits }).format(amount(value));
    }

    function money(value) {
        return new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount(value));
    }

    function dateText(value) {
        const raw = text(value);
        if (!raw) return '—';
        const isoDate = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (isoDate) return `${isoDate[3]}-${isoDate[2]}-${isoDate[1]}`;
        const parsed = new Date(raw.replace(' ', 'T'));
        return Number.isNaN(parsed.getTime()) ? raw : parsed.toLocaleDateString('en-GB', { timeZone: 'Asia/Dhaka' });
    }

    function timeText(value) {
        const raw = text(value);
        if (!raw) return '—';
        const parsed = new Date(raw.replace(' ', 'T'));
        return Number.isNaN(parsed.getTime()) ? '—' : parsed.toLocaleTimeString('en-BD', { hour: '2-digit', minute: '2-digit', hour12: true, timeZone: 'Asia/Dhaka' });
    }

    const smallNumbers = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    const tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    function underThousand(value) {
        const words = [];
        if (value >= 100) {
            words.push(smallNumbers[Math.floor(value / 100)], 'Hundred');
            value %= 100;
        }
        if (value >= 20) {
            words.push(tens[Math.floor(value / 10)]);
            value %= 10;
        }
        if (value > 0) words.push(smallNumbers[value]);
        return words.join(' ');
    }

    function integerWords(value) {
        let number = Math.floor(Math.abs(value));
        if (!number) return 'Zero';
        const groups = [[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [1, '']];
        const words = [];
        for (const [size, label] of groups) {
            if (number < size) continue;
            const group = Math.floor(number / size);
            number %= size;
            words.push(underThousand(group));
            if (label) words.push(label);
        }
        return words.join(' ');
    }

    function amountInWords(value, currencyCode) {
        const minorUnits = Math.round(Math.abs(amount(value)) * 100);
        const whole = Math.floor(minorUnits / 100);
        const subunit = minorUnits % 100;
        const unit = String(currencyCode || 'BDT').toUpperCase() === 'BDT' ? 'Taka' : String(currencyCode || 'BDT').toUpperCase();
        return `${unit} ${integerWords(whole)}${subunit ? ` and ${integerWords(subunit)} Paisa` : ''} Only`;
    }

    function addressLines(value) {
        const address = value || {};
        return [
            address.street,
            address.street2,
            [address.postal_code, address.city].filter(Boolean).join(' '),
            address.state,
            address.country_code
        ].map(text).filter(Boolean);
    }

    function formattedAddress(lines) {
        return lines.map((line) => `<p>${escapeHtml(line)}</p>`).join('');
    }

    function getPresentation(kind, record) {
        if (kind === 'purchase') {
            const order = record || {};
            const isOrder = order.state === 'purchase';
            return {
                partyLabel: 'Supplier',
                referenceLabel: 'Purchase Order No.',
                title: isOrder ? 'Purchase Order' : 'Request for Quotation',
                reference: order.name,
                partyName: order.supplier_name,
                partnerReferenceLabel: 'Supplier Ref. No.',
                partnerReference: order.vendor_reference,
                documentDate: order.order_date,
                dueDate: order.expected_arrival,
                issuedBy: order.buyer_name,
                destination: order.warehouse_name,
                receiverName: order.receiver_name,
                terms: order.payment_terms_name,
                state: order.state,
                total: order.total_amount,
                currency: order.currency_code
            };
        }
        if (kind === 'sales') {
            const order = record || {};
            const isOrder = order.state === 'sale';
            return {
                partyLabel: 'Customer',
                referenceLabel: isOrder ? 'Sales Order No.' : 'Quotation No.',
                title: isOrder ? 'Sales Order' : 'Sales Quotation',
                reference: order.name,
                partyName: order.customer_name,
                partnerReferenceLabel: 'Customer Ref. No.',
                partnerReference: order.client_order_ref,
                documentDate: order.order_date,
                dueDate: order.validity_date,
                issuedBy: order.salesperson_name,
                destination: order.delivery_contact_name,
                receiverName: order.receiver_name || order.delivery_contact_name,
                terms: order.payment_terms_name,
                state: order.state,
                total: order.total_amount,
                currency: order.currency_code
            };
        }
        const invoice = record || {};
        const isVendor = kind === 'vendor-bill' || String(invoice.kind || '').startsWith('in_');
        const isCredit = invoice.document_type === 'credit_note' || invoice.document_type === 'vendor_credit_note';
        return {
            partyLabel: isVendor ? 'Supplier' : isCredit ? 'Credit To' : 'Customer',
            referenceLabel: isVendor ? 'Vendor Bill No.' : isCredit ? 'Credit Note No.' : 'Invoice No.',
            title: isVendor ? (isCredit ? 'Vendor Credit Note' : 'Vendor Bill') : isCredit ? 'Customer Credit Note' : 'Customer Invoice',
            reference: invoice.name,
            partyName: isVendor ? invoice.supplier_name : invoice.invoice_contact_name || invoice.customer_name,
            partnerReferenceLabel: isVendor ? 'Supplier Ref. No.' : 'Customer Ref. No.',
            partnerReference: invoice.vendor_reference || invoice.origin || invoice.sales_order_name,
            documentDate: isVendor ? invoice.bill_date : invoice.invoice_date,
            dueDate: invoice.due_date,
            issuedBy: invoice.issued_by_name,
            destination: invoice.purchase_order_name || invoice.sales_order_name,
            receiverName: invoice.receiver_name || invoice.delivery_contact_name || invoice.invoice_contact_name,
            terms: invoice.payment_terms_name,
            state: invoice.state,
            total: invoice.total_amount,
            currency: invoice.currency_code
        };
    }

    function lineSupply(line) {
        const unit = text(line.uom_abbreviation || line.abbreviation || line.uom_name || line.unit || '—');
        const factor = amount(line.uom_factor);
        const stockFactor = amount(line.product_uom_factor);
        const ratio = factor > 0 && stockFactor > 0 ? factor / stockFactor : 0;
        const stockUnit = text(line.product_uom_abbreviation || line.stock_uom_abbreviation || line.product_uom_name || line.stock_uom_name);
        const conversion = ratio > 0 && stockUnit ? `${numberText(ratio)} ${stockUnit}` : '';
        return conversion ? `${unit} · ${conversion}` : unit;
    }

    function lineMarkup(line, index, currencyCode, displayMoney = money) {
        const description = text(line.description || line.product_name || '—');
        const productClass = ({ cp: 'CP', non_cp: 'Non-CP', unclassified: 'Unclassified' })[String(line.product_class || '').toLowerCase()] || '—';
        const discount = amount(line.discount_percent);
        const details = discount > 0 ? `Discount ${numberText(discount, 2)}%` : '';
        const lineTotal = line.total !== undefined ? line.total : amount(line.subtotal) + amount(line.tax_amount);
        const descriptionMarkup = escapeHtml(description).replaceAll('\n', '<br>');
        return `<tr><td class="doc-sl">${index + 1}</td><td class="doc-description"><strong>${descriptionMarkup}</strong>${details ? `<small>${escapeHtml(details)}</small>` : ''}</td><td class="doc-cp"><span>${escapeHtml(productClass)}</span></td><td class="doc-number">${escapeHtml(displayMoney(line.unit_price))}</td><td class="doc-supply">${escapeHtml(lineSupply(line))}</td><td class="doc-number">${escapeHtml(numberText(line.quantity))}</td><td class="doc-number">${escapeHtml(displayMoney(lineTotal))}</td></tr>`;
    }

    function summaryMarkup(record, lines, total, currencyCode, displayMoney = money) {
        const payments = record.amount_paid !== undefined
            ? amount(record.amount_paid)
            : (record.payments || []).reduce((sum, payment) => sum + amount(payment.amount), 0);
        const adjustments = record.amount_credited !== undefined
            ? amount(record.amount_credited)
            : (record.credit_notes || []).reduce((sum, note) => sum + amount(note.amount_applied), 0);
        const previousAmount = amount(record.previous_outstanding);
        const isCredit = record.document_type === 'credit_note' || record.document_type === 'vendor_credit_note';
        const currentOpen = record.amount_residual !== undefined && record.state === 'posted'
            ? amount(record.amount_residual)
            : Math.max(0, amount(total) - payments - adjustments);
        const signedCurrentOpen = isCredit ? -currentOpen : currentOpen;
        const rows = [
            ['Previous Outstanding (+)', displayMoney(previousAmount)],
            ['Payments (-)', displayMoney(payments)],
            ['Adjustments (-)', displayMoney(adjustments)],
            ['Current Charges (+)', displayMoney(isCredit ? -amount(total) : total)]
        ];
        rows.push(['Total Outstanding', displayMoney(previousAmount + signedCurrentOpen)]);
        return `<section class="doc-account-summary"><div class="doc-section-bar">Account Summary:</div><div class="doc-summary-rows">${rows.map(([label, value], index) => `<div class="${index === rows.length - 1 ? 'is-total' : ''}"><span>${escapeHtml(label)}</span><strong>${escapeHtml(value)}</strong></div>`).join('')}</div></section>`;
    }

    function buildDocument({ kind, record = {}, company = {}, party = {} }) {
        const presentation = getPresentation(kind, record);
        const currencyCode = presentation.currency || record.currency_code || 'BDT';
        const isCustomerInvoice = kind === 'invoice' || kind === 'invoice-sales';
        const currencySymbol = isCustomerInvoice ? text(record.currency_symbol) : '';
        const displayMoney = (value) => currencySymbol ? `${currencySymbol} ${money(value)}` : money(value);
        const lines = Array.isArray(record.lines) ? record.lines : [];
        const total = presentation.total !== undefined ? amount(presentation.total) : lines.reduce((sum, line) => sum + amount(line.total), 0);
        const currencyLabel = currencySymbol || (String(currencyCode).toUpperCase() === 'BDT' ? 'Tk' : String(currencyCode).toUpperCase());
        const companyContact = company.contact || {};
        const companyName = text(record.print_company_legal_name || company.legal_name || record.print_company_name || company.name || 'Company');
        const companyAddress = addressLines(companyContact);
        if (!companyAddress.length) companyAddress.push(...[
            record.print_company_street, record.print_company_street2,
            [record.print_company_postal_code, record.print_company_city].filter(Boolean).join(' '),
            record.print_company_state, record.print_company_country_code
        ].map(text).filter(Boolean));
        const companyPhone = text(companyContact.phone || company.phone || record.print_company_phone);
        const companyMobile = text(companyContact.mobile || company.mobile || record.print_company_mobile);
        const companyEmail = text(companyContact.email || company.email || record.print_company_email);
        const companyTax = text(companyContact.tax_id || company.tax_id || record.print_company_tax_id);
        const companyLogoMarkup = isCustomerInvoice && company.logo_url ? `<img class="doc-company-logo" src="${escapeHtml(company.logo_url)}" alt="${escapeHtml(companyName)} logo">` : '';
        const partyAddress = record.print_invoice_address || party || {};
        const partyAddressMarkup = formattedAddress(addressLines(partyAddress));
        const partyPhone = text(partyAddress.phone || partyAddress.mobile || record.supplier_phone || record.invoice_contact_phone || record.customer_phone);
        const partyEmail = text(partyAddress.email || record.supplier_email || record.invoice_contact_email || record.customer_email);
        const partyTax = text(record.partner_tax_id || record.supplier_tax_id || record.customer_tax_id);
        const documentDate = dateText(presentation.documentDate);
        const issueTime = timeText(record.created_at || record.issued_at);
        const dueDate = dateText(presentation.dueDate);
        const destination = text(presentation.destination || partyAddress.destination);
        const note = text(record.note || record.terms || record.terms_and_conditions);
        const status = text(record.payment_state || (amount(record.amount_paid) >= total && total > 0 ? 'paid' : total > 0 ? 'unpaid' : presentation.state || 'draft')).replaceAll('_', ' ').toUpperCase();
        const words = amountInWords(total, currencyCode);
        const lineRows = lines.map((line, index) => lineMarkup(line, index, currencyCode, displayMoney)).join('') || '<tr><td class="doc-empty" colspan="7">No line items.</td></tr>';
        const meta = [
            [presentation.referenceLabel, presentation.reference],
            [presentation.partnerReferenceLabel, presentation.partnerReference],
            ['Date of Issue', documentDate],
            ['Issue Time', issueTime],
            ['Issued By', presentation.issuedBy || record.created_by_name],
            ['Due Date', dueDate]
        ];
        const terms = presentation.terms ? `<p><strong>Payment Terms:</strong> ${escapeHtml(presentation.terms)}</p>` : '';
        const destinationLine = destination ? `<p><strong>${kind === 'purchase' || kind === 'vendor-bill' ? 'Destination of Supply' : 'Delivery To'}:</strong> ${escapeHtml(destination)}</p>` : '';
        const receiverName = text(presentation.receiverName || record.receiver_name || record.received_by_name || record.received_by || '');
        const contactLines = [partyTax ? `<p><strong>TIN:</strong> ${escapeHtml(partyTax)}</p>` : '', `<p><strong>Mobile Number:</strong> ${escapeHtml(partyPhone || '—')}</p>`, `<p><strong>Receiver Name:</strong> ${escapeHtml(receiverName || '—')}</p>`, partyEmail ? `<p>${escapeHtml(partyEmail)}</p>` : ''].join('');
        const noteMarkup = note ? `<section class="doc-notes"><h2>Notes / Terms &amp; Conditions</h2><p>${escapeHtml(note).replaceAll('\n', '<br>')}</p></section>` : '';
        const previousOutstanding = amount(record.previous_outstanding);
        const isCredit = record.document_type === 'credit_note' || record.document_type === 'vendor_credit_note';
        const currentOpen = record.amount_residual !== undefined && record.state === 'posted'
            ? amount(record.amount_residual)
            : Math.max(0, total - amount(record.amount_paid) - amount(record.amount_credited));
        const outstanding = previousOutstanding + (isCredit ? -currentOpen : currentOpen);
        const receivedLabel = kind === 'purchase' || kind === 'vendor-bill' ? 'Supplier Received' : 'Customer Received';
        const outstandingText = currencySymbol ? `${currencySymbol} ${money(outstanding)}` : `${currencyLabel} ${money(outstanding)}`;
        const formattedOutstandingBlock = `<section class="doc-outstanding"><strong>Current outstanding: ${escapeHtml(outstandingText)}</strong><span>Payment status: ${escapeHtml(status)}</span></section>`;
        const companyLogoClass = companyLogoMarkup ? ' has-logo' : '';
        return `<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>${escapeHtml(presentation.title)} · ${escapeHtml(presentation.reference || '')}</title><link rel="stylesheet" href="${escapeHtml(stylesheetUrl)}"></head>
<body class="erp-document-print"><main class="erp-print-sheet">
<header class="doc-header"><section class="doc-company${companyLogoClass}">${companyLogoMarkup}<div class="doc-company-details"><h1>${escapeHtml(companyName)}</h1>${companyAddress.map((line) => `<p>${escapeHtml(line)}</p>`).join('')}${companyTax ? `<p>TIN: ${escapeHtml(companyTax)}</p>` : ''}${companyPhone ? `<p>${escapeHtml(companyPhone)}</p>` : ''}${companyMobile ? `<p>Mobile: ${escapeHtml(companyMobile)}</p>` : ''}${companyEmail ? `<p>${escapeHtml(companyEmail)}</p>` : ''}</div></section><section class="doc-meta">${meta.map(([label, value]) => `<div><strong>${escapeHtml(label)}</strong><span>:</span><span>${escapeHtml(value || '—')}</span></div>`).join('')}</section></header>
<section class="doc-parties"><section class="doc-party"><div class="doc-section-bar">${escapeHtml(presentation.partyLabel)}:</div><div class="doc-party-body"><strong>${escapeHtml(presentation.partyLabel.replace(':', ''))}: ${escapeHtml(presentation.partyName || '—')}</strong>${partyAddressMarkup || '<p>Address not provided</p>'}${destinationLine}${terms}${contactLines}</div></section>${summaryMarkup(record, lines, total, currencyCode, displayMoney)}</section>
<table class="doc-lines"><colgroup><col class="col-sl"><col class="col-description"><col class="col-cp"><col class="col-price"><col class="col-supply"><col class="col-qty"><col class="col-amount"></colgroup><thead><tr><th>SL</th><th>Product Description</th><th>CP</th><th>Unit Price (${escapeHtml(currencyLabel)})</th><th>Supply</th><th>Qty</th><th>Amount (${escapeHtml(currencyLabel)})</th></tr></thead><tbody>${lineRows}</tbody><tfoot><tr><td colspan="7"><strong>Amount in words:</strong> ${escapeHtml(words)}</td></tr></tfoot></table>${noteMarkup}${formattedOutstandingBlock}
<footer class="doc-signatures"><div><span></span><strong>Issued By</strong><small>${escapeHtml(presentation.issuedBy || '')}</small></div><div><span></span><strong>${receivedLabel}</strong><small>${escapeHtml(receiverName)}</small></div></footer>
</main><script>window.addEventListener('load',function(){window.setTimeout(function(){window.print();},250);},{once:true});<\/script></body></html>`;
    }

    function printInto(popup, payload) {
        if (!popup || popup.closed) return false;
        popup.document.open();
        popup.document.write(buildDocument(payload));
        popup.document.close();
        return true;
    }

    window.DEPOSharedDocumentPrint = { buildDocument, printInto };
})();
