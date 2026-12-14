<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/admin/includes/classes/JnsRecurringBillsManager.php';
        JnsRecurringBillsManager::ensureSchema();
        zen_deregister_admin_pages(['toolsJnsRecurringBills']);
        zen_register_admin_page('toolsJnsRecurringBills', 'BOX_TOOLS_JNS_RECURRING_BILLS',
            'FILENAME_JNS_RECURRING_BILLS', '', 'tools', 'Y', 28);
        // Superuser profile by default; grant other profiles in Admin Access if wanted.
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'toolsJnsRecurringBills')");
        parent::executeInstall();
    }

    protected function executeUninstall()
    {
        // Keep templates, generated bills and audit history on uninstall.
        zen_deregister_admin_pages(['toolsJnsRecurringBills']);
        parent::executeUninstall();
    }
}
