<?php
declare(strict_types=1);

namespace Erp\Modules\Accounting;

use Erp\Core\Security\AccessDeniedException;
use Erp\Core\Security\Authorization;
use Erp\Core\Security\UserContext;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use PDOException;

final class AccountingReportsRepository
{
    public function __construct(private readonly PDO $pdo) {}

    public function options(mixed $rawCompanyId, UserContext $user, Authorization $auth): array
    {
        if (!$auth->allows('accounting.read')) throw new AccessDeniedException('You do not have permission to read Accounting reports.');
        $companyId = $this->companyId($rawCompanyId ?? $user->defaultCompanyId, $auth);
        if (!$auth->allowsForCompany('accounting.read', $companyId)) throw new AccessDeniedException('You do not have permission to read Accounting reports for this company.');
        $company = $this->pdo->prepare('SELECT c.id,c.name,c.currency_code,cur.decimal_places FROM companies c JOIN currencies cur ON cur.currency_code=c.currency_code WHERE c.id=:id AND c.active=1');
        $company->execute(['id'=>$companyId]);
        $companyRow = $company->fetch();
        if (!$companyRow) throw new InvalidArgumentException('Company was not found or is archived.');
        $accounts = $this->pdo->prepare('SELECT id,code,name,account_type,active FROM accounting_accounts WHERE company_id=:company ORDER BY code,id');
        $accounts->execute(['company'=>$companyId]);
        return ['company'=>['id'=>(int)$companyRow['id'],'name'=>$companyRow['name'],'currency_code'=>$companyRow['currency_code'],'decimal_places'=>(int)$companyRow['decimal_places']],'accounts'=>$accounts->fetchAll()];
    }

    public function dashboard(mixed $rawCompanyId, UserContext $user, Authorization $auth): array
    {
        if (!$auth->allows('accounting.read')) throw new AccessDeniedException('You do not have permission to read the Accounting dashboard.');
        $companyId = $this->companyId($rawCompanyId ?? $user->defaultCompanyId, $auth);
        if (!$auth->allowsForCompany('accounting.read', $companyId)) throw new AccessDeniedException('You do not have permission to read the Accounting dashboard for this company.');

        $company = $this->companyDetails($companyId);
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $monthStart = (new DateTimeImmutable('first day of this month'))->modify('-12 months')->format('Y-m-01');

        $balances = $this->pdo->prepare(
            "SELECT a.account_type,COALESCE(SUM(CASE WHEN a.account_type='liability_payable' THEN ml.credit-ml.debit ELSE ml.debit-ml.credit END),0) AS balance " .
            "FROM accounting_accounts a JOIN accounting_move_lines ml ON ml.account_id=a.id " .
            "JOIN accounting_moves m ON m.id=ml.move_id AND m.company_id=a.company_id AND m.state='posted' AND m.accounting_date<=:today " .
            "WHERE a.company_id=:company AND a.active=1 AND a.account_type IN ('asset_cash','asset_receivable','liability_payable') " .
            'GROUP BY a.account_type'
        );
        $balances->execute(['today'=>$today,'company'=>$companyId]);
        $accountBalances = ['asset_cash'=>'0','asset_receivable'=>'0','liability_payable'=>'0'];
        foreach ($balances->fetchAll() as $row) {
            $accountBalances[$row['account_type']] = (string)$row['balance'];
        }

        $expenseQuery = $this->pdo->prepare(
            "SELECT COALESCE(SUM(ml.debit-ml.credit),0) FROM accounting_move_lines ml " .
            "JOIN accounting_moves m ON m.id=ml.move_id AND m.company_id=:company AND m.state='posted' AND m.accounting_date BETWEEN :from_date AND :today " .
            "JOIN accounting_accounts a ON a.id=ml.account_id AND a.company_id=m.company_id " .
            "WHERE a.active=1 AND a.account_type IN ('expense','expense_other','expense_depreciation','expense_direct_cost')"
        );
        $expenseQuery->execute(['company'=>$companyId,'from_date'=>$monthStart,'today'=>$today]);
        $expenseMonths = $this->emptyMonthBuckets($monthStart);
        $expenseSeries = $this->pdo->prepare(
            "SELECT DATE_FORMAT(m.accounting_date,'%Y-%m') AS month_key,COALESCE(SUM(ml.debit-ml.credit),0) AS amount " .
            "FROM accounting_move_lines ml JOIN accounting_moves m ON m.id=ml.move_id AND m.company_id=:company AND m.state='posted' AND m.accounting_date BETWEEN :from_date AND :today " .
            "JOIN accounting_accounts a ON a.id=ml.account_id AND a.company_id=m.company_id " .
            "WHERE a.active=1 AND a.account_type IN ('expense','expense_other','expense_depreciation','expense_direct_cost') " .
            'GROUP BY DATE_FORMAT(m.accounting_date,\'%Y-%m\')'
        );
        $expenseSeries->execute(['company'=>$companyId,'from_date'=>$monthStart,'today'=>$today]);
        foreach ($expenseSeries->fetchAll() as $row) if (isset($expenseMonths[$row['month_key']])) $expenseMonths[$row['month_key']]['value'] = (float)$row['amount'];

        $invoiceStats = $this->pdo->prepare(
            "SELECT SUM(state='draft') AS draft_count, SUM(state='posted' AND amount_residual>0) AS unpaid_count, " .
            "SUM(state='posted' AND amount_residual>0 AND due_date<:today) AS late_count, " .
            "COALESCE(SUM(CASE WHEN state='posted' AND amount_residual>0 THEN amount_residual ELSE 0 END),0) AS unpaid_amount, " .
            "COALESCE(SUM(CASE WHEN state='posted' AND amount_residual>0 AND due_date<:late_today THEN amount_residual ELSE 0 END),0) AS late_amount, " .
            "COALESCE(SUM(CASE WHEN state='posted' THEN total_amount ELSE 0 END),0) AS invoiced_amount " .
            "FROM customer_invoices WHERE company_id=:company AND document_type='invoice'"
        );
        $invoiceStats->execute(['today'=>$today,'late_today'=>$today,'company'=>$companyId]);
        $invoice = $invoiceStats->fetch() ?: [];

        $billStats = $this->pdo->prepare(
            "SELECT SUM(state='draft') AS draft_count, SUM(state='posted' AND amount_residual>0) AS unpaid_count, " .
            "SUM(state='posted' AND amount_residual>0 AND due_date<:today) AS late_count, " .
            "COALESCE(SUM(CASE WHEN state='posted' AND amount_residual>0 THEN amount_residual ELSE 0 END),0) AS unpaid_amount, " .
            "COALESCE(SUM(CASE WHEN state='posted' AND amount_residual>0 AND due_date<:late_today THEN amount_residual ELSE 0 END),0) AS late_amount, " .
            "COALESCE(SUM(CASE WHEN state='posted' THEN total_amount ELSE 0 END),0) AS billed_amount " .
            "FROM vendor_bills WHERE company_id=:company"
        );
        $billStats->execute(['today'=>$today,'late_today'=>$today,'company'=>$companyId]);
        $bill = $billStats->fetch() ?: [];

        $invoiceMonths = $this->emptyMonthBuckets($monthStart);
        $invoiceSeries = $this->pdo->prepare(
            "SELECT DATE_FORMAT(invoice_date,'%Y-%m') AS month_key,COALESCE(SUM(total_amount),0) AS amount " .
            "FROM customer_invoices WHERE company_id=:company AND document_type='invoice' AND state='posted' AND invoice_date BETWEEN :from_date AND :today " .
            'GROUP BY DATE_FORMAT(invoice_date,\'%Y-%m\')'
        );
        $invoiceSeries->execute(['company'=>$companyId,'from_date'=>$monthStart,'today'=>$today]);
        foreach ($invoiceSeries->fetchAll() as $row) if (isset($invoiceMonths[$row['month_key']])) $invoiceMonths[$row['month_key']]['value'] = (float)$row['amount'];

        $billMonths = $this->emptyMonthBuckets($monthStart);
        $billSeries = $this->pdo->prepare(
            "SELECT DATE_FORMAT(bill_date,'%Y-%m') AS month_key,COALESCE(SUM(total_amount),0) AS amount " .
            "FROM vendor_bills WHERE company_id=:company AND state='posted' AND bill_date BETWEEN :from_date AND :today " .
            'GROUP BY DATE_FORMAT(bill_date,\'%Y-%m\')'
        );
        $billSeries->execute(['company'=>$companyId,'from_date'=>$monthStart,'today'=>$today]);
        foreach ($billSeries->fetchAll() as $row) if (isset($billMonths[$row['month_key']])) $billMonths[$row['month_key']]['value'] = (float)$row['amount'];

        $cashOpening = $this->pdo->prepare(
            "SELECT COALESCE(SUM(ml.debit-ml.credit),0) FROM accounting_move_lines ml " .
            "JOIN accounting_moves m ON m.id=ml.move_id AND m.company_id=:company AND m.state='posted' AND m.accounting_date<:from_date " .
            "JOIN accounting_accounts a ON a.id=ml.account_id AND a.company_id=m.company_id AND a.account_type='asset_cash' AND a.active=1"
        );
        $cashOpening->execute(['company'=>$companyId,'from_date'=>$monthStart]);
        $cashDelta = $this->pdo->prepare(
            "SELECT DATE_FORMAT(m.accounting_date,'%Y-%m') AS month_key,COALESCE(SUM(ml.debit-ml.credit),0) AS amount " .
            "FROM accounting_move_lines ml JOIN accounting_moves m ON m.id=ml.move_id AND m.company_id=:company AND m.state='posted' AND m.accounting_date BETWEEN :from_date AND :today " .
            "JOIN accounting_accounts a ON a.id=ml.account_id AND a.company_id=m.company_id AND a.account_type='asset_cash' AND a.active=1 " .
            'GROUP BY DATE_FORMAT(m.accounting_date,\'%Y-%m\')'
        );
        $cashDelta->execute(['company'=>$companyId,'from_date'=>$monthStart,'today'=>$today]);
        $cashChanges=[];
        foreach ($cashDelta->fetchAll() as $row) $cashChanges[$row['month_key']] = (float)$row['amount'];
        $cashMonths = $this->emptyMonthBuckets($monthStart);
        $runningCash = (float)$cashOpening->fetchColumn();
        foreach ($cashMonths as $key => &$month) {
            $runningCash += $cashChanges[$key] ?? 0;
            $month['value'] = $runningCash;
        }
        unset($month);

        $outstanding = $this->pdo->prepare(
            "SELECT COALESCE(SUM(ml.credit-ml.debit),0) FROM accounting_move_lines ml " .
            "JOIN accounting_moves m ON m.id=ml.move_id AND m.company_id=:company AND m.state='posted' AND m.accounting_date<=:today " .
            "JOIN (SELECT DISTINCT outstanding_payments_account_id AS account_id FROM accounting_journals WHERE company_id=:journal_company AND active=1 AND outstanding_payments_account_id IS NOT NULL) oa ON oa.account_id=ml.account_id " .
            'WHERE m.company_id=:line_company'
        );
        $outstanding->execute(['company'=>$companyId,'today'=>$today,'journal_company'=>$companyId,'line_company'=>$companyId]);

        $bankActivity = $this->pdo->prepare(
            "SELECT COUNT(*) AS transaction_count, " .
            "SUM(CASE WHEN cm.id IS NULL AND crm.id IS NULL AND vm.id IS NULL AND vcrm.id IS NULL AND am.id IS NULL THEN 1 ELSE 0 END) AS unmatched_count, " .
            "SUM(CASE WHEN am.id IS NOT NULL THEN am.amount ELSE 0 END) AS categorized_amount " .
            'FROM bank_statement_lines l JOIN bank_statements s ON s.id=l.statement_id AND s.company_id=:company ' .
            'LEFT JOIN bank_statement_matches cm ON cm.statement_line_id=l.id ' .
            'LEFT JOIN customer_credit_note_refund_matches crm ON crm.statement_line_id=l.id ' .
            'LEFT JOIN vendor_bank_statement_matches vm ON vm.statement_line_id=l.id ' .
            'LEFT JOIN vendor_credit_note_refund_matches vcrm ON vcrm.statement_line_id=l.id ' .
            'LEFT JOIN bank_statement_account_matches am ON am.statement_line_id=l.id'
        );
        $bankActivity->execute(['company'=>$companyId]);
        $bank = $bankActivity->fetch() ?: [];

        return [
            'company'=>$company,
            'as_of'=>$today,
            'range_start'=>$monthStart,
            'expense_months'=>array_values($expenseMonths),
            'totals'=>[
                'invoices'=>(string)($invoice['invoiced_amount'] ?? '0'),
                'expenses'=>(string)$expenseQuery->fetchColumn(),
                'cash'=>$accountBalances['asset_cash'],
                'receivable'=>$accountBalances['asset_receivable'],
                'payable'=>$accountBalances['liability_payable'],
            ],
            'sales'=>[
                'draft_count'=>(int)($invoice['draft_count'] ?? 0),
                'unpaid_count'=>(int)($invoice['unpaid_count'] ?? 0),
                'unpaid_amount'=>(string)($invoice['unpaid_amount'] ?? '0'),
                'late_count'=>(int)($invoice['late_count'] ?? 0),
                'late_amount'=>(string)($invoice['late_amount'] ?? '0'),
                'months'=>array_values($invoiceMonths),
            ],
            'purchases'=>[
                'draft_count'=>(int)($bill['draft_count'] ?? 0),
                'unpaid_count'=>(int)($bill['unpaid_count'] ?? 0),
                'unpaid_amount'=>(string)($bill['unpaid_amount'] ?? '0'),
                'late_count'=>(int)($bill['late_count'] ?? 0),
                'late_amount'=>(string)($bill['late_amount'] ?? '0'),
                'billed_amount'=>(string)($bill['billed_amount'] ?? '0'),
                'months'=>array_values($billMonths),
            ],
            'bank'=>[
                'transactions'=>(int)($bank['transaction_count'] ?? 0),
                'to_reconcile'=>(int)($bank['unmatched_count'] ?? 0),
                'categorized_amount'=>(string)($bank['categorized_amount'] ?? '0'),
                'outstanding_payments'=>(string)$outstanding->fetchColumn(),
                'months'=>array_values($cashMonths),
            ],
        ];
    }

    private function emptyMonthBuckets(string $from): array
    {
        $buckets=[];
        $month=new DateTimeImmutable($from);
        for($index=0;$index<13;$index++){
            $key=$month->format('Y-m');
            $buckets[$key]=['key'=>$key,'label'=>$month->format('M'),'value'=>0.0];
            $month=$month->modify('+1 month');
        }
        return $buckets;
    }

    public function report(array $filters, UserContext $user, Authorization $auth): array
    {
        if (!$auth->allows('accounting.read')) throw new AccessDeniedException('You do not have permission to read Accounting reports.');
        $unknown=array_diff(array_keys($filters),['company_id','report','date_from','date_to','account_id','comparison_date','limit','offset']);
        if ($unknown) throw new InvalidArgumentException('Unsupported Accounting report filters: '.implode(', ',$unknown));
        $companyId=$this->companyId($filters['company_id']??$user->defaultCompanyId,$auth);
        if (!$auth->allowsForCompany('accounting.read', $companyId)) throw new AccessDeniedException('You do not have permission to read Accounting reports for this company.');
        $report=(string)($filters['report']??'');
        if(!in_array($report,['trial_balance','general_ledger','profit_loss','balance_sheet'],true))throw new InvalidArgumentException('Select a valid Accounting report.');
        $to=$this->date($filters['date_to']??null,'As-of date');
        $from=$filters['date_from']??null;
        $comparisonDate=$filters['comparison_date']??null;
        if($report==='balance_sheet'&&$comparisonDate!==null&&$comparisonDate!=='')$comparisonDate=$this->date($comparisonDate,'Comparison date');
        else $comparisonDate=null;
        if(in_array($report,['general_ledger','profit_loss'],true)){
            $from=$this->date($from,'Start date');
            if($from>$to)throw new InvalidArgumentException('Start date must be on or before the end date.');
        }elseif($from!==null&&$from!=='')$from=$this->date($from,'Start date');
        $limit=max(1,min(100,(int)($filters['limit']??100)));
        $offset=max(0,min(1000000,(int)($filters['offset']??0)));
        $company=$this->companyDetails($companyId);
        $result=match($report){
            'trial_balance'=>$this->trialBalance($companyId,$to,$limit,$offset,(int)$company['decimal_places']),
            'general_ledger'=>$this->generalLedger($companyId,$from,$to,$filters['account_id']??null,$limit,$offset,(int)$company['decimal_places']),
            'profit_loss'=>$this->profitLoss($companyId,$from,$to,$limit,$offset,(int)$company['decimal_places']),
            'balance_sheet'=>$this->balanceSheet($companyId,$to,$limit,$offset,(int)$company['decimal_places']),
        };
        if($report==='balance_sheet'&&$comparisonDate!==null){
            $comparison=$this->balanceSheet($companyId,$comparisonDate,$limit,$offset,(int)$company['decimal_places']);
            $result['comparison']=['date_to'=>$comparisonDate,'fiscal_year'=>$comparison['fiscal_year'],'hierarchy'=>$comparison['hierarchy'],'totals'=>$comparison['totals']];
        }
        return ['report'=>$report,'company'=>$company,'date_from'=>$from,'date_to'=>$to,'comparison_date'=>$comparisonDate]+$result;
    }

    public function move(int $id, Authorization $auth): ?array
    {
        if (!$auth->allows('accounting.read')) throw new AccessDeniedException('You do not have permission to read Accounting entries.');
        $query = $this->pdo->prepare(
            'SELECT m.id,m.company_id,co.name AS company_name,m.name,m.journal_id,j.code AS journal_code,j.name AS journal_name,' .
            'm.move_type,m.reference_model,m.reference_id,m.reference,m.accounting_date,m.currency_code,m.state,m.total_debit,m.total_credit,' .
            'm.created_by,creator.name AS created_by_name,m.posted_by,poster.name AS posted_by_name,m.posted_at,m.created_at ' .
            'FROM accounting_moves m JOIN companies co ON co.id=m.company_id JOIN accounting_journals j ON j.id=m.journal_id ' .
            'JOIN users cu ON cu.id=m.created_by JOIN contacts creator ON creator.id=cu.contact_id ' .
            'LEFT JOIN users pu ON pu.id=m.posted_by LEFT JOIN contacts poster ON poster.id=pu.contact_id WHERE m.id=:id LIMIT 1'
        );
        $query->execute(['id' => $id]);
        $move = $query->fetch();
        if (!$move || !$auth->canAccessCompany((int)$move['company_id'])) return null;
        if (!$auth->allowsForCompany('accounting.read', (int)$move['company_id'])) throw new AccessDeniedException('You do not have permission to read Accounting entries for this company.');
        $lines = $this->pdo->prepare(
            'SELECT ml.id,ml.sequence,ml.account_id,a.code AS account_code,a.name AS account_name,ml.contact_id,c.name AS contact_name,' .
            'ml.label,ml.debit,ml.credit,ml.currency_code,ml.amount_currency ' .
            'FROM accounting_move_lines ml JOIN accounting_accounts a ON a.id=ml.account_id ' .
            'LEFT JOIN contacts c ON c.id=ml.contact_id WHERE ml.move_id=:move AND a.company_id=:company ORDER BY ml.sequence,ml.id'
        );
        $lines->execute(['move' => $id, 'company' => $move['company_id']]);
        $move['lines'] = $lines->fetchAll();
        [$move['source_record_model'], $move['source_record_id'], $move['source_record_line_id']] = $this->sourceRecord((string)$move['reference_model'], (int)$move['reference_id'], (int)$move['company_id']);
        foreach (['id','company_id','journal_id','reference_id','created_by'] as $field) $move[$field] = (int)$move[$field];
        if ($move['source_record_id'] !== null) $move['source_record_id'] = (int)$move['source_record_id'];
        if ($move['source_record_line_id'] !== null) $move['source_record_line_id'] = (int)$move['source_record_line_id'];
        if ($move['posted_by'] !== null) $move['posted_by'] = (int)$move['posted_by'];
        foreach ($move['lines'] as &$line) {
            foreach (['id','sequence','account_id'] as $field) $line[$field] = (int)$line[$field];
            if ($line['contact_id'] !== null) $line['contact_id'] = (int)$line['contact_id'];
        }
        unset($line);
        return $move;
    }

    /** @return array{0:?string,1:?int,2:?int} */
    private function sourceRecord(string $referenceModel, int $referenceId, int $companyId): array
    {
        if ($referenceModel === 'bank_statement_account_match') {
            $query = $this->pdo->prepare(
                'SELECT s.id AS statement_id,l.id AS statement_line_id FROM bank_statement_account_matches a ' .
                'JOIN bank_statement_lines l ON l.id=a.statement_line_id ' .
                'JOIN bank_statements s ON s.id=l.statement_id AND s.company_id=a.company_id ' .
                'WHERE a.id=:id AND a.company_id=:company'
            );
            $query->execute(['id' => $referenceId, 'company' => $companyId]);
            $source = $query->fetch(PDO::FETCH_ASSOC);
            return $source
                ? ['bank_statement', (int)$source['statement_id'], (int)$source['statement_line_id']]
                : [null, null, null];
        }
        if ($referenceModel === 'customer_credit_note_refund_match') {
            $query=$this->pdo->prepare('SELECT s.id AS statement_id,l.id AS statement_line_id FROM customer_credit_note_refund_matches m JOIN bank_statement_lines l ON l.id=m.statement_line_id JOIN bank_statements s ON s.id=l.statement_id AND s.company_id=m.company_id WHERE m.id=:id AND m.company_id=:company');
            $query->execute(['id'=>$referenceId,'company'=>$companyId]);$source=$query->fetch(PDO::FETCH_ASSOC);
            if($source)return ['bank_statement',(int)$source['statement_id'],(int)$source['statement_line_id']];
        }
        if ($referenceModel === 'vendor_credit_note_refund_match') {
            $query=$this->pdo->prepare('SELECT s.id AS statement_id,l.id AS statement_line_id FROM vendor_credit_note_refund_matches m JOIN bank_statement_lines l ON l.id=m.statement_line_id JOIN bank_statements s ON s.id=l.statement_id AND s.company_id=m.company_id WHERE m.id=:id AND m.company_id=:company');
            $query->execute(['id'=>$referenceId,'company'=>$companyId]);$source=$query->fetch(PDO::FETCH_ASSOC);
            if($source)return ['bank_statement',(int)$source['statement_id'],(int)$source['statement_line_id']];
        }
        $targetModel = $referenceModel;
        $sql = match ($referenceModel) {
            'customer_invoice' => 'SELECT id FROM customer_invoices WHERE id=:id AND company_id=:company',
            'vendor_bill' => 'SELECT id FROM vendor_bills WHERE id=:id AND company_id=:company',
            'vendor_credit_note' => 'SELECT b.id FROM vendor_credit_notes cn JOIN vendor_bills b ON b.id=cn.vendor_bill_id AND b.company_id=cn.company_id WHERE cn.id=:id AND cn.company_id=:company',
            'vendor_credit_note_refund' => 'SELECT b.id FROM vendor_credit_note_refunds r JOIN vendor_credit_notes cn ON cn.id=r.credit_note_id AND cn.company_id=r.company_id JOIN vendor_bills b ON b.id=cn.vendor_bill_id AND b.company_id=cn.company_id WHERE r.id=:id AND r.company_id=:company',
            'inventory_cycle_count' => 'SELECT id FROM inventory_cycle_counts WHERE id=:id AND company_id=:company',
            'inventory_valuation_closing' => 'SELECT id FROM inventory_valuation_closings WHERE id=:id AND company_id=:company',
            'manufacturing_order' => 'SELECT id FROM manufacturing_orders WHERE id=:id AND company_id=:company',
            'customer_payment' => 'SELECT i.id FROM customer_payments p JOIN customer_invoices i ON i.id=p.invoice_id AND i.company_id=p.company_id WHERE p.id=:id AND p.company_id=:company',
            'customer_credit_note_refund' => 'SELECT cn.id FROM customer_credit_note_refunds r JOIN customer_invoices cn ON cn.id=r.credit_note_id AND cn.company_id=r.company_id WHERE r.id=:id AND r.company_id=:company',
            'vendor_payment' => 'SELECT b.id FROM vendor_payments p JOIN vendor_bills b ON b.id=p.vendor_bill_id AND b.company_id=p.company_id WHERE p.id=:id AND p.company_id=:company',
            'bank_statement_match' => 'SELECT i.id FROM bank_statement_matches s JOIN customer_payments p ON p.id=s.payment_id AND p.company_id=s.company_id JOIN customer_invoices i ON i.id=p.invoice_id AND i.company_id=p.company_id WHERE s.id=:id AND s.company_id=:company',
            'customer_credit_note_refund_match' => 'SELECT cn.id FROM customer_credit_note_refund_matches m JOIN customer_credit_note_refunds r ON r.id=m.refund_id AND r.company_id=m.company_id JOIN customer_invoices cn ON cn.id=r.credit_note_id AND cn.company_id=r.company_id WHERE m.id=:id AND m.company_id=:company',
            'vendor_credit_note_refund_match' => 'SELECT b.id FROM vendor_credit_note_refund_matches m JOIN vendor_credit_note_refunds r ON r.id=m.refund_id AND r.company_id=m.company_id JOIN vendor_credit_notes cn ON cn.id=r.credit_note_id AND cn.company_id=r.company_id JOIN vendor_bills b ON b.id=cn.vendor_bill_id AND b.company_id=cn.company_id WHERE m.id=:id AND m.company_id=:company',
            'vendor_bank_statement_match' => 'SELECT b.id FROM vendor_bank_statement_matches s JOIN vendor_payments p ON p.id=s.payment_id AND p.company_id=s.company_id JOIN vendor_bills b ON b.id=p.vendor_bill_id AND b.company_id=p.company_id WHERE s.id=:id AND s.company_id=:company',
            default => null,
        };
        if ($sql === null || $referenceId < 1) return [null, null, null];
        if (in_array($referenceModel, ['customer_payment','bank_statement_match','customer_credit_note_refund','customer_credit_note_refund_match'], true)) $targetModel = 'customer_invoice';
        if (in_array($referenceModel, ['vendor_payment','vendor_bank_statement_match','vendor_credit_note','vendor_credit_note_refund','vendor_credit_note_refund_match'], true)) $targetModel = 'vendor_bill';
        $query = $this->pdo->prepare($sql);
        $query->execute(['id' => $referenceId, 'company' => $companyId]);
        $targetId = $query->fetchColumn();
        return $targetId === false ? [null, null, null] : [$targetModel, (int)$targetId, null];
    }

    private function trialBalance(int $company,string $asOf,int $limit,int $offset,int $places):array
    {
        $query=$this->pdo->prepare("SELECT a.id,a.code,a.name,a.account_type,COALESCE(SUM(CASE WHEN am.id IS NULL THEN 0 ELSE ml.debit END),0) AS debit_total,COALESCE(SUM(CASE WHEN am.id IS NULL THEN 0 ELSE ml.credit END),0) AS credit_total,COALESCE(SUM(CASE WHEN am.id IS NULL THEN 0 ELSE ml.debit-ml.credit END),0) AS net_balance FROM accounting_accounts a LEFT JOIN accounting_move_lines ml ON ml.account_id=a.id LEFT JOIN accounting_moves am ON am.id=ml.move_id AND am.company_id=a.company_id AND am.state='posted' AND am.accounting_date<=:asof WHERE a.company_id=:company AND a.active=1 GROUP BY a.id,a.code,a.name,a.account_type ORDER BY a.code,a.id");
        $query->execute(['asof'=>$asOf,'company'=>$company]);$all=[];$debitTotal='0';$creditTotal='0';
        foreach($query->fetchAll() as $row){$debit=$this->toMinor((string)$row['debit_total'],$places);$credit=$this->toMinor((string)$row['credit_total'],$places);if($debit==='0'&&$credit==='0')continue;$net=$this->addMinor($debit,$this->negateMinor($credit));$row['debit_balance']=$net[0]==='-'?$this->fromMinor('0',$places):$this->fromMinor($net,$places);$row['credit_balance']=$net[0]==='-'?$this->fromMinor($this->negateMinor($net),$places):$this->fromMinor('0',$places);$row['debit_total']=(string)$row['debit_total'];$row['credit_total']=(string)$row['credit_total'];$row['id']=(int)$row['id'];$all[]=$row;$debitTotal=$this->addMinor($debitTotal,$net[0]==='-'?'0':$net);$creditTotal=$this->addMinor($creditTotal,$net[0]==='-'?$this->negateMinor($net):'0');}
        return ['records'=>array_slice($all,$offset,$limit),'total'=>count($all),'limit'=>$limit,'offset'=>$offset,'totals'=>['debit_balance'=>$this->fromMinor($debitTotal,$places),'credit_balance'=>$this->fromMinor($creditTotal,$places)]];
    }

    private function generalLedger(int $company,string $from,string $to,mixed $rawAccount,int $limit,int $offset,int $places):array
    {
        $accountId=$this->positiveId($rawAccount,'Account');
        $account=$this->pdo->prepare('SELECT id,code,name,account_type FROM accounting_accounts WHERE id=:id AND company_id=:company AND active=1');$account->execute(['id'=>$accountId,'company'=>$company]);$accountRow=$account->fetch();
        if(!$accountRow)throw new InvalidArgumentException('Select an active account in the selected company.');
        $opening=$this->pdo->prepare("SELECT COALESCE(SUM(ml.debit-ml.credit),0) FROM accounting_move_lines ml JOIN accounting_moves am ON am.id=ml.move_id AND am.company_id=:company AND am.state='posted' WHERE ml.account_id=:account AND am.accounting_date<:date_from");$opening->execute(['company'=>$company,'account'=>$accountId,'date_from'=>$from]);$openingMinor=$this->toMinor((string)$opening->fetchColumn(),$places);
        $where="am.company_id=:company AND am.state='posted' AND ml.account_id=:account AND am.accounting_date BETWEEN :date_from AND :date_to";
        $count=$this->pdo->prepare('SELECT COUNT(*) FROM accounting_move_lines ml JOIN accounting_moves am ON am.id=ml.move_id WHERE '.$where);$count->execute(['company'=>$company,'account'=>$accountId,'date_from'=>$from,'date_to'=>$to]);$total=(int)$count->fetchColumn();
        $priorMinor='0';
        if($offset>0){$prior=$this->pdo->prepare('SELECT COALESCE(SUM(page.debit-page.credit),0) FROM (SELECT ml.debit,ml.credit FROM accounting_move_lines ml JOIN accounting_moves am ON am.id=ml.move_id WHERE '.$where.' ORDER BY am.accounting_date,am.id,ml.sequence,ml.id LIMIT :offset) page');$prior->bindValue(':company',$company,PDO::PARAM_INT);$prior->bindValue(':account',$accountId,PDO::PARAM_INT);$prior->bindValue(':date_from',$from);$prior->bindValue(':date_to',$to);$prior->bindValue(':offset',$offset,PDO::PARAM_INT);$prior->execute();$priorMinor=$this->toMinor((string)$prior->fetchColumn(),$places);}
        $pageStart=$this->addMinor($openingMinor,$priorMinor);
        $lines=$this->pdo->prepare('SELECT ml.id,ml.sequence,ml.label,ml.debit,ml.credit,ml.contact_id,c.name AS contact_name,am.id AS move_id,am.name AS move_name,am.move_type,am.reference,am.accounting_date,j.code AS journal_code,j.name AS journal_name FROM accounting_move_lines ml JOIN accounting_moves am ON am.id=ml.move_id JOIN accounting_journals j ON j.id=am.journal_id LEFT JOIN contacts c ON c.id=ml.contact_id WHERE '.$where.' ORDER BY am.accounting_date,am.id,ml.sequence,ml.id LIMIT :limit OFFSET :offset');
        $lines->bindValue(':company',$company,PDO::PARAM_INT);$lines->bindValue(':account',$accountId,PDO::PARAM_INT);$lines->bindValue(':date_from',$from);$lines->bindValue(':date_to',$to);$lines->bindValue(':limit',$limit,PDO::PARAM_INT);$lines->bindValue(':offset',$offset,PDO::PARAM_INT);$lines->execute();$records=$lines->fetchAll();$balance=$pageStart;
        foreach($records as &$line){$line['debit']=(string)$line['debit'];$line['credit']=(string)$line['credit'];$balance=$this->addMinor($balance,$this->addMinor($this->toMinor($line['debit'],$places),$this->negateMinor($this->toMinor($line['credit'],$places))));$line['running_balance']=$this->fromMinor($balance,$places);$line['id']=(int)$line['id'];$line['move_id']=(int)$line['move_id'];if($line['contact_id']!==null)$line['contact_id']=(int)$line['contact_id'];}
        unset($line);
        $period=$this->pdo->prepare('SELECT COALESCE(SUM(ml.debit),0) AS debit_total,COALESCE(SUM(ml.credit),0) AS credit_total FROM accounting_move_lines ml JOIN accounting_moves am ON am.id=ml.move_id WHERE '.$where);$period->execute(['company'=>$company,'account'=>$accountId,'date_from'=>$from,'date_to'=>$to]);$periodTotals=$period->fetch();$periodNet=$this->addMinor($this->toMinor((string)$periodTotals['debit_total'],$places),$this->negateMinor($this->toMinor((string)$periodTotals['credit_total'],$places)));
        $closing=$this->addMinor($openingMinor,$periodNet);
        return ['account'=>$accountRow,'records'=>$records,'total'=>$total,'limit'=>$limit,'offset'=>$offset,'totals'=>['opening_balance'=>$this->fromMinor($openingMinor,$places),'period_debit'=>$this->fromMinor($this->toMinor((string)$periodTotals['debit_total'],$places),$places),'period_credit'=>$this->fromMinor($this->toMinor((string)$periodTotals['credit_total'],$places),$places),'closing_balance'=>$this->fromMinor($closing,$places),'page_balance'=>$this->fromMinor($balance,$places)]];
    }

    private function profitLoss(int $company,string $from,string $to,int $limit,int $offset,int $places):array
    {
        $query=$this->pdo->prepare("SELECT a.id,a.code,a.name,a.account_type,COALESCE(SUM(ml.debit),0) AS debit_total,COALESCE(SUM(ml.credit),0) AS credit_total FROM accounting_accounts a JOIN accounting_move_lines ml ON ml.account_id=a.id JOIN accounting_moves am ON am.id=ml.move_id AND am.company_id=a.company_id AND am.state='posted' AND am.accounting_date BETWEEN :date_from AND :date_to WHERE a.company_id=:company AND a.active=1 AND a.account_type IN ('income','income_other','expense','expense_other','expense_depreciation','expense_direct_cost') GROUP BY a.id,a.code,a.name,a.account_type ORDER BY a.account_type,a.code,a.id");$query->execute(['date_from'=>$from,'date_to'=>$to,'company'=>$company]);$all=[];$income='0';$expense='0';
        foreach($query->fetchAll() as $row){$debit=$this->toMinor((string)$row['debit_total'],$places);$credit=$this->toMinor((string)$row['credit_total'],$places);$amount=in_array($row['account_type'],['income','income_other'],true)?$this->addMinor($credit,$this->negateMinor($debit)):$this->addMinor($debit,$this->negateMinor($credit));$row['amount']=$this->fromMinor($amount,$places);$row['id']=(int)$row['id'];$row['debit_total']=(string)$row['debit_total'];$row['credit_total']=(string)$row['credit_total'];$all[]=$row;if(in_array($row['account_type'],['income','income_other'],true))$income=$this->addMinor($income,$amount);else$expense=$this->addMinor($expense,$amount);}
        $net=$this->addMinor($income,$this->negateMinor($expense));
        return ['records'=>array_slice($all,$offset,$limit),'total'=>count($all),'limit'=>$limit,'offset'=>$offset,'totals'=>['income'=>$this->fromMinor($income,$places),'expenses'=>$this->fromMinor($expense,$places),'net_profit'=>$this->fromMinor($net,$places)]];
    }

    private function balanceSheet(int $company,string $asOf,int $limit,int $offset,int $places):array
    {
        $fiscalYear=$this->fiscalYearForDate($company,$asOf);
        $accounts=$this->balanceSheetAccountBalances($company,$asOf,$places);
        $earnings=$this->balanceSheetEarnings($company,$fiscalYear['date_start'],$asOf,$places);

        $accountGroupByType=[
            'asset_cash'=>'assets.current.bank_cash',
            'asset_receivable'=>'assets.current.receivable',
            'asset_current'=>'assets.current.other',
            'asset_prepayments'=>'assets.current.other',
            'asset_fixed'=>'assets.fixed',
            'asset_non_current'=>'assets.other',
            'liability_payable'=>'liabilities.current.payable',
            'liability_credit_card'=>'liabilities.current.credit_cards',
            'liability_current'=>'liabilities.current.other',
            'liability_non_current'=>'liabilities.long_term',
            'equity'=>'equity.capital',
            'equity_retained'=>'equity.earnings.previous',
            'equity_unaffected'=>'equity.earnings.current',
        ];
        $accountGroups=array_fill_keys(array_values(array_unique($accountGroupByType)),[]);
        $groupBalances=array_fill_keys(array_keys($accountGroups),'0');
        foreach($accounts as $account){
            $groupKey=$accountGroupByType[$account['account_type']]??null;
            if($groupKey===null)continue;
            $accountGroups[$groupKey][]=$account;
            $groupBalances[$groupKey]=$this->addMinor($groupBalances[$groupKey],$account['_balance_minor']);
        }

        $assetsBankCash=$groupBalances['assets.current.bank_cash'];
        $assetsReceivable=$groupBalances['assets.current.receivable'];
        $assetsOtherCurrent=$groupBalances['assets.current.other'];
        $assetsCurrent=$this->addMinor($this->addMinor($assetsBankCash,$assetsReceivable),$assetsOtherCurrent);
        $assetsFixed=$groupBalances['assets.fixed'];
        $assetsOther=$groupBalances['assets.other'];
        $assets=$this->addMinor($this->addMinor($assetsCurrent,$assetsFixed),$assetsOther);

        $liabilitiesPayable=$groupBalances['liabilities.current.payable'];
        $liabilitiesCreditCards=$groupBalances['liabilities.current.credit_cards'];
        $liabilitiesOtherCurrent=$groupBalances['liabilities.current.other'];
        $liabilitiesCurrent=$this->addMinor($this->addMinor($liabilitiesPayable,$liabilitiesCreditCards),$liabilitiesOtherCurrent);
        $liabilitiesLongTerm=$groupBalances['liabilities.long_term'];
        $liabilities=$this->addMinor($liabilitiesCurrent,$liabilitiesLongTerm);

        $equityCapital=$groupBalances['equity.capital'];
        $equityRetained=$groupBalances['equity.earnings.previous'];
        $equityCurrentAccount=$groupBalances['equity.earnings.current'];
        $currentYearAdjustment=$this->addMinor($earnings['current_year'],$this->negateMinor($equityCurrentAccount));
        $previousYearEarnings=$this->addMinor($equityRetained,$earnings['previous_year']);
        $totalEarnings=$this->addMinor($previousYearEarnings,$earnings['current_year']);
        $equity=$this->addMinor($equityCapital,$totalEarnings);
        $liabilitiesAndEquity=$this->addMinor($liabilities,$equity);
        $balanceDifference=$this->addMinor($assets,$this->negateMinor($liabilitiesAndEquity));

        $accountNodes=[];
        foreach($accounts as $account){
            $accountNodes[$account['id']]=[
                'key'=>'account:'.$account['id'],
                'label'=>$account['name'],
                'row_type'=>'account',
                'account_id'=>$account['id'],
                'code'=>$account['code'],
                'account_type'=>$account['account_type'],
                'debit_total'=>$account['debit_total'],
                'credit_total'=>$account['credit_total'],
                'balance'=>$account['balance'],
                'expandable'=>false,
                'children'=>[],
            ];
        }
        $makeGroup=function(string $key,string $label) use($accountGroups,$groupBalances,$places,$accountNodes):array {
            $children=[];
            foreach($accountGroups[$key]??[] as $account)$children[]=$accountNodes[$account['id']];
            return $this->balanceSheetNode($key,$label,'account_group',$this->fromMinor($groupBalances[$key]??'0',$places),$children);
        };
        $earningsAccountNodes=[];
        foreach($accountGroups['equity.earnings.current'] as $account)$earningsAccountNodes[]=$accountNodes[$account['id']];
        $earningsAccountNodes[]=$this->balanceSheetNode('equity.earnings.current.calculated','Calculated current-year earnings','calculated',$this->fromMinor($currentYearAdjustment,$places));
        $previousEarningsChildren=[];
        foreach($accountGroups['equity.earnings.previous'] as $account)$previousEarningsChildren[]=$accountNodes[$account['id']];
        $previousEarningsChildren[]=$this->balanceSheetNode('equity.earnings.previous.unclosed','Unclosed prior-period profit and loss','calculated',$this->fromMinor($earnings['previous_year'],$places));

        $hierarchy=[
            $this->balanceSheetNode('assets','Assets','section',null,[
                $this->balanceSheetNode('assets.current','Current Assets','heading',null,[
                    $makeGroup('assets.current.bank_cash','Bank and Cash'),
                    $makeGroup('assets.current.receivable','Accounts Receivable'),
                    $makeGroup('assets.current.other','Other Current Assets'),
                ]),
                $this->balanceSheetNode('assets.current.total','Total Current Assets','subtotal',$this->fromMinor($assetsCurrent,$places)),
                $makeGroup('assets.fixed','Fixed Assets'),
                $makeGroup('assets.other','Other Assets'),
                $this->balanceSheetNode('assets.total','Total Assets','total',$this->fromMinor($assets,$places)),
            ]),
            $this->balanceSheetNode('liabilities_equity','Liabilities & Equity','section',null,[
                $this->balanceSheetNode('liabilities','Liabilities','heading',null,[
                    $this->balanceSheetNode('liabilities.current','Current Liabilities','heading',null,[
                        $makeGroup('liabilities.current.payable','Accounts Payable'),
                        $makeGroup('liabilities.current.credit_cards','Credit Cards'),
                        $makeGroup('liabilities.current.other','Other Current Liabilities'),
                    ]),
                    $this->balanceSheetNode('liabilities.current.total','Total Current Liabilities','subtotal',$this->fromMinor($liabilitiesCurrent,$places)),
                    $makeGroup('liabilities.long_term','Long-term Liabilities'),
                    $this->balanceSheetNode('liabilities.total','Total Liabilities','subtotal',$this->fromMinor($liabilities,$places)),
                ]),
                $this->balanceSheetNode('equity','Equity (& Earnings)','subsection',null,[
                    $makeGroup('equity.capital','Equity'),
                    $this->balanceSheetNode('equity.earnings','Earnings','heading',null,[
                        $this->balanceSheetNode('equity.earnings.current','Current Year Unallocated Earnings','calculated_group',$this->fromMinor($earnings['current_year'],$places),$earningsAccountNodes),
                        $this->balanceSheetNode('equity.earnings.previous','Previous Year Earnings','calculated_group',$this->fromMinor($previousYearEarnings,$places),$previousEarningsChildren),
                        $this->balanceSheetNode('equity.earnings.total','Total Earnings','subtotal',$this->fromMinor($totalEarnings,$places)),
                    ]),
                    $this->balanceSheetNode('equity.total','Total Equity (& Earnings)','subtotal',$this->fromMinor($equity,$places)),
                ]),
                $this->balanceSheetNode('liabilities_equity.total','Total Liabilities & Equity','total',$this->fromMinor($liabilitiesAndEquity,$places)),
            ]),
        ];

        $legacyRows=[];
        foreach($accounts as $account){
            if(in_array($account['account_type'],['equity_retained','equity_unaffected'],true)||$account['_balance_minor']==='0')continue;
            $row=$account;
            unset($row['_balance_minor']);
            $row['section']=str_starts_with($account['account_type'],'asset_')?'Assets':(str_starts_with($account['account_type'],'liability_')?'Liabilities':'Equity');
            $legacyRows[]=$row;
        }
        $legacyRows[]=['id'=>null,'code'=>'','name'=>'Current Year Unallocated Earnings','account_type'=>'current_earnings','section'=>'Equity','debit_total'=>'0','credit_total'=>'0','balance'=>$this->fromMinor($earnings['current_year'],$places)];
        $legacyRows[]=['id'=>null,'code'=>'','name'=>'Previous Year Earnings','account_type'=>'previous_earnings','section'=>'Equity','debit_total'=>'0','credit_total'=>'0','balance'=>$this->fromMinor($previousYearEarnings,$places)];

        $draftQuery=$this->pdo->prepare("SELECT COUNT(*) FROM accounting_moves WHERE company_id=:company AND state='draft' AND accounting_date<=:asof");
        $draftQuery->execute(['company'=>$company,'asof'=>$asOf]);
        $unpostedCount=(int)$draftQuery->fetchColumn();

        return [
            'records'=>array_slice($legacyRows,$offset,$limit),
            'total'=>count($legacyRows),
            'limit'=>$limit,
            'offset'=>$offset,
            'hierarchy'=>$hierarchy,
            'fiscal_year'=>$fiscalYear,
            'basis'=>'accrual',
            'entry_state'=>'posted',
            'warnings'=>$unpostedCount>0?[[
                'code'=>'unposted_journal_entries',
                'count'=>$unpostedCount,
                'message'=>'There are unposted journal entries dated on or before this period.',
            ]]:[],
            'totals'=>[
                'assets'=>$this->fromMinor($assets,$places),
                'total_assets'=>$this->fromMinor($assets,$places),
                'current_assets'=>$this->fromMinor($assetsCurrent,$places),
                'liabilities'=>$this->fromMinor($liabilities,$places),
                'total_liabilities'=>$this->fromMinor($liabilities,$places),
                'current_liabilities'=>$this->fromMinor($liabilitiesCurrent,$places),
                'equity'=>$this->fromMinor($equity,$places),
                'total_equity'=>$this->fromMinor($equity,$places),
                'current_year_earnings'=>$this->fromMinor($earnings['current_year'],$places),
                'previous_year_earnings'=>$this->fromMinor($previousYearEarnings,$places),
                'total_earnings'=>$this->fromMinor($totalEarnings,$places),
                'total_liabilities_and_equity'=>$this->fromMinor($liabilitiesAndEquity,$places),
                'equity_with_unclosed_earnings'=>$this->fromMinor($equity,$places),
                'balance_difference'=>$this->fromMinor($balanceDifference,$places),
            ],
        ];
    }

    private function fiscalYearForDate(int $company,string $asOf):array
    {
        try{
            $query=$this->pdo->prepare('SELECT code,name,date_start,date_end FROM accounting_fiscal_years WHERE company_id=:company AND date_start<=:asof_start AND date_end>=:asof_end ORDER BY date_start DESC,date_end ASC LIMIT 1');
            $query->execute(['company'=>$company,'asof_start'=>$asOf,'asof_end'=>$asOf]);
            $period=$query->fetch(PDO::FETCH_ASSOC);
            if($period){
                return ['code'=>$period['code'],'name'=>$period['name'],'date_start'=>$period['date_start'],'date_end'=>$period['date_end'],'source'=>'configured'];
            }
        }catch(PDOException $error){
            $driverCode=(int)($error->errorInfo[1]??0);
            if($driverCode!==1146&&$error->getCode()!=='42S02')throw $error;
        }

        $asOfDate=DateTimeImmutable::createFromFormat('!Y-m-d',$asOf);
        if(!$asOfDate)throw new InvalidArgumentException('As-of date must be a valid YYYY-MM-DD date.');
        $year=$asOfDate->format('Y');
        return ['code'=>'CY'.$year,'name'=>'Calendar Year '.$year,'date_start'=>$year.'-01-01','date_end'=>$year.'-12-31','source'=>'calendar_default'];
    }

    private function balanceSheetAccountBalances(int $company,string $asOf,int $places):array
    {
        $query=$this->pdo->prepare(
            "SELECT a.id,a.code,a.name,a.account_type,COALESCE(b.debit_total,0) AS debit_total,COALESCE(b.credit_total,0) AS credit_total " .
            'FROM accounting_accounts a LEFT JOIN (' .
                'SELECT ml.account_id,SUM(ml.debit) AS debit_total,SUM(ml.credit) AS credit_total ' .
                'FROM accounting_move_lines ml JOIN accounting_moves m ON m.id=ml.move_id ' .
                "WHERE m.company_id=:move_company AND m.state='posted' AND m.accounting_date<=:asof " .
                'GROUP BY ml.account_id' .
            ') b ON b.account_id=a.id ' .
            "WHERE a.company_id=:account_company AND (a.active=1 OR b.account_id IS NOT NULL) AND a.account_type IN ('asset_receivable','asset_cash','asset_current','asset_fixed','asset_non_current','asset_prepayments','liability_payable','liability_credit_card','liability_current','liability_non_current','equity','equity_unaffected','equity_retained') " .
            'ORDER BY CASE WHEN a.account_type LIKE \'asset%\' THEN 1 WHEN a.account_type LIKE \'liability%\' THEN 2 ELSE 3 END,a.code,a.id'
        );
        $query->execute(['move_company'=>$company,'asof'=>$asOf,'account_company'=>$company]);
        $rows=[];
        foreach($query->fetchAll(PDO::FETCH_ASSOC) as $row){
            $debit=$this->toMinor((string)$row['debit_total'],$places);
            $credit=$this->toMinor((string)$row['credit_total'],$places);
            $isAsset=str_starts_with($row['account_type'],'asset_');
            $balanceMinor=$isAsset?$this->addMinor($debit,$this->negateMinor($credit)):$this->addMinor($credit,$this->negateMinor($debit));
            $rows[]=[
                'id'=>(int)$row['id'],
                'code'=>$row['code'],
                'name'=>$row['name'],
                'account_type'=>$row['account_type'],
                'debit_total'=>(string)$row['debit_total'],
                'credit_total'=>(string)$row['credit_total'],
                'balance'=>$this->fromMinor($balanceMinor,$places),
                '_balance_minor'=>$balanceMinor,
            ];
        }
        return $rows;
    }

    private function balanceSheetEarnings(int $company,string $fiscalYearStart,string $asOf,int $places):array
    {
        $query=$this->pdo->prepare(
            "SELECT COALESCE(SUM(CASE WHEN m.accounting_date>=:current_start THEN ml.credit-ml.debit ELSE 0 END),0) AS current_year_net," .
            "COALESCE(SUM(CASE WHEN m.accounting_date<:previous_end THEN ml.credit-ml.debit ELSE 0 END),0) AS previous_year_net " .
            'FROM accounting_move_lines ml JOIN accounting_moves m ON m.id=ml.move_id ' .
            'JOIN accounting_accounts a ON a.id=ml.account_id AND a.company_id=m.company_id ' .
            "WHERE m.company_id=:company AND m.state='posted' AND m.accounting_date<=:asof AND a.account_type IN ('income','income_other','expense','expense_other','expense_depreciation','expense_direct_cost')"
        );
        $query->execute(['current_start'=>$fiscalYearStart,'previous_end'=>$fiscalYearStart,'company'=>$company,'asof'=>$asOf]);
        $row=$query->fetch(PDO::FETCH_ASSOC)?:[];
        return [
            'current_year'=>$this->toMinor((string)($row['current_year_net']??'0'),$places),
            'previous_year'=>$this->toMinor((string)($row['previous_year_net']??'0'),$places),
        ];
    }

    private function balanceSheetNode(string $key,string $label,string $rowType,?string $balance,array $children=[]):array
    {
        return ['key'=>$key,'label'=>$label,'row_type'=>$rowType,'balance'=>$balance,'expandable'=>$children!==[],'children'=>$children];
    }

    private function companyDetails(int $companyId):array{$q=$this->pdo->prepare('SELECT c.id,c.name,c.currency_code,cur.decimal_places FROM companies c JOIN currencies cur ON cur.currency_code=c.currency_code WHERE c.id=:id AND c.active=1');$q->execute(['id'=>$companyId]);$row=$q->fetch();if(!$row)throw new InvalidArgumentException('Company was not found or is archived.');return['id'=>(int)$row['id'],'name'=>$row['name'],'currency_code'=>$row['currency_code'],'decimal_places'=>(int)$row['decimal_places']];}
    private function companyId(mixed $raw,Authorization $auth):int{$id=$this->positiveId($raw,'Company');if(!$auth->canAccessCompany($id))throw new InvalidArgumentException('Company is outside your allowed company scope.');$q=$this->pdo->prepare('SELECT 1 FROM companies WHERE id=:id AND active=1');$q->execute(['id'=>$id]);if(!$q->fetchColumn())throw new InvalidArgumentException('Company was not found or is archived.');return$id;}
    private function positiveId(mixed $value,string $label):int{$id=filter_var($value,FILTER_VALIDATE_INT);if($id===false||$id<1)throw new InvalidArgumentException($label.' must be a positive integer.');return$id;}
    private function date(mixed $value,string $label):string{$raw=is_string($value)?$value:'';$date=DateTimeImmutable::createFromFormat('!Y-m-d',$raw);if(!$date||$date->format('Y-m-d')!==$raw)throw new InvalidArgumentException($label.' must be a valid YYYY-MM-DD date.');return$raw;}
    private function toMinor(string $value,int $places):string
    {
        if(!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D',$value,$m))throw new InvalidArgumentException('An Accounting amount was not a decimal value.');
        $whole=ltrim($m[2],'0');$whole=$whole===''?'0':$whole;$fraction=$m[3]??'';$scaled=$whole.str_pad(substr($fraction,0,$places),$places,'0');$scaled=ltrim($scaled,'0');$scaled=$scaled===''?'0':$scaled;
        if(isset($fraction[$places])&&$fraction[$places]>='5')$scaled=$this->addAbs($scaled,'1');
        return $scaled!=='0'&&($m[1]??'')==='-'?'-'.$scaled:$scaled;
    }
    private function fromMinor(string $minor,int $places):string
    {
        $negative=str_starts_with($minor,'-');$digits=ltrim($negative?substr($minor,1):$minor,'0');$digits=$digits===''?'0':$digits;
        if($places===0)return($negative&&$digits!=='0'?'-':'').$digits;
        $digits=str_pad($digits,$places+1,'0',STR_PAD_LEFT);$whole=substr($digits,0,-$places);$fraction=substr($digits,-$places);
        return($negative&&$digits!=='0'?'-':'').$whole.'.'.$fraction;
    }
    private function addMinor(string $left,string $right):string
    {
        $leftNegative=str_starts_with($left,'-');$rightNegative=str_starts_with($right,'-');$a=ltrim($leftNegative?substr($left,1):$left,'0');$b=ltrim($rightNegative?substr($right,1):$right,'0');$a=$a===''?'0':$a;$b=$b===''?'0':$b;
        if($leftNegative===$rightNegative){$sum=$this->addAbs($a,$b);return$leftNegative&&$sum!=='0'?'-'.$sum:$sum;}
        $compare=$this->compareAbs($a,$b);if($compare===0)return'0';if($compare>0){$difference=$this->subtractAbs($a,$b);return$leftNegative?'-'.$difference:$difference;}$difference=$this->subtractAbs($b,$a);return$rightNegative?'-'.$difference:$difference;
    }
    private function negateMinor(string $value):string{return$value==='0'?'0':(str_starts_with($value,'-')?substr($value,1):'-'.$value);}
    private function addAbs(string $a,string $b):string{$i=strlen($a)-1;$j=strlen($b)-1;$carry=0;$out='';while($i>=0||$j>=0||$carry){$digit=($i>=0?(int)$a[$i--]:0)+($j>=0?(int)$b[$j--]:0)+$carry;$out=($digit%10).$out;$carry=intdiv($digit,10);}return$out;}
    private function compareAbs(string $a,string $b):int{$a=ltrim($a,'0')?:'0';$b=ltrim($b,'0')?:'0';return strlen($a)<=>strlen($b)?:strcmp($a,$b);}
    private function subtractAbs(string $a,string $b):string{$i=strlen($a)-1;$j=strlen($b)-1;$borrow=0;$out='';while($i>=0){$digit=(int)$a[$i--]-$borrow-($j>=0?(int)$b[$j--]:0);$borrow=0;if($digit<0){$digit+=10;$borrow=1;}$out=$digit.$out;}return ltrim($out,'0')?:'0';}
}
