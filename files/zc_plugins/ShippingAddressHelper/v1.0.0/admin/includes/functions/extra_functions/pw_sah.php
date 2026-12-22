<?php
if (!defined('IS_ADMIN_FLAG') || !IS_ADMIN_FLAG) {
    return;
}
defined('BOX_TOOLS_PW_SAH') || define('BOX_TOOLS_PW_SAH', 'Shipping Address Helper & Validation');
defined('FILENAME_PW_SAH') || define('FILENAME_PW_SAH', 'pw_sah');
if (defined('PW_SAH_VERSION') && function_exists('zen_page_key_exists') && !zen_page_key_exists('toolsPwSah')) {
    zen_register_admin_page('toolsPwSah', 'BOX_TOOLS_PW_SAH', 'FILENAME_PW_SAH', '', 'tools', 'Y', 95);
}
