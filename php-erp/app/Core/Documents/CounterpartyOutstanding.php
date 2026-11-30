<?php
declare(strict_types=1);

namespace Erp\Core\Documents;

use PDO;

/**
 * Reads the current open balance for a customer or supplier, with the
 * document being previewed excluded from the previous-balance figure.
 */
final class CounterpartyOutstanding
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function customer(int $companyId, int $contactId, int $excludeInvoiceId = 0, int $excludeSalesOrderId = 0): string
    {
        $sql = "SELECT COALESCE(SUM(CASE WHEN document_type='credit_note' THEN -amount_residual ELSE amount_residual END),0) " .
            "FROM customer_invoices WHERE company_id=:company AND partner_contact_id=:contact AND state='posted' AND id<>:exclude_invoice";
        $params = ['company' => $companyId, 'contact' => $contactId, 'exclude_invoice' => $excludeInvoiceId];
        if ($excludeSalesOrderId > 0) {
            $sql .= ' AND sales_order_id<>:exclude_order';
            $params['exclude_order'] = $excludeSalesOrderId;
        }
        $query = $this->pdo->prepare($sql);
        $query->execute($params);
        return (string)($query->fetchColumn() ?: '0.000000');
    }

    public function supplier(int $companyId, int $contactId, int $excludeBillId = 0, int $excludePurchaseOrderId = 0): string
    {
        $billWhere = "vb.company_id=:bill_company AND vb.partner_contact_id=:bill_contact AND vb.state='posted' AND vb.id<>:exclude_bill";
        $params = ['bill_company' => $companyId, 'bill_contact' => $contactId, 'exclude_bill' => $excludeBillId];
        if ($excludePurchaseOrderId > 0) {
            $billWhere .= ' AND vb.purchase_order_id<>:exclude_order';
            $params['exclude_order'] = $excludePurchaseOrderId;
        }

        $creditWhere = "vc.company_id=:credit_company AND vc.partner_contact_id=:credit_contact AND vc.state='posted' " .
            'AND vc.vendor_bill_id<>:credit_exclude_bill';
        $params += ['credit_company' => $companyId, 'credit_contact' => $contactId, 'credit_exclude_bill' => $excludeBillId];
        if ($excludePurchaseOrderId > 0) {
            $creditWhere .= ' AND NOT EXISTS (SELECT 1 FROM vendor_bills excluded_bill WHERE excluded_bill.id=vc.vendor_bill_id AND excluded_bill.purchase_order_id=:credit_exclude_order)';
            $params['credit_exclude_order'] = $excludePurchaseOrderId;
        }

        $sql = 'SELECT CAST((SELECT COALESCE(SUM(vb.amount_residual),0) FROM vendor_bills vb WHERE ' . $billWhere . ') ' .
            '- (SELECT COALESCE(SUM(vc.amount_residual),0) FROM vendor_credit_notes vc WHERE ' . $creditWhere . ') AS DECIMAL(20,6))';
        $query = $this->pdo->prepare($sql);
        $query->execute($params);
        return (string)($query->fetchColumn() ?: '0.000000');
    }
}
