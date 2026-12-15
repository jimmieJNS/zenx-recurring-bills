# zenX Recurring Bills for Zen Books (v1.0.0)

Recurring bill templates (utilities, rent, insurance, subscriptions) that generate ordinary open Zen Books bills ahead of their due date: fixed or variable/estimated amounts, weekly to yearly, autopay method noted, idempotent generation on admin page load or by button, pause/edit/delete, audit log. It never moves money or records a payment. Requires the Zen Books plugin (its `jns_checks_*` vendor/bill tables); without Zen Books the page lists templates but cannot save or generate bills.

Requirements: Zen Cart 2.2.0–2.2.2, PHP 8.x. Encapsulated plugin — no core files are edited.

## Install

1. Back up your store files and database.
2. Unzip the package and copy the `JnsRecurringBills` folder into your store so the plugin files sit at exactly `zc_plugins/JnsRecurringBills/v1.0.0/` (i.e. `zc_plugins/JnsRecurringBills/v1.0.0/manifest.php` must exist). Do not copy the `admin/` or `catalog/` folders into your store root — encapsulated plugins load from `zc_plugins/` only.
3. In Zen Cart admin go to **Modules > Plugin Manager**, find **zenX Recurring Bills for Zen Books** (v1.0.0), and click **Install**, then make sure it shows as enabled/installed.
4. Grant the plugin's admin page (if any) to other admin profiles under Admin Access if needed; the superuser profile is granted automatically.

## Configure

Tools > Recurring Bills. No configuration keys. Generation runs automatically on admin page loads (observer) and from the Generate button; one bill per template + due date.

## Upgrade

1. Back up files and database.
2. Copy the new version folder alongside the old one (`zc_plugins/JnsRecurringBills/<new-version>/`), then in **Modules > Plugin Manager** install/upgrade to the new version. Do not uninstall first — uninstalling removes settings (see below).
3. After Plugin Manager shows the new version installed, the old version folder may be deleted.
4. Reinstalling this same version (v1.0.0): replace the files in `zc_plugins/JnsRecurringBills/v1.0.0/` and re-run Install in Plugin Manager if prompted; existing data and settings are preserved (installers are idempotent and never overwrite existing configuration values).

## Uninstall

In **Modules > Plugin Manager**, click **Uninstall** for zenX Recurring Bills for Zen Books, then optionally delete the `zc_plugins/JnsRecurringBills/v1.0.0/` folder. No core files were edited, so nothing else needs reverting.

### Data retained on uninstall

`<DB_PREFIX>jns_recurring_bills` and `<DB_PREFIX>jns_recurring_bill_runs` (templates and generation history), plus every bill/vendor/audit row already created in Zen Books (`jns_checks_bills`, `jns_checks_bill_lines`, `jns_checks_vendors`, `jns_checks_audit`). Only the admin page registration is removed.

## Purge (delete retained data permanently)

Only do this after uninstalling, with a fresh database backup. In the SQL below replace `<DB_PREFIX>` with your store's table prefix from `includes/configure.php` (`DB_PREFIX`, often empty — then just remove the placeholder).

```sql
DROP TABLE IF EXISTS `<DB_PREFIX>jns_recurring_bill_runs`;
DROP TABLE IF EXISTS `<DB_PREFIX>jns_recurring_bills`;
-- Generated Zen Books bills are ordinary bills: delete them in Zen Books if unwanted; do not drop jns_checks_* tables.
```

Also remove any leftover admin-page rows if present: `DELETE FROM `<DB_PREFIX>admin_pages` WHERE page_key LIKE 'toolsJns%';` — only for this plugin's page key, and only if you are sure no other zenX plugin uses it.

## External services

None. No external service, API, or network call.

## Notes

All table names honor `DB_PREFIX`, including the Zen Books tables it reads/writes. Zen Books absence is guarded (no fatal errors).

## License

GPL-2.0 — see LICENSE.
