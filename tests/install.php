<?php
// Exercise Zen Cart installer helpers and capture the SQL for an isolated test DB.
if (PHP_SAPI !== 'cli') exit;
const TABLE_PLUGIN_CONTROL='s_plugin_control';
const DB_PREFIX='s_', TABLE_CONFIGURATION='s_configuration', IS_ADMIN_FLAG=true;
class zcObserverLogEventListener { public static function isSensitiveFieldName($name) {return false;} }
class queryFactoryResult { public bool $EOF=true; }
class queryFactory {
    public bool $dieOnErrors=true;
    public int $error_number=0;
    public function prepare_input($s) { return addslashes($s); }
    public function Execute($sql,...$args) {
        echo preg_replace('/\s+/', ' ', $sql) . ";\n";
        return new queryFactoryResult();
    }
    public function perform($table,$rows,...$args) {
        $values=[];
        foreach ($rows as $r) {
            $values[]=$r['fieldName']."='".addslashes($r['value'])."'";
        }
        $this->Execute("INSERT INTO $table SET ".implode(',',$values));
    }
    public function insert_ID(){return 1;}
}
function zen_record_admin_activity(...$args){}
function zen_deregister_admin_pages($pages){echo "DELETE FROM pages WHERE page_key='toolsPwSah';\n";}
function zen_register_admin_page($key,$label,$file,$params,$menu,$vis,$order){
    echo "INSERT INTO pages VALUES ('$key','$label','$file','$menu');\n";
}
$dir=$argv[1].'/includes/classes/PluginSupport/';
foreach (['ScriptedInstallHelpers','PluginErrorContainer','ScriptedInstaller'] as $name) require $dir.$name.'.php';
require dirname(__DIR__).'/files/zc_plugins/ShippingAddressHelper/v1.0.5/Installer/ScriptedInstaller.php';
$i=new ScriptedInstaller(new queryFactory(),new Zencart\PluginSupport\PluginErrorContainer());
echo "USE sah_test;\n";
echo "CREATE TEMPORARY TABLE pages(page_key varchar(64) PRIMARY KEY, label text, file text, menu text);\n";
echo "CREATE TEMPORARY TABLE s_plugin_control(unique_key varchar(64),zc_contrib_id int); CREATE TEMPORARY TABLE s_admin_pages_to_profiles(page_key varchar(64));\n";
echo "CREATE TEMPORARY TABLE s_configuration(configuration_key varchar(64) PRIMARY KEY, configuration_title text, configuration_value text, configuration_description text, configuration_group_id int, sort_order int, set_function text, date_added text);\n";
echo "INSERT INTO s_plugin_control VALUES ('ShippingAddressHelper',0); INSERT INTO s_admin_pages_to_profiles VALUES ('toolsPwSah'),('other');\n";
if (!$i->doInstall()) throw new Exception('Install failed');
echo "INSERT INTO s_pw_sah(item,payload) VALUES ('settings','{}') ON DUPLICATE KEY UPDATE payload=VALUES(payload);\n";
echo "INSERT IGNORE INTO s_pw_sah(item,payload) VALUES ('check202612','');\n";
echo "UPDATE s_pw_sah SET hits=hits+1 WHERE item='check202612' AND hits<1;\n";
echo "UPDATE s_pw_sah SET hits=hits+1 WHERE item='check202612' AND hits<1;\n";
echo "CREATE TEMPORARY TABLE checks (n int CHECK(n=1));\n";
echo "INSERT INTO checks SELECT COUNT(*) FROM pages WHERE menu='tools';\n";
echo "INSERT INTO checks SELECT COUNT(*) FROM s_configuration WHERE configuration_key='PW_SAH_VERSION';\n";
echo "INSERT INTO checks SELECT hits FROM s_pw_sah WHERE item='check202612';\n";
echo "INSERT INTO checks SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='sah_test' AND table_name='s_pw_sah' AND table_collation='utf8mb4_unicode_ci';\n";
echo "UPDATE s_configuration SET configuration_value='1.0.0' WHERE configuration_key='PW_SAH_VERSION';\n";
echo "UPDATE s_pw_sah SET payload='saved-config' WHERE item='settings';\n";
$upgrade=new ReflectionMethod($i,'executeUpgrade');
if (PHP_VERSION_ID < 80100) $upgrade->setAccessible(true);
if (!$upgrade->invoke($i,'v1.0.0')) throw new Exception('Upgrade failed');
echo "INSERT INTO checks SELECT COUNT(*) FROM s_configuration WHERE configuration_key='PW_SAH_VERSION' AND configuration_value='1.0.5';\n";
echo "INSERT INTO checks SELECT COUNT(*) FROM s_pw_sah WHERE item='settings' AND payload='saved-config';\n";
echo "INSERT INTO checks SELECT hits FROM s_pw_sah WHERE item='check202612';\n";
$m=new ReflectionMethod($i,'executeUninstall');
if (PHP_VERSION_ID < 80100) $m->setAccessible(true);
if (!$m->invoke($i)) throw new Exception('Uninstall failed');
echo "INSERT INTO checks SELECT COUNT(*) FROM s_admin_pages_to_profiles WHERE page_key='other'; INSERT INTO checks SELECT COUNT(*) FROM s_admin_pages_to_profiles; INSERT INTO checks SELECT COUNT(*) FROM s_plugin_control WHERE zc_contrib_id=3094;\n";
foreach (['pages','s_configuration'] as $t) echo "INSERT INTO checks SELECT COUNT(*)+1 FROM $t;\n";
echo "INSERT INTO checks SELECT COUNT(*)+1 FROM information_schema.tables WHERE table_schema='sah_test' AND table_name='s_pw_sah';\n";
echo "DROP TEMPORARY TABLE checks,pages,s_configuration;\n";
