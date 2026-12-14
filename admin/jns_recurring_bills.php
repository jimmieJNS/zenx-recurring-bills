<?php
/** Tools > Recurring Bills: recurring templates that generate Zen Books bills. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/admin/includes/classes/JnsRecurringBillsManager.php';
JnsRecurringBillsManager::ensureSchema();

function jns_rb_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function jns_rb_admin() {
    global $db;
    $id = (int)($_SESSION['admin_id'] ?? 0);
    if ($id > 0) {
        $rs = $db->Execute("SELECT admin_name FROM " . TABLE_ADMIN . " WHERE admin_id = " . $id . " LIMIT 1");
        if (!$rs->EOF && $rs->fields['admin_name'] !== '') return $rs->fields['admin_name'];
    }
    return 'admin#' . $id;
}
function jns_rb_token() {
    return '<input type="hidden" name="securityToken" value="'
        . jns_rb_e($_SESSION['securityToken'] ?? '') . '">';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['securityToken'])
        || !hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)$_POST['securityToken'])) {
        $messageStack->add_session('Security token mismatch. Please try again.', 'error');
        zen_redirect(zen_href_link(FILENAME_JNS_RECURRING_BILLS));
    }
    $action = (string)($_POST['jns_rb_action'] ?? '');
    $admin = jns_rb_admin();
    if ($action === 'save') {
        [$id, $err] = JnsRecurringBillsManager::save($_POST, $admin);
        if ($err !== '') {
            $messageStack->add_session($err, 'error');
        } else {
            $made = JnsRecurringBillsManager::generateDue($admin);
            $messageStack->add_session('Recurring bill saved.'
                . ($made > 0 ? ' ' . $made . ' open bill(s) generated in Zen Books.' : ''), 'success');
        }
    } elseif ($action === 'generate') {
        $made = JnsRecurringBillsManager::generateDue($admin);
        $messageStack->add_session($made > 0
            ? $made . ' open bill(s) generated in Zen Books.'
            : 'Nothing due to generate yet.', 'success');
    } elseif ($action === 'pause' || $action === 'resume') {
        JnsRecurringBillsManager::setActive((int)($_POST['template_id'] ?? 0), $action === 'resume' ? 1 : 0, $admin);
        $messageStack->add_session('Recurring bill ' . ($action === 'resume' ? 'resumed.' : 'paused.'), 'success');
    } elseif ($action === 'delete') {
        JnsRecurringBillsManager::delete((int)($_POST['template_id'] ?? 0), $admin);
        $messageStack->add_session('Template deleted. Bills already generated stay in Zen Books.', 'success');
    }
    zen_redirect(zen_href_link(FILENAME_JNS_RECURRING_BILLS));
}

// Generate anything due whenever this page (or any admin page) is opened.
JnsRecurringBillsManager::generateDue(jns_rb_admin());

$templates = JnsRecurringBillsManager::templates();
$runs = JnsRecurringBillsManager::recentRuns(20);
$vendors = JnsRecurringBillsManager::vendors();
$accounts = JnsRecurringBillsManager::accounts();
$categories = JnsRecurringBillsManager::categories();
$edit = !empty($_GET['edit']) ? JnsRecurringBillsManager::template((int)$_GET['edit']) : null;
$f = $edit ?: ['template_id' => 0, 'vendor_id' => 0, 'name' => '', 'category' => '', 'amount_type' => 'fixed',
    'amount_cents' => 0, 'frequency' => 'monthly', 'interval_day' => (int)date('j'),
    'next_due_date' => date('Y-m-d', strtotime('+7 days')), 'create_days_ahead' => 7,
    'autopay' => 1, 'autopay_method' => 'ach', 'account_id' => 0, 'memo' => '',
    'reference_prefix' => '', 'active' => 1];
$freqLabels = ['weekly' => 'Weekly', 'biweekly' => 'Every 2 weeks', 'monthly' => 'Monthly',
    'quarterly' => 'Quarterly', 'yearly' => 'Yearly'];
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>Recurring Bills</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.jns-rb-wrap{padding:16px;max-width:1150px}
.jns-rb-card{border:1px solid #ccc;border-radius:10px;padding:14px;margin:10px 0;background:#fff}
.jns-rb-wrap table{width:100%;border-collapse:collapse}
.jns-rb-wrap th,.jns-rb-wrap td{padding:7px;border-bottom:1px solid #e5e5e5;text-align:left;vertical-align:top}
.jns-rb-wrap .r{text-align:right}
.jns-rb-paused{opacity:.55}
.jns-rb-badge{display:inline-block;background:#17365d;color:#fff;border-radius:999px;padding:1px 8px;font-size:11px}
.jns-rb-warn{background:#fff3cd}
.jns-rb-grid{display:flex;flex-wrap:wrap;gap:12px}
.jns-rb-grid label{display:block;font-weight:600;margin-bottom:2px}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="jns-rb-wrap">
<h1>Recurring Bills</h1>
<p>Set up Spectrum, electric, rent, subscriptions and other repeating bills once.
Zen Books creates the open bill ahead of its due date, so it shows on the
Dashboard, Bills and Pay Bills tabs like any other bill.
<strong>This never moves money and never records a payment</strong> &mdash; when autopay
actually comes out of the bank, record it paid on Pay Bills (ACH or Card) with memo
&ldquo;Autopay&rdquo;. Never also add a manual register withdrawal, or it counts twice.</p>
<p><a href="<?php echo zen_href_link(FILENAME_JNS_CHECKS, 'view=bills'); ?>">Zen Books &mdash; Bills</a> ·
<a href="<?php echo zen_href_link(FILENAME_JNS_CHECKS, 'view=pay'); ?>">Pay Bills</a> ·
<a href="<?php echo zen_href_link(FILENAME_JNS_CHECKS, 'view=dashboard'); ?>">Dashboard</a></p>

<form method="post" style="display:inline"><?php echo jns_rb_token(); ?>
<button type="submit" name="jns_rb_action" value="generate" class="btn btn-primary">Generate due bills now</button>
<small>Safe to click any time &mdash; the same bill is never created twice. Bills also generate automatically when an admin page is opened.</small></form>

<div class="jns-rb-card">
<h2><?php echo $edit ? 'Edit recurring bill' : 'Add recurring bill'; ?></h2>
<form method="post"><?php echo jns_rb_token(); ?>
<input type="hidden" name="jns_rb_action" value="save">
<input type="hidden" name="template_id" value="<?php echo (int)$f['template_id']; ?>">
<div class="jns-rb-grid">
<div><label>Name</label><input type="text" name="name" required maxlength="150" size="28"
  value="<?php echo jns_rb_e($f['name']); ?>" placeholder="Spectrum internet"></div>
<div><label>Vendor</label><select name="vendor_id">
  <option value="0">&mdash; pick vendor &mdash;</option>
  <?php foreach ($vendors as $v) { ?>
  <option value="<?php echo (int)$v['vendor_id']; ?>"<?php echo (int)$f['vendor_id'] === (int)$v['vendor_id'] ? ' selected' : ''; ?>><?php echo jns_rb_e($v['name']); ?></option>
  <?php } ?></select></div>
<div><label>Or new vendor name</label><input type="text" name="new_vendor_name" maxlength="150" size="22" placeholder="Spectrum"></div>
<div><label>Category</label><input type="text" name="category" list="jns-rb-cats" maxlength="100" size="18"
  value="<?php echo jns_rb_e($f['category']); ?>" placeholder="Utilities">
<datalist id="jns-rb-cats"><?php foreach ($categories as $c) { ?><option value="<?php echo jns_rb_e($c); ?>"><?php } ?></datalist></div>
<div><label>Amount type</label><select name="amount_type">
  <option value="fixed"<?php echo $f['amount_type'] === 'fixed' ? ' selected' : ''; ?>>Fixed (same every time)</option>
  <option value="variable"<?php echo $f['amount_type'] === 'variable' ? ' selected' : ''; ?>>Variable (electric &mdash; estimate, fix before paying)</option>
</select></div>
<div><label>Amount / estimate $</label><input type="text" name="amount" size="10"
  value="<?php echo (int)$f['amount_cents'] ? number_format((int)$f['amount_cents'] / 100, 2, '.', '') : ''; ?>"></div>
<div><label>Frequency</label><select name="frequency">
  <?php foreach ($freqLabels as $k => $label) { ?>
  <option value="<?php echo $k; ?>"<?php echo $f['frequency'] === $k ? ' selected' : ''; ?>><?php echo $label; ?></option>
  <?php } ?></select></div>
<div><label>Day</label><input type="number" name="interval_day" min="0" max="31" size="4"
  value="<?php echo (int)$f['interval_day']; ?>">
<small>Day of month (1&ndash;31); weekly: 0=Sun&hellip;6=Sat</small></div>
<div><label>Next due date</label><input type="date" name="next_due_date" required
  value="<?php echo jns_rb_e($f['next_due_date']); ?>"></div>
<div><label>Create bill days ahead</label><input type="number" name="create_days_ahead" min="0" max="90" size="4"
  value="<?php echo (int)$f['create_days_ahead']; ?>"></div>
<div><label>Autopay</label><select name="autopay">
  <option value="1"<?php echo (int)$f['autopay'] === 1 ? ' selected' : ''; ?>>Yes &mdash; comes out automatically</option>
  <option value="0"<?php echo (int)$f['autopay'] === 0 ? ' selected' : ''; ?>>No &mdash; we pay it ourselves</option>
</select></div>
<div><label>Autopay method</label><select name="autopay_method">
  <?php foreach (['ach' => 'ACH / bank draft', 'card' => 'Card (debit)', 'check' => 'Check', 'cash' => 'Cash', 'other' => 'Other'] as $k => $label) { ?>
  <option value="<?php echo $k; ?>"<?php echo $f['autopay_method'] === $k ? ' selected' : ''; ?>><?php echo $label; ?></option>
  <?php } ?></select></div>
<div><label>Bank account</label><select name="account_id">
  <option value="0">&mdash; default &mdash;</option>
  <?php foreach ($accounts as $a) { ?>
  <option value="<?php echo (int)$a['account_id']; ?>"<?php echo (int)$f['account_id'] === (int)$a['account_id'] ? ' selected' : ''; ?>><?php echo jns_rb_e(trim($a['name'] . ' ' . $a['bank_name'])); ?></option>
  <?php } ?></select></div>
<div><label>Reference prefix</label><input type="text" name="reference_prefix" maxlength="60" size="16"
  value="<?php echo jns_rb_e($f['reference_prefix']); ?>" placeholder="SPECTRUM">
<small>Invoice becomes PREFIX-YYYYMMDD</small></div>
<div><label>Memo</label><input type="text" name="memo" maxlength="255" size="30"
  value="<?php echo jns_rb_e($f['memo']); ?>"></div>
<div><label>Active</label><select name="active">
  <option value="1"<?php echo (int)$f['active'] === 1 ? ' selected' : ''; ?>>Active</option>
  <option value="0"<?php echo (int)$f['active'] === 0 ? ' selected' : ''; ?>>Paused</option>
</select></div>
</div>
<p style="margin-top:12px"><button type="submit" class="btn btn-success"><?php echo $edit ? 'Save changes' : 'Add recurring bill'; ?></button>
<?php if ($edit) { ?><a href="<?php echo zen_href_link(FILENAME_JNS_RECURRING_BILLS); ?>">Cancel edit</a><?php } ?></p>
</form></div>

<div class="jns-rb-card"><h2>Recurring templates</h2>
<?php if (!$templates) { ?><p>None yet. Add Spectrum, electric, rent or a subscription above &mdash;
use the actual amount and due date from the bill, never a guess.</p><?php } else { ?>
<table><tr><th>Name</th><th>Vendor</th><th>Amount</th><th>Frequency</th><th>Next due</th>
<th>Creates</th><th>Autopay</th><th>Last generated</th><th>Status</th><th></th></tr>
<?php foreach ($templates as $t) { ?>
<tr class="<?php echo (int)$t['active'] ? '' : 'jns-rb-paused'; ?>">
<td><strong><?php echo jns_rb_e($t['name']); ?></strong><br><small><?php echo jns_rb_e($t['category']); ?></small></td>
<td><?php echo jns_rb_e($t['vendor_name']); ?></td>
<td class="r"><?php echo JnsRecurringBillsManager::money((int)$t['amount_cents']); ?>
<?php echo $t['amount_type'] === 'variable' ? '<br><small>estimate &mdash; variable</small>' : ''; ?></td>
<td><?php echo jns_rb_e($freqLabels[$t['frequency']] ?? $t['frequency']); ?>
<br><small>day <?php echo (int)$t['interval_day']; ?></small></td>
<td><?php echo jns_rb_e($t['next_due_date']); ?></td>
<td><?php echo (int)$t['create_days_ahead']; ?> days ahead</td>
<td><?php echo (int)$t['autopay'] ? 'Yes (' . jns_rb_e(strtoupper((string)$t['autopay_method'])) . ')' : 'No'; ?></td>
<td><?php echo $t['last_generated_due'] ? jns_rb_e($t['last_generated_due']) . ' (' . (int)$t['generated_count'] . ' bills)' : 'never'; ?></td>
<td><?php echo (int)$t['active'] ? 'Active' : 'Paused'; ?></td>
<td style="white-space:nowrap">
<a href="<?php echo zen_href_link(FILENAME_JNS_RECURRING_BILLS, 'edit=' . (int)$t['template_id']); ?>">Edit</a>
<form method="post" style="display:inline"><?php echo jns_rb_token(); ?>
<input type="hidden" name="template_id" value="<?php echo (int)$t['template_id']; ?>">
<button type="submit" name="jns_rb_action" value="<?php echo (int)$t['active'] ? 'pause' : 'resume'; ?>"><?php echo (int)$t['active'] ? 'Pause' : 'Resume'; ?></button></form>
<form method="post" style="display:inline" onsubmit="return confirm('Delete this recurring template? Bills already generated stay in Zen Books.');"><?php echo jns_rb_token(); ?>
<input type="hidden" name="template_id" value="<?php echo (int)$t['template_id']; ?>">
<button type="submit" name="jns_rb_action" value="delete">Delete</button></form>
</td></tr>
<?php } ?></table><?php } ?></div>

<div class="jns-rb-card"><h2>Recently generated bills</h2>
<?php if (!$runs) { ?><p>None generated yet.</p><?php } else { ?>
<table><tr><th>Vendor</th><th>Template</th><th>Invoice</th><th>Due</th><th class="r">Amount</th><th>Bill status</th><th>Generated</th></tr>
<?php foreach ($runs as $r) { ?>
<tr class="<?php echo (int)$r['needs_review'] && $r['bill_status'] === 'open' ? 'jns-rb-warn' : ''; ?>">
<td><?php echo jns_rb_e($r['vendor_name']); ?></td>
<td><span class="jns-rb-badge">Recurring</span> <?php echo jns_rb_e($r['template_name']); ?></td>
<td><?php echo jns_rb_e($r['invoice_number']); ?></td>
<td><?php echo jns_rb_e($r['due_date']); ?></td>
<td class="r"><?php echo JnsRecurringBillsManager::money((int)$r['amount_cents']); ?>
<?php echo (int)$r['needs_review'] ? '<br><small>enter actual amount</small>' : ''; ?></td>
<td><?php echo jns_rb_e($r['bill_status']); ?></td>
<td><small><?php echo jns_rb_e($r['generated_at']); ?> by <?php echo jns_rb_e($r['generated_by']); ?></small></td></tr>
<?php } ?></table><?php } ?>
<p><small>Variable bills (electric) are created at the estimate and flagged. Open the bill in Zen Books,
correct it to the actual amount, then record payment when autopay hits. If a generated bill is wrong,
fix or void it in Zen Books &mdash; generation will not recreate that due date.</small></p></div>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body></html>
