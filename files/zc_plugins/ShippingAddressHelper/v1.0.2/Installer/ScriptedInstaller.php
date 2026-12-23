<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        if (!$this->executeInstallerSql("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "pw_sah (
            item varchar(64) PRIMARY KEY, payload text NOT NULL, hits int unsigned NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
            return false;
        }
        $this->addConfigurationKey('PW_SAH_VERSION', [
            'configuration_title'=>'Shipping Address Helper version', 'configuration_value'=>'1.0.2',
            'configuration_description'=>'Managed by Plugin Manager', 'configuration_group_id'=>0,
            'sort_order'=>0, 'set_function'=>'zen_cfg_read_only(',
        ]);
        zen_deregister_admin_pages(['toolsPwSah']);
        zen_register_admin_page('toolsPwSah', 'BOX_TOOLS_PW_SAH', 'FILENAME_PW_SAH', '', 'tools', 'Y', 95);
        return true;
    }

    protected function executeUpgrade($oldVersion)
    {
        // Existing settings and usage rows stay in place. Missing switches default to off.
        return $this->executeInstallerSql("UPDATE " . TABLE_CONFIGURATION .
            " SET configuration_value='1.0.2' WHERE configuration_key='PW_SAH_VERSION'");
    }

    protected function executeUninstall()
    {
        zen_deregister_admin_pages(['toolsPwSah']);
        $this->executeInstallerSql("DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key='PW_SAH_VERSION'");
        return $this->executeInstallerSql("DROP TABLE IF EXISTS " . DB_PREFIX . "pw_sah");
    }
}
