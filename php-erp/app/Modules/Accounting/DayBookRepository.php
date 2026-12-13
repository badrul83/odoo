<?php
declare(strict_types=1);

namespace Erp\Modules\Accounting;

use DateTimeImmutable;
use DateTimeZone;
use Erp\Core\Security\AccessDeniedException;
use Erp\Core\Security\Authorization;
use Erp\Core\Security\UserContext;
use InvalidArgumentException;
use PDO;

/** Read-only Day Book projection over the posted accounting ledger. */
final class DayBookRepository
{
    private const VOUCHER_TYPES = ['Sales','Purchase','Receipt','Payment','Contra','Journal','Credit Note','Debit Note'];
    private const VOUCHER_TYPE_SQL = "CASE
        WHEN m.move_type='customer_invoice' AND ci.document_type='invoice' THEN 'Sales'
        WHEN m.move_type='customer_credit_note' AND ci.document_type='credit_note' THEN 'Credit Note'
        WHEN m.move_type='vendor_bill' THEN 'Purchase'
        WHEN m.move_type='customer_payment' THEN 'Receipt'
        WHEN m.move_type='vendor_payment' THEN 'Payment'
        WHEN m.move_type='general' THEN 'Journal'
        WHEN m.move_type='customer_credit_note' THEN 'Credit Note'
        WHEN m.move_type='vendor_credit_note' THEN 'Debit Note'
        ELSE NULL END";

    public function __construct(private readonly PDO $pdo, private readonly string $fallbackTimezone = 'Asia/Dhaka') {}

    public function search(array $filters, UserContext $user, Authorization $auth): array
    {
        if (!$auth->allows('accounting.read')) throw new AccessDeniedException('You do not have permission to read the Day Book.');
        $unknown = array_diff(array_keys($filters), ['company_id','date_from','date_to','voucher_type','view','party','ledger','voucher_number','narration','amount_min','amount_max','details','limit','offset']);
        if ($unknown) throw new InvalidArgumentException('Unsupported Day Book filters: '.implode(', ', $unknown));

        $companyId = $this->companyId($filters['company_id'] ?? $user->defaultCompanyId, $auth);
        if (!$auth->allowsForCompany('accounting.read', $companyId)) throw new AccessDeniedException('You do not have permission to read this company’s Day Book.');
        $companyQuery = $this->pdo->prepare('SELECT co.id,co.name,co.currency_code,cur.decimal_places,co.timezone FROM companies co JOIN currencies cur ON cur.currency_code=co.currency_code WHERE co.id=:company AND co.active=1');
        $companyQuery->execute(['company' => $companyId]);
        $company = $companyQuery->fetch();
        if (!$company) throw new InvalidArgumentException('Company was not found or is archived.');

        $timezoneName = trim((string)($company['timezone'] ?? '')) ?: $this->fallbackTimezone;
        try { $today = (new DateTimeImmutable('now', new DateTimeZone($timezoneName)))->format('Y-m-d'); }
        catch (\Throwable) { $timezoneName = $this->fallbackTimezone; $today = (new DateTimeImmutable('now', new DateTimeZone($timezoneName)))->format('Y-m-d'); }

        $view = (string)($filters['view'] ?? 'main');
        if (!in_array($view, ['main','draft','postdated','cancelled'], true)) throw new InvalidArgumentException('Select a valid Day Book view.');
        $datesWereSent = array_key_exists('date_from', $filters) || array_key_exists('date_to', $filters);
        $fromRaw = trim((string)($filters['date_from'] ?? ''));
        $toRaw = trim((string)($filters['date_to'] ?? ''));
        if (!$datesWereSent) { $fromRaw = $today; $toRaw = $today; }
        if ($fromRaw !== '' && $toRaw === '') $toRaw = $fromRaw;
        if ($toRaw !== '' && $fromRaw === '') $fromRaw = $toRaw;
        $from = $fromRaw === '' ? null : $this->date($fromRaw, 'Start date');
        $to = $toRaw === '' ? null : $this->date($toRaw, 'End date');
        if ($from !== null && $to !== null && $from > $to) throw new InvalidArgumentException('Start date must be on or before the end date.');

        $voucherType = trim((string)($filters['voucher_type'] ?? ''));
        if ($voucherType !== '' && !in_array($voucherType, self::VOUCHER_TYPES, true)) throw new InvalidArgumentException('Select a valid voucher type.');
        $limit = max(1, min(100, (int)($filters['limit'] ?? 50)));
        $offset = max(0, min(10000000, (int)($filters['offset'] ?? 0)));
        $where = ['db.voucher_type IS NOT NULL'];
        $params = [];
        if ($view !== 'cancelled') $params['move_company'] = $companyId;
        if (in_array($view, ['main','postdated'], true)) $params['today'] = $today;
        if ($voucherType !== '') { $where[] = 'db.voucher_type=:voucher_type'; $params['voucher_type'] = $voucherType; }
        if ($from !== null) { $where[] = 'db.accounting_date>=:date_from'; $params['date_from'] = $from; }
        if ($to !== null) { $where[] = 'db.accounting_date<=:date_to'; $params['date_to'] = $to; }
        $this->addTextFilter($where, $params, 'db.party_name', $filters['party'] ?? '', 'party');
        $this->addTextFilter($where, $params, 'db.ledger_search', $filters['ledger'] ?? '', 'ledger');
        $this->addTextFilter($where, $params, 'db.voucher_number', $filters['voucher_number'] ?? '', 'voucher_number');
        $this->addTextFilter($where, $params, 'db.narration', $filters['narration'] ?? '', 'narration');
        $min = $this->optionalAmount($filters['amount_min'] ?? '', 'Minimum amount');
        $max = $this->optionalAmount($filters['amount_max'] ?? '', 'Maximum amount');
        if ($min !== null && $max !== null && (float)$min > (float)$max) throw new InvalidArgumentException('Minimum amount cannot exceed maximum amount.');
        if ($min !== null) { $where[] = '(db.debit_amount>=:amount_min OR db.credit_amount>=:amount_min)'; $params['amount_min'] = $min; }
        if ($max !== null) { $where[] = '(db.debit_amount<=:amount_max AND db.credit_amount<=:amount_max)'; $params['amount_max'] = $max; }
        $whereSql = implode(' AND ', $where);

        $moveState = match ($view) {
            'draft' => "m.state='draft'",
            'postdated' => "m.state='posted' AND m.accounting_date>:today",
            default => "m.state='posted' AND m.accounting_date<=:today",
        };
        if ($view === 'cancelled') $moveSql = '';
        else $moveSql = $this->moveSelectSql($moveState);
        $includeCancelled = in_array($view, ['main','cancelled'], true);
        if ($view === 'draft') {
            $params['draft_customer_company'] = $companyId;
            $params['draft_vendor_company'] = $companyId;
            $params['draft_debit_note_company'] = $companyId;
            $baseSql = $moveSql.' UNION ALL '.$this->draftSelectSql();
        } else {
            $baseSql = $includeCancelled ? $moveSql.($moveSql !== '' ? ' UNION ALL ' : '').$this->cancelledSelectSql() : $moveSql;
        }
        if ($includeCancelled) {
            $params['cancel_customer_company'] = $companyId;
            $params['cancel_vendor_company'] = $companyId;
            $params['cancel_debit_note_company'] = $companyId;
        }
        if ($baseSql === '') $baseSql = $this->emptySelectSql();

        $aggregate = $this->pdo->prepare('SELECT COUNT(*) AS total,COALESCE(SUM(db.debit_amount),0) AS debit_total,COALESCE(SUM(db.credit_amount),0) AS credit_total FROM ('.$baseSql.') db WHERE '.$whereSql);
        $aggregate->execute($params);
        $totals = $aggregate->fetch() ?: ['total'=>0,'debit_total'=>'0','credit_total'=>'0'];
        $page = $this->pdo->prepare('SELECT db.* FROM ('.$baseSql.') db WHERE '.$whereSql.' ORDER BY db.accounting_date DESC,db.voucher_number DESC,db.sort_key DESC LIMIT :limit OFFSET :offset');
        foreach ($params as $key => $value) $page->bindValue(':'.$key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $page->bindValue(':limit', $limit, PDO::PARAM_INT);
        $page->bindValue(':offset', $offset, PDO::PARAM_INT);
        $page->execute();
        $records = $page->fetchAll();
        foreach ($records as &$record) {
            $record['move_id'] = $record['move_id'] === null ? null : (int)$record['move_id'];
            $record['source_id'] = (int)$record['source_id'];
            $record['source_parent_id'] = $record['source_parent_id'] === null ? null : (int)$record['source_parent_id'];
            $record['is_cancelled'] = (bool)$record['is_cancelled'];
            $record['lines'] = [];
        }
        unset($record);
        if (!empty($filters['details']) && $records) $this->attachDetails($records, $companyId);

        return [
            'company' => ['id'=>(int)$company['id'],'name'=>(string)$company['name'],'currency_code'=>(string)$company['currency_code'],'decimal_places'=>(int)$company['decimal_places']],
            'today' => $today,
            'timezone' => $timezoneName,
            'view' => $view,
            'date_from' => $from,
            'date_to' => $to,
            'records' => $records,
            'total' => (int)$totals['total'],
            'limit' => $limit,
            'offset' => $offset,
            'totals' => ['debit'=>(string)$totals['debit_total'],'credit'=>(string)$totals['credit_total'],'hidden_rows_included'=>true],
            'capabilities' => ['cost_centre'=>false,'contra'=>false,'posted_cancellation'=>false,'optional_flag'=>false],
        ];
    }

    private function moveSelectSql(string $stateSql): string
    {
        $type = self::VOUCHER_TYPE_SQL;
        $party = 'COALESCE(ci_party.name,vb_party.name,vcn_party.name,cp_party.name,vp_party.name)';
        $firstDebitLedger = "(SELECT CONCAT(da.code,' · ',da.name) FROM accounting_move_lines dl JOIN accounting_accounts da ON da.id=dl.account_id AND da.company_id=m.company_id WHERE dl.move_id=m.id AND dl.debit>0 ORDER BY dl.sequence,dl.id LIMIT 1)";
        $firstDebitAmount = '(SELECT dl.debit FROM accounting_move_lines dl WHERE dl.move_id=m.id AND dl.debit>0 ORDER BY dl.sequence,dl.id LIMIT 1)';
        $allLedgers = "(SELECT GROUP_CONCAT(DISTINCT CONCAT(la.code,' · ',la.name) ORDER BY la.code SEPARATOR ' · ') FROM accounting_move_lines lm JOIN accounting_accounts la ON la.id=lm.account_id AND la.company_id=m.company_id WHERE lm.move_id=m.id)";
        return "SELECT m.id AS move_id,m.reference_model,m.reference_id AS source_id,CASE WHEN m.reference_model='vendor_credit_note' THEN vcn.vendor_bill_id ELSE NULL END AS source_parent_id,m.company_id,m.name AS voucher_number,m.accounting_date,m.currency_code,
            {$type} AS voucher_type,
            CASE WHEN {$type}='Journal' THEN COALESCE({$firstDebitLedger},j.name) ELSE COALESCE({$party},{$firstDebitLedger},j.name) END AS particulars,
            {$party} AS party_name,COALESCE({$allLedgers},'') AS ledger_search,
            CASE WHEN {$type} IN ('Sales','Payment','Debit Note') THEN m.total_debit WHEN {$type}='Journal' THEN COALESCE({$firstDebitAmount},0) ELSE 0 END AS debit_amount,
            CASE WHEN {$type} IN ('Purchase','Receipt','Credit Note') THEN m.total_credit ELSE 0 END AS credit_amount,
            COALESCE(mje.narration,'') AS narration,m.state AS status,0 AS is_cancelled,m.id AS sort_key
            FROM accounting_moves m
            JOIN accounting_journals j ON j.id=m.journal_id AND j.company_id=m.company_id
            LEFT JOIN customer_invoices ci ON m.reference_model='customer_invoice' AND ci.id=m.reference_id AND ci.company_id=m.company_id
            LEFT JOIN contacts ci_party ON ci_party.id=ci.partner_contact_id
            LEFT JOIN vendor_bills vb ON m.reference_model='vendor_bill' AND vb.id=m.reference_id AND vb.company_id=m.company_id
            LEFT JOIN contacts vb_party ON vb_party.id=vb.partner_contact_id
            LEFT JOIN vendor_credit_notes vcn ON m.reference_model='vendor_credit_note' AND vcn.id=m.reference_id AND vcn.company_id=m.company_id
            LEFT JOIN contacts vcn_party ON vcn_party.id=vcn.partner_contact_id
            LEFT JOIN customer_payments cp ON m.reference_model='customer_payment' AND cp.id=m.reference_id AND cp.company_id=m.company_id
            LEFT JOIN contacts cp_party ON cp_party.id=cp.partner_contact_id
            LEFT JOIN vendor_payments vp ON m.reference_model='vendor_payment' AND vp.id=m.reference_id AND vp.company_id=m.company_id
            LEFT JOIN contacts vp_party ON vp_party.id=vp.partner_contact_id
            LEFT JOIN accounting_manual_journal_entries mje ON m.reference_model='manual_journal_entry' AND mje.id=m.reference_id AND mje.company_id=m.company_id
            WHERE m.company_id=:move_company AND {$stateSql} AND {$type} IS NOT NULL";
    }

    private function cancelledSelectSql(): string
    {
        return "SELECT NULL AS move_id,'customer_invoice' AS reference_model,ci.id AS source_id,NULL AS source_parent_id,ci.company_id,ci.name AS voucher_number,ci.invoice_date AS accounting_date,
            ci.currency_code,CASE WHEN ci.document_type='credit_note' THEN 'Credit Note' ELSE 'Sales' END AS voucher_type,
            COALESCE(c.name,'') AS particulars,COALESCE(c.name,'') AS party_name,'' AS ledger_search,'' AS narration,0 AS debit_amount,0 AS credit_amount,
            'Cancelled' AS status,1 AS is_cancelled,ci.id AS sort_key
            FROM customer_invoices ci LEFT JOIN contacts c ON c.id=ci.partner_contact_id
            WHERE ci.company_id=:cancel_customer_company AND ci.state='cancelled' AND ci.accounting_move_id IS NULL
            UNION ALL
            SELECT NULL AS move_id,'vendor_bill' AS reference_model,vb.id AS source_id,NULL AS source_parent_id,vb.company_id,vb.name AS voucher_number,vb.bill_date AS accounting_date,
            vb.currency_code,'Purchase' AS voucher_type,COALESCE(c.name,'') AS particulars,COALESCE(c.name,'') AS party_name,'' AS ledger_search,'' AS narration,
            0 AS debit_amount,0 AS credit_amount,'Cancelled' AS status,1 AS is_cancelled,vb.id AS sort_key
            FROM vendor_bills vb LEFT JOIN contacts c ON c.id=vb.partner_contact_id
            WHERE vb.company_id=:cancel_vendor_company AND vb.state='cancelled' AND vb.accounting_move_id IS NULL
            UNION ALL
            SELECT NULL AS move_id,'vendor_credit_note' AS reference_model,vcn.id AS source_id,vcn.vendor_bill_id AS source_parent_id,vcn.company_id,vcn.name AS voucher_number,vcn.credit_date AS accounting_date,
            vcn.currency_code,'Debit Note' AS voucher_type,COALESCE(c.name,'') AS particulars,COALESCE(c.name,'') AS party_name,'' AS ledger_search,'' AS narration,
            0 AS debit_amount,0 AS credit_amount,'Cancelled' AS status,1 AS is_cancelled,vcn.id AS sort_key
            FROM vendor_credit_notes vcn LEFT JOIN contacts c ON c.id=vcn.partner_contact_id
            WHERE vcn.company_id=:cancel_debit_note_company AND vcn.state='cancelled' AND vcn.accounting_move_id IS NULL";
    }

    private function draftSelectSql(): string
    {
        return "SELECT NULL AS move_id,'customer_invoice' AS reference_model,ci.id AS source_id,NULL AS source_parent_id,ci.company_id,ci.name AS voucher_number,ci.invoice_date AS accounting_date,
            ci.currency_code,CASE WHEN ci.document_type='credit_note' THEN 'Credit Note' ELSE 'Sales' END AS voucher_type,COALESCE(c.name,'') AS particulars,
            COALESCE(c.name,'') AS party_name,'' AS ledger_search,'' AS narration,
            CASE WHEN ci.document_type='credit_note' THEN 0 ELSE ci.total_amount END AS debit_amount,
            CASE WHEN ci.document_type='credit_note' THEN ci.total_amount ELSE 0 END AS credit_amount,
            'draft' AS status,0 AS is_cancelled,ci.id AS sort_key
            FROM customer_invoices ci LEFT JOIN contacts c ON c.id=ci.partner_contact_id
            WHERE ci.company_id=:draft_customer_company AND ci.state='draft' AND ci.accounting_move_id IS NULL
            UNION ALL
            SELECT NULL AS move_id,'vendor_bill' AS reference_model,vb.id AS source_id,NULL AS source_parent_id,vb.company_id,vb.name AS voucher_number,vb.accounting_date,
            vb.currency_code,'Purchase' AS voucher_type,COALESCE(c.name,'') AS particulars,COALESCE(c.name,'') AS party_name,'' AS ledger_search,'' AS narration,
            0 AS debit_amount,vb.total_amount AS credit_amount,'draft' AS status,0 AS is_cancelled,vb.id AS sort_key
            FROM vendor_bills vb LEFT JOIN contacts c ON c.id=vb.partner_contact_id
            WHERE vb.company_id=:draft_vendor_company AND vb.state='draft' AND vb.accounting_move_id IS NULL
            UNION ALL
            SELECT NULL AS move_id,'vendor_credit_note' AS reference_model,vcn.id AS source_id,vcn.vendor_bill_id AS source_parent_id,vcn.company_id,vcn.name AS voucher_number,vcn.credit_date AS accounting_date,
            vcn.currency_code,'Debit Note' AS voucher_type,COALESCE(c.name,'') AS particulars,COALESCE(c.name,'') AS party_name,'' AS ledger_search,'' AS narration,
            vcn.amount AS debit_amount,0 AS credit_amount,'draft' AS status,0 AS is_cancelled,vcn.id AS sort_key
            FROM vendor_credit_notes vcn LEFT JOIN contacts c ON c.id=vcn.partner_contact_id
            WHERE vcn.company_id=:draft_debit_note_company AND vcn.state='draft' AND vcn.accounting_move_id IS NULL";
    }

    private function emptySelectSql(): string
    {
        return "SELECT NULL AS move_id,'' AS reference_model,0 AS source_id,NULL AS source_parent_id,0 AS company_id,'' AS voucher_number,'1970-01-01' AS accounting_date,'' AS currency_code,
            '' AS voucher_type,'' AS particulars,'' AS party_name,'' AS ledger_search,'' AS narration,0 AS debit_amount,0 AS credit_amount,'' AS status,0 AS is_cancelled,0 AS sort_key WHERE 1=0";
    }

    private function attachDetails(array &$records, int $companyId): void
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn(array $row): ?int => $row['move_id'], $records), static fn(?int $id): bool => $id !== null)));
        if (!$ids) return;
        $placeholders = [];
        $params = ['company' => $companyId];
        foreach ($ids as $index => $id) { $key = 'move_'.$index; $placeholders[] = ':'.$key; $params[$key] = $id; }
        $query = $this->pdo->prepare('SELECT ml.move_id,ml.sequence,a.code AS account_code,a.name AS account_name,c.name AS contact_name,ml.label,ml.debit,ml.credit,ml.currency_code FROM accounting_move_lines ml JOIN accounting_moves m ON m.id=ml.move_id AND m.company_id=:company JOIN accounting_accounts a ON a.id=ml.account_id AND a.company_id=m.company_id LEFT JOIN contacts c ON c.id=ml.contact_id WHERE ml.move_id IN ('.implode(',', $placeholders).') ORDER BY ml.move_id,ml.sequence,ml.id');
        $query->execute($params);
        $byMove = [];
        foreach ($query->fetchAll() as $line) { $byMove[(int)$line['move_id']][] = $line; }
        foreach ($records as &$record) if ($record['move_id'] !== null) $record['lines'] = $byMove[$record['move_id']] ?? [];
        unset($record);
    }

    private function addTextFilter(array &$where, array &$params, string $column, mixed $raw, string $key): void
    {
        $text = trim((string)$raw);
        if ($text === '') return;
        if (mb_strlen($text) > 120) throw new InvalidArgumentException('Day Book filter text must be 120 characters or fewer.');
        $where[] = $column.' LIKE :'.$key.' ESCAPE \'!\'';
        $params[$key] = '%'.str_replace(['!','%','_'], ['!!','!%','!_'], $text).'%';
    }

    private function optionalAmount(mixed $raw, string $label): ?string
    {
        $value = trim((string)$raw);
        if ($value === '') return null;
        if (!preg_match('/^\d{1,16}(?:\.\d{1,6})?$/', $value)) throw new InvalidArgumentException($label.' must be a non-negative amount with up to 6 decimals.');
        return $value;
    }

    private function companyId(mixed $raw, Authorization $auth): int
    {
        $id = filter_var($raw, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) throw new InvalidArgumentException('Select a valid company.');
        if (!$auth->canAccessCompany($id)) throw new InvalidArgumentException('Company is outside your allowed company scope.');
        return $id;
    }

    private function date(string $value, string $label): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) throw new InvalidArgumentException($label.' must be a valid YYYY-MM-DD date.');
        return $value;
    }
}
