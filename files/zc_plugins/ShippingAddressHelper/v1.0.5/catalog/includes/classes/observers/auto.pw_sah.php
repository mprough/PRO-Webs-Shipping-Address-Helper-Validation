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
        // Zen Cart 2.1.x does not define IS_AJAX_REQUEST during observer loading.
        if ((defined('IS_AJAX_REQUEST') && IS_AJAX_REQUEST) || basename($_SERVER['SCRIPT_NAME'] ?? '') === 'ajax.php') {
            $action = $_GET['act'] ?? '';
            if ($action === 'ajaxOnePageCheckout') {
                $this->page = 'ajax';
            } elseif ($action === 'ajaxPayment' && ($_GET['method'] ?? '') === 'prepareConfirmation') {
                // Zen Cart sets the page name only after loading observers.
                $this->page = 'checkout_confirmation';
            }
        }
        if (!defined('PW_SAH_VERSION') || (!str_starts_with($this->page, 'checkout_') && !in_array($this->page, ['ajax','create_account','login'], true))) {
            return;
        }
        $this->api = new PwSah();
        if ($this->page === 'login') {
            // Zen Cart posts the embedded registration form to create_account.
            $this->attach($this, ['NOTIFY_HTML_HEAD_END', 'NOTIFY_FOOTER_END']);
            return;
        }
        if ($this->page === 'create_account') {
            $this->attach($this, ['NOTIFY_HEADER_START_CREATE_ACCOUNT', 'NOTIFY_CREATE_ACCOUNT_VALIDATION_CHECK',
                'NOTIFY_HTML_HEAD_END', 'NOTIFY_FOOTER_END', 'NOTIFY_MODULE_CREATE_ACCOUNT_ADDED_ADDRESS_BOOK_RECORD']);
            return;
        }
        $this->attach($this, ['NOTIFY_PAYPALWPP_BEFORE_DOEXPRESSCHECKOUT','NOTIFY_ORDER_CART_AFTER_ADDRESSES_SET','NOTIFY_ORDER_DURING_CREATE_ADDED_ORDER_HEADER',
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
                    $s['warnings'] = PwSah::deliveryWarnings($result);
                    if ($s['warnings'] && $s['action'] === 'accept') {
                        $s['action'] = 'confirm';
                    }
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
                && is_string($_POST['securityToken'] ?? null)
                && hash_equals($_SESSION['securityToken'], $_POST['securityToken'])) {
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
                $view = defined('DIR_WS_TEMPLATE') ? DIR_WS_TEMPLATE . 'templates/tpl_pw_sah_review.php' : '';
                require is_file($view) ? $view : dirname(__DIR__, 4) . '/review.php';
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

    // Legacy Express can re-read the saved street instead of the order-only correction.
    protected function updateNotifyPaypalwppBeforeDoexpresscheckout()
    {
        global $order, $messageStack;
        if (!$this->status || empty($_SESSION['pw_sah']['change'])) {
            return;
        }
        $payer = $_SESSION['paypal_ec_payer_info'] ?? [];
        $p = PwSah::postal($order->delivery);
        $expected = [$p['addressLines'][0] ?? '', $p['addressLines'][1] ?? '', $p['locality'],
            $p['administrativeArea'], $p['postalCode'], $p['regionCode']];
        $fields = ['ship_street_1', 'ship_street_2', 'ship_city', 'ship_state', 'ship_postal_code', 'ship_country_code'];
        foreach ($fields as $i => $field) {
            $value = (string)($payer[$field] ?? '');
            if ($i === 0 ? $value === $expected[$i] : strcasecmp(trim($value), $expected[$i]) === 0) {
                continue;
            }
            // Cancel the pending Express session without changing either address.
            unset($_SESSION['paypal_ec_temp'], $_SESSION['paypal_ec_token'], $_SESSION['paypal_ec_payer_id'],
                $_SESSION['paypal_ec_payer_info'], $_SESSION['paypal_ec_final'], $_SESSION['paypal_ec_markflow']);
            if (($_SESSION['payment'] ?? '') === 'paypalwpp') {
                unset($_SESSION['payment']);
            }
            $messageStack->add_session('shopping_cart', PwSah::text('express_retry'), 'error');
            zen_redirect(zen_href_link('shopping_cart', '', 'SSL'));
            return;
        }
    }

    protected function updateNotifyOrderDuringCreateAddedOrderHeader(&$order, $event, $data)
    {
        if ($this->status && !empty($data['orders_id'])) {
            $this->api->save('order' . (int)$data['orders_id'], $this->status);
        }
        unset($_SESSION['pw_sah'], $_SESSION['pw_sah_edit']);
    }

    protected function updateNotifyHeaderStartCreateAccount()
    {
        // Reject malformed scalar fields before the core account module reads them.
        if ($this->api->cfg['account_validation'] && ($_POST['action'] ?? '') === 'process') {
            $invalid = false;
            foreach (['password','confirmation','firstname','lastname','email_address','street_address',
                'suburb','city','postcode','state','zone_id','zone_country_id','country','telephone','pw_sah_choice'] as $name) {
                if (array_key_exists($name, $_POST) && !is_string($_POST[$name])) {
                    unset($_POST[$name]);
                    $invalid = true;
                }
            }
            if ($invalid) {
                global $messageStack;
                unset($_POST['action'], $_SESSION['pw_sah_signup']);
                $messageStack->add('create_account', PwSah::text('please_check_your_registration_details_and_submit_again'));
                return;
            }
        }
        $this->suggestions();
    }

    protected function updateNotifyModuleCreateAccountAddedAddressBookRecord()
    {
        unset($_SESSION['pw_sah_signup']);
    }

    protected function updateNotifyCreateAccountValidationCheck(&$caller, $event, $params, &$error)
    {
        global $antiSpam, $password, $confirmation;
        if (!$this->api->cfg['account_validation'] || $error || !empty($antiSpam)
            || !is_string($password) || strlen($password) < ENTRY_PASSWORD_MIN_LENGTH || $password !== $confirmation) {
            return;
        }
        $this->validateSignup($error);
    }

    protected function updateNotifyHeaderStartCheckoutShippingAddress()
    {
        $this->suggestions();
    }

    protected function updateNotifyHeaderStartCheckoutOne()
    {
        $this->suggestions();
    }

    private function validateSignup(&$error): void
    {
        // Zen Cart has already normalized these form values. Its create_account module
        // builds the customer record from them only after all observers accept the form.
        global $db, $messageStack, $country, $zone_id, $zone_name, $state, $street_address, $suburb, $city, $postcode;
        $c = $this->api->cfg;
        $id = (int)$country;
        $iso = $db->Execute("SELECT countries_iso_code_2 AS iso FROM " . TABLE_COUNTRIES .
            " WHERE countries_id=$id")->fields['iso'] ?? '';
        if (!$iso || !in_array($iso, explode(',', $c['countries']), true)) {
            return;
        }
        $d = [
            'country'=>['id'=>$id, 'iso_code_2'=>$iso], 'zone_id'=>(int)$zone_id,
            'state'=>$zone_name ?: $state, 'street_address'=>$street_address,
            'suburb'=>$suburb, 'city'=>$city, 'postcode'=>$postcode,
        ];
        $p = PwSah::postal($d);
        $hash = hash('sha256', serialize([$d, $c]));
        $review = $_SESSION['pw_sah_signup'] ?? [];
        if (($review['hash'] ?? '') !== $hash || ($review['expires'] ?? 0) < time()) {
            unset($_SESSION['pw_sah_signup']);
            // Only new lookups spend this session's budget. Cached confirmations are free.
            $now = time();
            $recent = array_filter($_SESSION['pw_sah_attempts'] ?? [], static fn($at) => $at > $now - 60);
            if (count($recent) >= 10 || !$this->api->allowRegistration()) {
                $error = true;
                $messageStack->add('create_account', PwSah::text('please_wait_one_minute_before_checking_another_address'));
                return;
            }
            $recent[] = $now;
            $_SESSION['pw_sah_attempts'] = array_values($recent);
            $result = $this->api->check($p);
            if (!$result) {
                if (!$c['open']) {
                    $error = true;
                    $messageStack->add('create_account', PwSah::text('address_verification_is_temporarily_unavailable_please_try_again'));
                }
                return;
            }
            $action = PwSah::decide($result, (bool)$c['units']);
            $warnings = PwSah::deliveryWarnings($result);
            if ($warnings && $action === 'accept') {
                $action = 'confirm';
            }
            $review = ['warnings'=>$warnings, 'hash'=>$hash, 'action'=>$action, 'expires'=>time()+600, 'token'=>bin2hex(random_bytes(20))];
            if ($action === 'confirm') {
                $change = $this->suggest($result['address']['postalAddress'] ?? [], $d);
                if ($change && (ACCOUNT_SUBURB === 'true' || $change['suburb'] === '')
                    && (ACCOUNT_STATE === 'true' || !isset($change['zone_id']))
                    && strlen($change['street_address']) >= ENTRY_STREET_ADDRESS_MIN_LENGTH
                    && strlen($change['city']) >= ENTRY_CITY_MIN_LENGTH && strlen($change['postcode']) >= ENTRY_POSTCODE_MIN_LENGTH) {
                    $review['change'] = $change;
                }
            }
            $_SESSION['pw_sah_signup'] = $review;
        }
        if ($review['action'] === 'accept') {
            return;
        }

        // Only honor a choice for this exact submission. No form credentials are cached.
        $choice = $_POST['pw_sah_choice'] ?? '';
        if ($choice === 'original-' . $review['token'] && $c['override']) {
            return;
        }
        if ($choice === 'suggested-' . $review['token'] && !empty($review['change'])) {
            $new = $review['change'];
            $street_address = $new['street_address'];
            $suburb = $new['suburb'];
            $city = $new['city'];
            $postcode = $new['postcode'];
            if (isset($new['zone_id'])) {
                $zone_id = $new['zone_id'];
                $zone_name = $state = $new['state'];
            }
            return;
        }

        $error = true;
        $format = static function (array $address): string {
            $a = PwSah::postal($address);
            $lines = array_merge($a['addressLines'], [$a['locality'], $a['administrativeArea'], $a['postalCode'], $a['regionCode']]);
            return htmlspecialchars(implode(', ', array_filter($lines, 'strlen')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $prompt = $review['action'] === 'unit' ? PwSah::text('is_there_an_apartment_suite_or_unit_number_signup')
            : PwSah::text('please_review_your_primary_address_before_creating_your');
        $html = '<strong>' . $prompt . '</strong><br>' . PwSah::text('your_address') . ' ' . $format($d);
        foreach ($review['warnings'] ?? [] as $warning) {
            $html .= '<br><strong>' . PwSah::text($warning) . '</strong>';
        }
        if (!empty($review['change'])) {
            $html .= '<br><label><input type="radio" name="pw_sah_choice" value="suggested-' . $review['token'] .
                '"> ' . PwSah::text('save_suggested_address') . ' ' . $format(array_replace($d, $review['change'])) .
                '</label> <small translate="no">Google Maps</small>';
        }
        if ($c['override']) {
            $html .= '<br><label><input type="radio" name="pw_sah_choice" value="original-' . $review['token'] .
                '"> ' . PwSah::text('keep_my_original_address') . '</label>';
        }
        $html .= (!empty($review['change']) || $c['override']) ? '<br>' . PwSah::text('choose_an_option_or_edit_your_address_below') :
            '<br>' . PwSah::text('correct_the_address_below_to_continue');
        $messageStack->add('create_account', $html . ' ' . PwSah::text('re_enter_your_password_if_needed_and_submit'));
    }

    private function suggestions(): void
    {
        if (!isset($_POST['sah_lookup'])) {
            return;
        }
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $c = $this->api->cfg;
        if (!is_string($_POST['sah_lookup'])) {
            exit('[]');
        }
        $details = isset($_POST['sah_details']);
        $term = $details ? $_POST['sah_lookup'] : trim($_POST['sah_lookup']);
        $signup = $this->page === 'create_account';
        $allowed = $signup ? $c['account_autocomplete'] :
            ($c['autocomplete'] && ($this->page !== 'checkout_one' || $c['opc']) && !empty($_SESSION['customer_id'])
                && !empty($_SESSION['cart']) && $_SESSION['cart']->count_contents());
        if (!$allowed || empty($_SESSION['securityToken']) || !is_string($_POST['securityToken'] ?? null)
            || !hash_equals($_SESSION['securityToken'], $_POST['securityToken'])
            || $term === '' || (!$details && (strlen($term) < $c['minimum'] || strlen($term) > 150))) {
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
        if ($details && !in_array($term, $_SESSION['pw_sah_choices'] ?? [], true)) {
            exit('[]');
        }
        if ($signup && !$this->api->allowRegistration(true)) {
            exit('[]');
        }
        if ($details) {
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
        if (in_array($this->page, ['checkout_shipping_address','create_account','login'], true)) {
            $this->emitShippingScript();
        }
    }

    protected function updateNotifyFooterEnd()
    {
        if ($this->page === 'checkout_one' && $this->status && !empty($_SESSION['pw_sah']['change'])) {
            global $order;
            if (!empty($order->delivery)) {
                $p = PwSah::postal($order->delivery);
                $d = $order->delivery;
                $name = trim(($d['firstname'] ?? '') . ' ' . ($d['lastname'] ?? ''));
                $lines = array_merge([$name ?: ($d['name'] ?? ''), $d['company'] ?? ''], $p['addressLines'],
                    [trim($p['locality'] . ' ' . $p['administrativeArea'] . ' ' . $p['postalCode']),
                     $d['country']['title'] ?? $p['regionCode']]);
                // OPC collapses the shipping block when it shares the billing source.
                // Show the order-only change without altering OPC's address controls.
                $address = json_encode(implode("\n", array_filter($lines, 'strlen')), JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE);
                $label = json_encode(html_entity_decode(PwSah::text('order_delivery'), ENT_QUOTES, 'UTF-8'), JSON_HEX_TAG);
                echo <<<HTML
<script>
{
    const address = $address;
    const box = document.querySelector('#address-ship .floatingBox, #address-ship .col-10');
    const same = document.getElementById('shipping_billing');
    const block = document.getElementById('checkoutOneShipto');
    if (box) {
        box.style.whiteSpace = 'pre-line';
        box.textContent = address;
    }
    if (block && same && same.checked) {
        const summary = document.createElement('p');
        summary.style.whiteSpace = 'pre-line';
        summary.textContent = $label + '\\n' + address;
        block.before(summary);
        same.addEventListener('change', () => summary.remove(), {once:true});
        document.querySelector('#opc-bill-save')?.addEventListener('click', () => summary.remove(), {once:true});
    }
}
</script>
HTML;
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
        $enabled = in_array($this->page, ['login','create_account'], true) ? $c['account_autocomplete'] :
            ($c['autocomplete'] && ($this->page === 'checkout_shipping_address' || ($c['opc'] && $this->page === 'checkout_one')));
        if ($enabled) {
            $this->shippingScriptSent = true;
            echo '<script id="pw-sah-shipping" data-registration="' . (int)($this->page === 'login') . '" data-min="' . (int)$c['minimum'] . '" data-token="' .
                htmlspecialchars($_SESSION['securityToken'], ENT_QUOTES, 'UTF-8') . '">';
            readfile(dirname(__DIR__, 4) . '/shipping.js');
            echo '</script>';
        }
    }
}
