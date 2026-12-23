<?php
defined('IS_ADMIN_FLAG') || exit;
class zcObserverPwSahStatus extends base
{
    public function __construct()
    {
        if (!defined('BOX_TOOLS_PW_SAH')) {
            define('BOX_TOOLS_PW_SAH', 'Shipping Address Helper & Validation');
        }
        $this->attach($this, ['NOTIFIER_ADMIN_ZEN_REMOVE_ORDER', 'NOTIFY_ADMIN_ORDERS_ADDRESS_FOOTERS']);
    }

    protected function updateNotifierAdminZenRemoveOrder(&$caller, $event, $params, &$id)
    {
        global $db;
        if (defined('PW_SAH_VERSION') && (int)$id > 0) {
            $db->Execute("DELETE FROM " . DB_PREFIX . "pw_sah WHERE item='order" . (int)$id . "'");
        }
    }

    protected function updateNotifyAdminOrdersAddressFooters(&$caller, $event, $type, &$footer, &$delivery)
    {
        global $oID;
        if ($type !== 'delivery' || empty($oID) || empty($delivery['street_address'])) {
            return;
        }
        require_once dirname(__DIR__, 4) . '/Helper.php';
        $api = new PwSah();
        $id = (int)$oID;
        if (!is_array($footer)) {
            $footer = empty($footer) ? [] : ['Other'=>$footer];
        }
        $status = $api->read('order' . $id);
        if ($status !== '') {
            $footer['At checkout'] = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
        }
        $address = PwSah::postal($delivery);
        if (!$api->cfg['key'] || !$address['regionCode'] ||
            !in_array($address['regionCode'], explode(',', $api->cfg['countries']), true)) {
            $footer['Shipping check'] = 'Unavailable. Check the saved Google key and enabled countries.';
            return;
        }

        // Use the order loaded by Zen Cart, never an address supplied by the browser.
        $result = '';
        $previous = $_SESSION['pw_sah_order_checks'][$id] ?? '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $previous !== ''
            && is_string($_POST['pw_sah_order_check'] ?? null) && hash_equals($previous, $_POST['pw_sah_order_check'])
            && !empty($_SESSION['securityToken']) && is_string($_POST['securityToken'] ?? null)
            && hash_equals($_SESSION['securityToken'], $_POST['securityToken'])) {
            unset($_SESSION['pw_sah_order_checks'][$id]);
            $response = $api->check($address);
            $result = $response ? $this->describe($response, $address, (bool)$api->cfg['po'])
                : '<strong>Unable to verify.</strong> Check the connection or monthly limit in Shipping Address Helper.';
        }
        $tokens = $_SESSION['pw_sah_order_checks'] ?? [];
        if (!isset($tokens[$id])) {
            $tokens[$id] = bin2hex(random_bytes(20));
            $_SESSION['pw_sah_order_checks'] = array_slice($tokens, -20, null, true);
        }
        $footer['Shipping check'] = $result .
            zen_draw_form('pwSahCheck', FILENAME_ORDERS, 'action=edit&oID=' . $id . '#addressDelivery', 'post', 'class="noprint"') .
            '<button type="submit" name="pw_sah_order_check" value="' . $tokens[$id] .
            '" class="btn btn-primary btn-sm">Check shipping address</button></form>';
    }

    private function describe(array $result, array $address, bool $blockBoxes): string
    {
        $usps = $result['uspsData'] ?? [];
        $dpv = $usps['dpvConfirmation'] ?? '';
        $action = PwSah::decide($result, true);
        $warnings = [];
        if ($blockBoxes && (PwSah::box($address) || !empty($result['metadata']['poBox']))) {
            $warnings[] = 'Store policy blocks PO boxes.';
        }
        if (($usps['dpvVacant'] ?? '') === 'Y') {
            $warnings[] = 'USPS flags this address as vacant.';
        }
        if (($usps['dpvNoStat'] ?? '') === 'Y') {
            $warnings[] = 'USPS flags this address as not receiving delivery.';
        }
        if ($dpv === 'N' || $action === 'fix') {
            $warnings[] = 'Address unconfirmed. Verify it with the customer.';
        }
        if ($dpv === 'D' || $action === 'unit') {
            $warnings[] = 'Check for a missing apartment or suite number.';
        }
        if ($dpv === 'S') {
            $warnings[] = 'USPS could not confirm the apartment or suite number.';
        }
        if ($action === 'confirm' || !empty($result['verdict']['hasUnconfirmedComponents'])
            || !empty($result['verdict']['hasReplacedComponents'])) {
            $warnings[] = 'Confirm the suggested changes with the customer.';
        }
        if ($warnings) {
            $html = '<strong>Review before shipping.</strong> ' . implode(' ', $warnings);
        } elseif ($dpv === 'Y') {
            $html = '<strong>USPS delivery point confirmed.</strong>';
        } else {
            $html = '<strong>Google accepted the address.</strong> No USPS delivery point confirmation returned.';
        }
        $formatted = $result['address']['formattedAddress'] ?? '';
        if (is_string($formatted) && $formatted !== '') {
            $html .= '<br>Google result: ' . htmlspecialchars($formatted, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        return $html . '<br><small translate="no">Google Maps</small><br>';
    }
}
