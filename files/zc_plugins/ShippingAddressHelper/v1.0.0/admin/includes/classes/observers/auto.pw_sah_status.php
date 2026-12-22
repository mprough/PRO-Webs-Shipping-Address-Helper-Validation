<?php
defined('IS_ADMIN_FLAG') || exit;
class zcObserverPwSahStatus extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_ADMIN_ORDERS_ADDRESS_FOOTERS']);
    }

    protected function updateNotifyAdminOrdersAddressFooters(&$order, $event, $type, &$footer)
    {
        global $oID;
        if ($type === 'delivery' && !empty($oID)) {
            require_once dirname(__DIR__, 4) . '/Helper.php';
            $status = (new PwSah())->read('order' . (int)$oID);
            if ($status !== '') {
                if (!is_array($footer)) {
                    $footer = $footer === '' ? [] : ['Other'=>$footer];
                }
                $footer['Shipping check'] = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
            }
        }
    }
}
