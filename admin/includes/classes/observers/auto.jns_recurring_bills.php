<?php
/**
 * zenX Recurring Bills observer.
 *
 * On every admin page load (footer), generates any due recurring bills
 * into Zen Books (idempotent, no money movement). On the Zen Books page
 * it adds a "Recurring Bills" tab link and badges generated bills.
 * No core files are modified.
 *
 * @license GNU General Public License v2.0
 */
class zcObserverJnsRecurringBills extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_ADMIN_FOOTER_END']);
    }

    public function updateNotifyAdminFooterEnd(&$callingClass, $notifier)
    {
        if (empty($_SESSION['admin_id'])) {
            return;
        }
        $file = dirname(__DIR__) . '/JnsRecurringBillsManager.php';
        if (!file_exists($file)) {
            return;
        }
        require_once $file;
        try {
            if (JnsRecurringBillsManager::schemaReady()) {
                JnsRecurringBillsManager::generateDue('auto');
            }
        } catch (Throwable $e) {
            // Never break an admin page over recurring-bill generation.
            return;
        }
        $cmd = (string)($_GET['cmd'] ?? '');
        if ($cmd !== 'jns_checks' || !defined('FILENAME_JNS_RECURRING_BILLS')) {
            return;
        }
        $url = zen_href_link(FILENAME_JNS_RECURRING_BILLS);
        echo '<script>(function(){'
            . 'var tabs=document.querySelector(".zb-tabs");'
            . 'if(tabs&&!tabs.querySelector("[data-jns-rb]")){'
            . 'var a=document.createElement("a");a.href=' . json_encode($url) . ';'
            . 'a.textContent="Recurring Bills";a.setAttribute("data-jns-rb","1");tabs.appendChild(a);}'
            . 'document.querySelectorAll("td").forEach(function(td){'
            . 'if(td.textContent.indexOf("[Recurring]")===0&&!td.querySelector("[data-jns-rb-badge]")){'
            . 'var s=document.createElement("span");s.setAttribute("data-jns-rb-badge","1");'
            . 's.textContent="Recurring ";s.style.cssText="background:#17365d;color:#fff;border-radius:999px;padding:1px 8px;font-size:11px;margin-right:4px";'
            . 'td.insertBefore(s,td.firstChild);}});'
            . '})();</script>';
    }
}
