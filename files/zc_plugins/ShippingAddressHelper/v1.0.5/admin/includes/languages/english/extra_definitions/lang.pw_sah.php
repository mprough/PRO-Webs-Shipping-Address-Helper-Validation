<?php
defined('IS_ADMIN_FLAG') || exit;
require_once dirname(__DIR__, 5) . '/Helper.php';
return ['BOX_TOOLS_PW_SAH' => defined('BOX_TOOLS_PW_SAH') ? BOX_TOOLS_PW_SAH : PwSah::text('shipping_address_helper_validation')];
