<?php
defined('IS_ADMIN_FLAG') || exit;
require_once dirname(__DIR__, 4) . '/Helper.php';

class zcObserverPwSah extends base
{
    private PwSah $api;
    private string $page;
    private bool $shippingScriptSent = false;
    private string $status = '';

    public function __construct()
    {
        global $current_page_base;
        $this->page = (string)($current_page_base ?? $_GET['main_page'] ?? '');
        if (defined('IS_AJAX_REQUEST') && IS_AJAX_REQUEST && ($_GET['act'] ?? '') === 'ajaxOnePageCheckout') {
            $this->page = 'ajax';
        }
        if (!defined('PW_SAH_VERSION') || (!str_starts_with($this->page, 'checkout_') && $this->page !== 'ajax')) {
            return;
        }
        $this->api = new PwSah();
        $this->attach($this, ['NOTIFY_ORDER_CART_AFTER_ADDRESSES_SET','NOTIFY_ORDER_DURING_CREATE_ADDED_ORDER_HEADER',
            'NOTIFY_ZEN_ADDRESS_LABEL','NOTIFY_HTML_HEAD_END','NOTIFY_FOOTER_END','NOTIFY_HEADER_START_CHECKOUT_SHIPPING_ADDRESS','NOTIFY_HEADER_START_CHECKOUT_ONE']);
    }

    protected function updateNotifyOrderCartAfterAddressesSet(&$order, $event, $params, &$taxCountry, &$taxZone)
    {
        $c = $this->api->cfg;
        $d = $order->delivery;
        $this->status = '';
        if (!$c['enabled'] || !$d || $order->content_type === 'virtual' || empty($_SESSION['customer_id'])
            || (!$c['opc'] && str_starts_with($this->page, 'checkout_one'))) {
            return;
        }
        $p = PwSah::postal($d);
        if (empty($p['addressLines']) || !$p['locality'] || !in_array($p['regionCode'], explode(',', $c['countries']), true)) {
            return;
        }
        $hash = hash('sha256', serialize([$_SESSION['customer_id'], $_SESSION['sendto'] ?? null, $p, $c]));
        $s = $_SESSION['pw_sah'] ?? [];
        $one = str_starts_with($this->page, 'checkout_one');
        $back = $one ? 'checkout_one' : 'checkout_shipping';
        $interactive = in_array($this->page, ['checkout_shipping','checkout_payment','checkout_confirmation','checkout_one','checkout_one_confirmation'], true);
        if ($this->page === 'checkout_one' && !empty($_SESSION['pw_sah_edit'])) {
            unset($_SESSION['pw_sah_edit']);
            return;
        }
        if (($s['hash'] ?? '') !== $hash) {
            if (!$interactive) {
                return;
            }
            $s = ['hash'=>$hash, 'token'=>bin2hex(random_bytes(24))];
            if ($c['po'] && PwSah::box($p)) {
                $s['action'] = 'box';
            } else {
                $result = $this->api->check($p);
                if (!$result) {
                    $s['action'] = 'offline';
                    if ($c['open']) {
                        $s['status'] = 'Unchecked (service unavailable or limit reached)';
                    }
                } else {
                    $s['action'] = PwSah::decide($result, (bool)$c['units']);
                    if ($c['po'] && (!empty($result['metadata']['poBox']) || PwSah::box($result['address']['postalAddress'] ?? $p))) {
                        $s['action'] = 'box';
                    }
                    if ($s['action'] === 'accept') {
                        $s['status'] = 'Accepted';
                    } elseif ($s['action'] === 'confirm') {
                        $s['suggestion'] = $this->suggest($result['address']['postalAddress'] ?? [], $d);
                    }
                    foreach (['residential','business','poBox'] as $kind) {
                        if (!empty($result['metadata'][$kind])) {
                            $s['kind'] = ['residential'=>'Residential','business'=>'Business','poBox'=>'PO box'][$kind];
                        }
                    }
                }
            }
            $_SESSION['pw_sah'] = $s;
        }
        if (!isset($s['status'])) {
            if (!$interactive) {
                return;
            }
            $canKeep = $c['override'] && !in_array($s['action'], ['offline','box'], true);
            $choice = '';
            if ($this->page === $back && isset($_POST['sah_token']) && is_string($_POST['sah_token'])
                && hash_equals($s['token'], $_POST['sah_token']) && !empty($_SESSION['securityToken'])
                && hash_equals($_SESSION['securityToken'], (string)($_POST['securityToken'] ?? ''))) {
                $choice = $_POST['sah_choice'] ?? '';
            }
            if ($choice === 'edit' || $choice === 'retry') {
                unset($_SESSION['pw_sah']);
                if ($one && $choice === 'edit') {
                    $_SESSION['pw_sah_edit'] = true;
                }
                zen_redirect(zen_href_link($choice === 'edit' && !$one ? 'checkout_shipping_address' : $back, '', 'SSL'));
                return;
            }
            if ($choice === 'suggested' && !empty($s['suggestion'])) {
                $s['change'] = $s['suggestion'];
                $s['status'] = 'Customer chose suggested address';
            } elseif ($choice === 'original' && $canKeep) {
                $s['status'] = 'Override - customer kept original (' . $s['action'] . ')';
            } else {
                require dirname(__DIR__, 4) . '/review.php';
                exit;
            }
            unset($s['suggestion'], $s['token'], $_SESSION['shipping'], $_SESSION['shipping_for_display']);
            $_SESSION['pw_sah'] = $s;
            zen_redirect(zen_href_link($back, '', 'SSL'));
            return;
        }
        $this->status = $s['status'] . (isset($s['kind']) ? ' / ' . $s['kind'] : '');
        if (isset($s['change'])) {
            $order->delivery = array_replace($d, $s['change']);
            if (STORE_PRODUCT_TAX_BASIS === 'Shipping' || (STORE_PRODUCT_TAX_BASIS === 'Store'
                && ($order->billing['zone_id'] ?? null) != STORE_ZONE)) {
                $taxCountry = $d['country']['id'];
                $taxZone = $order->delivery['zone_id'];
            }
        }
    }

    protected function updateNotifyZenAddressLabel(&$caller, $event, $params, &$customer, &$address, &$fields)
    {
        if ($this->page === 'checkout_shipping' && $this->status && !empty($_SESSION['pw_sah']['change'])
            && $customer == $_SESSION['customer_id'] && $address == $_SESSION['sendto']) {
            $fields = array_replace($fields, $_SESSION['pw_sah']['change']);
        }
    }

    private function suggest(array $q, array $d): array
    {
        global $db;
        $p = PwSah::postal($d);
        if (($q['regionCode'] ?? '') !== $p['regionCode'] || empty($q['addressLines'][0])
            || count($q['addressLines']) > 2 || empty($q['locality']) || (!empty($p['postalCode']) && empty($q['postalCode']))) {
            return [];
        }
        $zip = $q['postalCode'] ?? '';
        if (!$this->api->cfg['zip4'] && $p['regionCode'] === 'US') {
            $zip = explode('-', $zip)[0];
        }
        $new = ['street_address'=>$q['addressLines'][0], 'suburb'=>$q['addressLines'][1] ?? '',
            'city'=>$q['locality'], 'postcode'=>$zip];
        // Do not silently lose a second address line.
        if (!empty($d['suburb']) && !$new['suburb'] && stripos($new['street_address'], $d['suburb']) === false) {
            return [];
        }
        $state = $q['administrativeArea'] ?? '';
        if ($state && strcasecmp($state, $p['administrativeArea']) !== 0 && strcasecmp($state, $d['state'] ?? '') !== 0) {
            $area = zen_db_input($state);
            $zone = $db->Execute("SELECT zone_id,zone_code,zone_name FROM " . TABLE_ZONES .
                " WHERE zone_country_id=" . (int)$d['country']['id'] . " AND (zone_code='$area' OR zone_name='$area') LIMIT 1");
            if ($zone->EOF) {
                return [];
            }
            $new += ['state'=>$zone->fields['zone_name'], 'state_code'=>$zone->fields['zone_code'], 'zone_id'=>(int)$zone->fields['zone_id']];
        }
        foreach ($new as $text) {
            if (preg_match('/[<>\x00-\x1F]/', (string)$text)) {
                return [];
            }
        }
        return $new;
    }

    protected function updateNotifyOrderDuringCreateAddedOrderHeader(&$order, $event, $data)
    {
        if ($this->status && !empty($data['orders_id'])) {
            $this->api->save('order' . (int)$data['orders_id'], $this->status);
        }
        unset($_SESSION['pw_sah'], $_SESSION['pw_sah_edit']);
    }

    protected function updateNotifyHeaderStartCheckoutShippingAddress()
    {
        $this->suggestions();
    }

    protected function updateNotifyHeaderStartCheckoutOne()
    {
        $this->suggestions();
    }

    private function suggestions(): void
    {
        if (!isset($_POST['sah_lookup'])) {
            return;
        }
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $c = $this->api->cfg;
        $term = trim((string)$_POST['sah_lookup']);
        if (!$c['autocomplete'] || ($this->page === 'checkout_one' && !$c['opc']) || empty($_SESSION['customer_id'])
            || empty($_SESSION['securityToken']) || !hash_equals($_SESSION['securityToken'], (string)($_POST['securityToken'] ?? ''))
            || strlen($term) < $c['minimum'] || strlen($term) > 150 || empty($_SESSION['cart']) || !$_SESSION['cart']->count_contents()) {
            exit('[]');
        }
        if (($_SESSION['sah_window'] ?? 0) < time() - 60) {
            $_SESSION['sah_window'] = time();
            $_SESSION['sah_requests'] = 0;
        }
        if (++$_SESSION['sah_requests'] > 35) {
            exit('[]');
        }
        global $db;
        $id = (int)($_POST['sah_country'] ?? 0);
        $iso = $db->Execute("SELECT countries_iso_code_2 AS iso FROM " . TABLE_COUNTRIES . " WHERE countries_id=$id")->fields['iso'] ?? '';
        if (!in_array($iso, explode(',', $c['countries']), true)) {
            exit('[]');
        }
        if (isset($_POST['sah_details'])) {
            if (!in_array($term, $_SESSION['pw_sah_choices'] ?? [], true)) {
                exit('[]');
            }
            $address = $this->api->request('details', ['id'=>$term])['postalAddress'] ?? [];
            if (($address['regionCode'] ?? '') !== $iso) {
                exit('[]');
            }
            $state = zen_db_input($address['administrativeArea'] ?? '');
            $address['zone'] = $db->Execute("SELECT zone_id FROM " . TABLE_ZONES .
                " WHERE zone_country_id=$id AND (zone_code='$state' OR zone_name='$state') LIMIT 1")->fields['zone_id'] ?? '';
            exit(json_encode($address));
        }
        $data = $this->api->request('places', ['input'=>$term, 'includedRegionCodes'=>[strtolower($iso)],
            'includedPrimaryTypes'=>['street_address','premise','subpremise']]);
        $items = [];
        foreach ($data['suggestions'] ?? [] as $entry) {
            $pred = $entry['placePrediction'] ?? [];
            if (!empty($pred['placeId']) && !empty($pred['text']['text'])) {
                $items[] = [$pred['text']['text'], $pred['placeId']];
            }
        }
        $_SESSION['pw_sah_choices'] = array_column($items, 1);
        exit(json_encode($items));
    }

    protected function updateNotifyHtmlHeadEnd()
    {
        if ($this->page === 'checkout_shipping_address') {
            $this->emitShippingScript();
        }
    }

    protected function updateNotifyFooterEnd()
    {
        if ($this->page === 'checkout_one' && $this->status && !empty($_SESSION['pw_sah']['change'])) {
            global $order;
            if (!empty($order->delivery)) {
                $p = PwSah::postal($order->delivery);
                $lines = array_merge($p['addressLines'], [$p['locality'], $p['administrativeArea'], $p['postalCode'], $p['regionCode']]);
                echo '<script>{const box=document.querySelector("#address-ship .floatingBox");if(box)box.textContent=' .
                    json_encode(implode(', ', $lines), JSON_HEX_TAG) . ';}</script>';
            }
        }
        // Keep the footer for templates without the head event and for checkout_one.
        $this->emitShippingScript();
    }

    private function emitShippingScript(): void
    {
        if ($this->shippingScriptSent) {
            return;
        }
        $c = $this->api->cfg;
        if ($c['autocomplete'] && ($this->page === 'checkout_shipping_address' || ($c['opc'] && $this->page === 'checkout_one'))) {
            $this->shippingScriptSent = true;
            echo '<script id="pw-sah-shipping" data-min="' . (int)$c['minimum'] . '" data-token="' .
                htmlspecialchars($_SESSION['securityToken'], ENT_QUOTES, 'UTF-8') . '">';
            readfile(dirname(__DIR__, 4) . '/shipping.js');
            echo '</script>';
        }
    }
}
