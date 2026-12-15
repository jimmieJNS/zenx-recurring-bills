<?php
/**
 * zenX Recurring Bills for Zen Books.
 *
 * Recurring templates (utilities, rent, subscriptions...) that
 * generate ordinary open Zen Books bills ahead of their due date.
 * Generation never moves money and never records a payment: when autopay
 * actually comes out of the bank, the bill is recorded paid on the Zen
 * Books Pay Bills tab like any other bill.
 *
 * Idempotent: one generated bill per template + due date, enforced by a
 * unique key, so generating twice (or on every admin page load) is safe.
 *
 * @license GNU General Public License v2.0
 */
class JnsRecurringBillsManager
{
    private static function t(string $name): string { return (defined('DB_PREFIX') ? DB_PREFIX : '') . $name; }

    public static function ensureSchema(): void
    {
        global $db;
        $db->Execute("CREATE TABLE IF NOT EXISTS " . self::t('jns_recurring_bills') . " (
            template_id INT AUTO_INCREMENT PRIMARY KEY,
            vendor_id INT NOT NULL,
            name VARCHAR(150) NOT NULL,
            category VARCHAR(100) DEFAULT '',
            amount_type VARCHAR(20) NOT NULL DEFAULT 'fixed',
            amount_cents BIGINT NOT NULL DEFAULT 0,
            frequency VARCHAR(20) NOT NULL DEFAULT 'monthly',
            interval_day INT NOT NULL DEFAULT 1,
            next_due_date DATE NOT NULL,
            create_days_ahead INT NOT NULL DEFAULT 7,
            autopay TINYINT NOT NULL DEFAULT 0,
            autopay_method VARCHAR(20) DEFAULT '',
            account_id INT NOT NULL DEFAULT 0,
            memo VARCHAR(255) DEFAULT '',
            reference_prefix VARCHAR(60) DEFAULT '',
            active TINYINT NOT NULL DEFAULT 1,
            last_generated_due DATE NULL,
            last_generated_at DATETIME NULL,
            created_by VARCHAR(100) DEFAULT '',
            updated_by VARCHAR(100) DEFAULT '',
            date_added DATETIME NULL,
            last_modified DATETIME NULL,
            KEY idx_active_due (active, next_due_date),
            KEY idx_vendor (vendor_id)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS " . self::t('jns_recurring_bill_runs') . " (
            run_id INT AUTO_INCREMENT PRIMARY KEY,
            template_id INT NOT NULL,
            due_date DATE NOT NULL,
            bill_id INT NOT NULL DEFAULT 0,
            amount_cents BIGINT NOT NULL DEFAULT 0,
            needs_review TINYINT NOT NULL DEFAULT 0,
            generated_by VARCHAR(100) DEFAULT '',
            generated_at DATETIME NULL,
            UNIQUE KEY uq_template_due (template_id, due_date),
            KEY idx_bill (bill_id)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
    }

    public static function schemaReady(): bool
    {
        global $db;
        $rs = $db->Execute("SHOW TABLES LIKE '" . self::t('jns_recurring_bills') . "'");
        return !$rs->EOF;
    }

    public static function zenBooksReady(): bool
    {
        global $db;
        $rs = $db->Execute("SHOW TABLES LIKE '" . self::t('jns_checks_bills') . "'");
        return !$rs->EOF;
    }

    private static function rows(string $sql): array
    {
        global $db;
        $out = [];
        $rs = $db->Execute($sql);
        while (!$rs->EOF) {
            $out[] = $rs->fields;
            $rs->MoveNext();
        }
        return $out;
    }

    private static function one(string $sql)
    {
        $r = self::rows($sql . ' LIMIT 1');
        return $r[0] ?? null;
    }

    private static function esc($s): string
    {
        global $db;
        return $db->prepare_input((string)$s);
    }

    public static function money(int $cents): string
    {
        return ($cents < 0 ? '-$' : '$') . number_format(abs($cents) / 100, 2);
    }

    public static function cents($v): int
    {
        $v = trim(str_replace(['$', ','], '', (string)$v));
        if ($v === '' || !is_numeric($v)) return 0;
        return (int)round(((float)$v) * 100);
    }

    public static function vendors(): array
    {
        if (!self::zenBooksReady()) return [];
        return self::rows("SELECT vendor_id, name, default_category FROM " . self::t('jns_checks_vendors') . " WHERE active=1 ORDER BY name");
    }

    public static function accounts(): array
    {
        if (!self::zenBooksReady()) return [];
        return self::rows("SELECT account_id, name, bank_name FROM " . self::t('jns_checks_bank_accounts') . " WHERE active=1 ORDER BY sort_order, account_id");
    }

    public static function categories(): array
    {
        $base = ['Utilities', 'Rent', 'Insurance', 'Telephone', 'Internet', 'Subscriptions',
            'Shipping/Postage', 'Office', 'Payroll Taxes', 'Loan', 'Other'];
        if (self::zenBooksReady()) {
            foreach (self::rows("SELECT DISTINCT category FROM " . self::t('jns_checks_bill_lines') . " WHERE category<>'' ORDER BY category") as $r) {
                if (!in_array($r['category'], $base, true)) $base[] = $r['category'];
            }
        }
        sort($base);
        return $base;
    }

    public static function templates(): array
    {
        if (!self::zenBooksReady()) {
            return self::rows("SELECT t.*, '' AS vendor_name,
                (SELECT COUNT(*) FROM " . self::t('jns_recurring_bill_runs') . " r WHERE r.template_id=t.template_id) AS generated_count
                FROM " . self::t('jns_recurring_bills') . " t ORDER BY t.active DESC, t.next_due_date, t.name");
        }
        return self::rows("SELECT t.*, v.name AS vendor_name,
            (SELECT COUNT(*) FROM " . self::t('jns_recurring_bill_runs') . " r WHERE r.template_id=t.template_id) AS generated_count
            FROM " . self::t('jns_recurring_bills') . " t
            LEFT JOIN " . self::t('jns_checks_vendors') . " v ON v.vendor_id=t.vendor_id
            ORDER BY t.active DESC, t.next_due_date, t.name");
    }

    public static function template(int $id)
    {
        if (!self::zenBooksReady()) {
            return self::one("SELECT t.*, '' AS vendor_name FROM " . self::t('jns_recurring_bills') . " t WHERE t.template_id=" . $id);
        }
        return self::one("SELECT t.*, v.name AS vendor_name FROM " . self::t('jns_recurring_bills') . " t
            LEFT JOIN " . self::t('jns_checks_vendors') . " v ON v.vendor_id=t.vendor_id
            WHERE t.template_id=" . $id);
    }

    public static function recentRuns(int $limit = 20): array
    {
        if (!self::zenBooksReady()) {
            return self::rows("SELECT r.*, t.name AS template_name, '' AS vendor_name,
                '' AS invoice_number, '' AS bill_status, 0 AS amount_paid_cents
                FROM " . self::t('jns_recurring_bill_runs') . " r
                LEFT JOIN " . self::t('jns_recurring_bills') . " t ON t.template_id=r.template_id
                ORDER BY r.run_id DESC LIMIT " . max(1, $limit));
        }
        return self::rows("SELECT r.*, t.name AS template_name, v.name AS vendor_name,
            b.invoice_number, b.status AS bill_status, b.amount_paid_cents
            FROM " . self::t('jns_recurring_bill_runs') . " r
            LEFT JOIN " . self::t('jns_recurring_bills') . " t ON t.template_id=r.template_id
            LEFT JOIN " . self::t('jns_checks_bills') . " b ON b.bill_id=r.bill_id
            LEFT JOIN " . self::t('jns_checks_vendors') . " v ON v.vendor_id=b.vendor_id
            ORDER BY r.run_id DESC LIMIT " . max(1, $limit));
    }

    public static function quickAddVendor(string $name, string $category): int
    {
        global $db;
        if (!self::zenBooksReady()) return 0;
        $existing = self::one("SELECT vendor_id FROM " . self::t('jns_checks_vendors') . " WHERE active=1 AND LOWER(name)='" . self::esc(strtolower($name)) . "'");
        if ($existing) return (int)$existing['vendor_id'];
        $db->Execute("INSERT INTO " . self::t('jns_checks_vendors') . "
            (name, remit_name, default_terms_days, default_category, payee_type, notes, date_added, last_modified)
            VALUES ('" . self::esc($name) . "','" . self::esc($name) . "',0,'" . self::esc($category)
            . "','vendor','Added from Recurring Bills',NOW(),NOW())");
        return (int)$db->Insert_ID();
    }

    /** Save a template. Returns [template_id, error]. */
    public static function save(array $d, string $admin): array
    {
        global $db;
        if (!self::zenBooksReady()) return [0, 'Zen Books is not installed; Recurring Bills needs its vendor and bill tables.'];
        $id = (int)($d['template_id'] ?? 0);
        $name = substr(trim((string)($d['name'] ?? '')), 0, 150);
        $category = substr(trim((string)($d['category'] ?? '')), 0, 100);
        $vendorId = (int)($d['vendor_id'] ?? 0);
        $newVendor = substr(trim((string)($d['new_vendor_name'] ?? '')), 0, 150);
        if ($vendorId <= 0 && $newVendor !== '') {
            $vendorId = self::quickAddVendor($newVendor, $category);
        }
        if ($name === '') return [0, 'Give the recurring bill a name (for example: Internet service).'];
        if ($vendorId <= 0) return [0, 'Pick a vendor, or type a new vendor name.'];
        if (!self::one("SELECT vendor_id FROM " . self::t('jns_checks_vendors') . " WHERE vendor_id=" . $vendorId)) {
            return [0, 'That vendor no longer exists. Pick another.'];
        }
        $amountType = in_array($d['amount_type'] ?? '', ['fixed', 'variable'], true) ? $d['amount_type'] : 'fixed';
        $amount = self::cents($d['amount'] ?? 0);
        if ($amount < 0) return [0, 'Amount cannot be negative.'];
        if ($amountType === 'fixed' && $amount <= 0) return [0, 'A fixed recurring bill needs an amount over $0. For bills that change (electric), choose Variable.'];
        $frequency = in_array($d['frequency'] ?? '', ['weekly', 'biweekly', 'monthly', 'quarterly', 'yearly'], true)
            ? $d['frequency'] : 'monthly';
        $nextDue = trim((string)($d['next_due_date'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextDue) || strtotime($nextDue) === false) {
            return [0, 'Next due date must be a real date.'];
        }
        $intervalDay = (int)($d['interval_day'] ?? 0);
        if (in_array($frequency, ['weekly', 'biweekly'], true)) {
            if ($intervalDay < 0 || $intervalDay > 6) $intervalDay = (int)date('w', strtotime($nextDue));
        } else {
            if ($intervalDay < 1 || $intervalDay > 31) $intervalDay = (int)date('j', strtotime($nextDue));
        }
        $ahead = max(0, min(90, (int)($d['create_days_ahead'] ?? 7)));
        $autopay = !empty($d['autopay']) ? 1 : 0;
        $method = in_array($d['autopay_method'] ?? '', ['ach', 'card', 'check', 'cash', 'other'], true)
            ? $d['autopay_method'] : '';
        if ($autopay && $method === '') $method = 'ach';
        $accountId = (int)($d['account_id'] ?? 0);
        $memo = substr(trim((string)($d['memo'] ?? '')), 0, 255);
        $prefix = substr(preg_replace('/[^A-Za-z0-9\-_ ]/', '', trim((string)($d['reference_prefix'] ?? ''))), 0, 60);
        $active = isset($d['active']) ? (!empty($d['active']) ? 1 : 0) : 1;

        $vals = "vendor_id=$vendorId, name='" . self::esc($name) . "', category='" . self::esc($category)
            . "', amount_type='$amountType', amount_cents=$amount, frequency='$frequency', interval_day=$intervalDay"
            . ", next_due_date='" . self::esc($nextDue) . "', create_days_ahead=$ahead, autopay=$autopay"
            . ", autopay_method='" . self::esc($autopay ? $method : '') . "', account_id=$accountId"
            . ", memo='" . self::esc($memo) . "', reference_prefix='" . self::esc($prefix) . "', active=$active"
            . ", updated_by='" . self::esc($admin) . "', last_modified=NOW()";
        if ($id > 0) {
            if (!self::template($id)) return [0, 'That recurring bill no longer exists.'];
            $db->Execute("UPDATE " . self::t('jns_recurring_bills') . " SET $vals WHERE template_id=$id");
            self::audit('recurring_update', $id, ['name' => $name, 'next_due' => $nextDue]);
            return [$id, ''];
        }
        $db->Execute("INSERT INTO " . self::t('jns_recurring_bills') . " SET $vals, created_by='" . self::esc($admin) . "', date_added=NOW()");
        $id = (int)$db->Insert_ID();
        self::audit('recurring_create', $id, ['name' => $name, 'next_due' => $nextDue, 'frequency' => $frequency]);
        return [$id, ''];
    }

    public static function setActive(int $id, int $active, string $admin): void
    {
        global $db;
        $db->Execute("UPDATE " . self::t('jns_recurring_bills') . " SET active=" . ($active ? 1 : 0)
            . ", updated_by='" . self::esc($admin) . "', last_modified=NOW() WHERE template_id=$id");
        self::audit($active ? 'recurring_resume' : 'recurring_pause', $id, []);
    }

    /** Delete the template only; bills already generated stay in Zen Books. */
    public static function delete(int $id, string $admin): void
    {
        global $db;
        $t = self::template($id);
        $db->Execute("DELETE FROM " . self::t('jns_recurring_bills') . " WHERE template_id=$id");
        self::audit('recurring_delete', $id, ['name' => $t['name'] ?? '', 'note' => 'generated bills kept']);
    }

    public static function advanceDue(string $due, string $frequency, int $intervalDay): string
    {
        $ts = strtotime($due);
        switch ($frequency) {
            case 'weekly':
                return date('Y-m-d', strtotime('+7 days', $ts));
            case 'biweekly':
                return date('Y-m-d', strtotime('+14 days', $ts));
            case 'quarterly':
                $months = 3;
                break;
            case 'yearly':
                $months = 12;
                break;
            default:
                $months = 1;
        }
        $y = (int)date('Y', $ts);
        $m = (int)date('n', $ts) + $months;
        while ($m > 12) { $m -= 12; $y++; }
        $day = min(max(1, $intervalDay), (int)date('t', mktime(0, 0, 0, $m, 1, $y)));
        return sprintf('%04d-%02d-%02d', $y, $m, $day);
    }

    /**
     * Generate open Zen Books bills for every active template whose next
     * due date is within its create-ahead window. Safe to run repeatedly.
     * Returns number of bills created.
     */
    public static function generateDue(string $admin = 'auto'): int
    {
        global $db;
        if (!self::schemaReady() || !self::zenBooksReady()) return 0;
        $today = date('Y-m-d');
        $created = 0;
        $templates = self::rows("SELECT * FROM " . self::t('jns_recurring_bills') . " WHERE active=1
            AND next_due_date <= DATE_ADD('$today', INTERVAL create_days_ahead DAY)
            ORDER BY next_due_date");
        foreach ($templates as $t) {
            $guard = 0;
            while ((int)$t['active'] === 1
                && $t['next_due_date'] <= date('Y-m-d', strtotime('+' . (int)$t['create_days_ahead'] . ' days'))
                && $guard++ < 60) {
                $due = $t['next_due_date'];
                $run = self::one("SELECT run_id, bill_id FROM " . self::t('jns_recurring_bill_runs') . "
                    WHERE template_id=" . (int)$t['template_id'] . " AND due_date='" . self::esc($due) . "'");
                if (!$run) {
                    $prefix = trim((string)$t['reference_prefix']) !== ''
                        ? trim((string)$t['reference_prefix'])
                        : 'REC-' . (int)$t['template_id'];
                    $invoice = substr($prefix . '-' . date('Ymd', strtotime($due)), 0, 100);
                    $existing = self::one("SELECT bill_id FROM " . self::t('jns_checks_bills') . " WHERE vendor_id="
                        . (int)$t['vendor_id'] . " AND invoice_number='" . self::esc($invoice) . "'");
                    if ($existing) {
                        $billId = (int)$existing['bill_id'];
                    } else {
                        $needsReview = $t['amount_type'] === 'variable' ? 1 : 0;
                        $memo = '[Recurring] ' . $t['name'];
                        if ($needsReview) $memo .= ' — VARIABLE: enter the actual amount before paying';
                        if ((int)$t['autopay'] === 1) {
                            $memo .= ' — Autopay (' . strtoupper((string)$t['autopay_method']) . '): record paid when it comes out of the bank';
                        }
                        if (trim((string)$t['memo']) !== '') $memo .= ' — ' . trim((string)$t['memo']);
                        $billDate = date('Y-m-d', strtotime($due . ' -' . (int)$t['create_days_ahead'] . ' days'));
                        $adminId = (int)($_SESSION['admin_id'] ?? 0);
                        $db->Execute("INSERT INTO " . self::t('jns_checks_bills') . "
                            (vendor_id, invoice_number, bill_date, due_date, amount_cents, amount_paid_cents, status, memo, entered_by_admin_id, date_added, last_modified)
                            VALUES (" . (int)$t['vendor_id'] . ",'" . self::esc($invoice) . "','$billDate','$due',"
                            . (int)$t['amount_cents'] . ",0,'open','" . self::esc(substr($memo, 0, 255)) . "',$adminId,NOW(),NOW())");
                        $billId = (int)$db->Insert_ID();
                        $db->Execute("INSERT INTO " . self::t('jns_checks_bill_lines') . " (bill_id, description, category, amount_cents)
                            VALUES ($billId,'" . self::esc($t['name']) . "','" . self::esc($t['category']) . "',"
                            . (int)$t['amount_cents'] . ")");
                        $created++;
                        self::audit('recurring_generated', (int)$t['template_id'],
                            ['bill_id' => $billId, 'due' => $due, 'amount_cents' => (int)$t['amount_cents'],
                             'needs_review' => $needsReview]);
                    }
                    $db->Execute("INSERT IGNORE INTO " . self::t('jns_recurring_bill_runs') . "
                        (template_id, due_date, bill_id, amount_cents, needs_review, generated_by, generated_at)
                        VALUES (" . (int)$t['template_id'] . ",'" . self::esc($due) . "',$billId,"
                        . (int)$t['amount_cents'] . "," . ($t['amount_type'] === 'variable' ? 1 : 0)
                        . ",'" . self::esc($admin) . "',NOW())");
                }
                $next = self::advanceDue($due, (string)$t['frequency'], (int)$t['interval_day']);
                $db->Execute("UPDATE " . self::t('jns_recurring_bills') . " SET next_due_date='$next',
                    last_generated_due='" . self::esc($due) . "', last_generated_at=NOW()
                    WHERE template_id=" . (int)$t['template_id']);
                $t['next_due_date'] = $next;
            }
        }
        return $created;
    }

    public static function audit(string $action, int $templateId, array $detail): void
    {
        global $db;
        $rs = $db->Execute("SHOW TABLES LIKE '" . self::t('jns_checks_audit') . "'");
        if ($rs->EOF) return;
        $adminId = (int)($_SESSION['admin_id'] ?? 0);
        $name = '';
        if ($adminId > 0) {
            $a = self::one("SELECT admin_name FROM " . TABLE_ADMIN . " WHERE admin_id=$adminId");
            $name = (string)($a['admin_name'] ?? '');
        }
        $db->Execute("INSERT INTO " . self::t('jns_checks_audit') . " (admin_id, admin_name, action, entity_type, entity_id, detail, created_at)
            VALUES ($adminId,'" . self::esc($name) . "','" . self::esc($action) . "','recurring_bill',$templateId,'"
            . self::esc(json_encode($detail)) . "',NOW())");
    }
}
