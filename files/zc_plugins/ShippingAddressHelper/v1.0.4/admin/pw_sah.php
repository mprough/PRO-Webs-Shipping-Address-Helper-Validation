<?php
require 'includes/application_top.php';
require_once dirname(__DIR__) . '/Helper.php';
$helper = new PwSah();
$c = $helper->cfg;
$flags = [
    'enabled'=>PwSah::text('validate_shipping_addresses'),
    'override'=>PwSah::text('allow_customers_to_keep_an_unverified_address'),
    'units'=>PwSah::text('prompt_for_missing_apartments_or_suites'),
    'zip4'=>PwSah::text('include_zip_4_in_us_suggestions'),
    'cass'=>PwSah::text('request_usps_cass_processing_for_us_and_puerto'),
    'po'=>PwSah::text('block_po_boxes_even_when_overrides_are_allowed'),
    'open'=>PwSah::text('allow_checkout_on_api_failure_or_quota_exhaustion'),
    'opc'=>PwSah::text('check_one_page_checkout_shipping_addresses'),
    'debug'=>PwSah::text('log_http_and_curl_status_codes_only'),
    'autocomplete'=>PwSah::text('enable_shipping_suggestions_requires_places_api_new'),
];
$accountFlags = [
    'account_autocomplete'=>PwSah::text('enable_autocomplete_during_account_creation'),
    'account_validation'=>PwSah::text('enable_address_validation_during_account_creation'),
];
$numbers = [
    'limit'=>[PwSah::text('monthly_validation_attempts'),0,1000000],
    'timeout'=>[PwSah::text('timeout_in_seconds'),2,12],
    'places_limit'=>[PwSah::text('monthly_suggestion_requests'),0,1000000],
    'minimum'=>[PwSah::text('characters_before_suggestions'),3,12],
];
$esc = static fn($v)=>htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_SESSION['securityToken']) || !is_string($_POST['securityToken'] ?? null)
        || !hash_equals($_SESSION['securityToken'], $_POST['securityToken'])) {
        exit(PwSah::text('token_error'));
    }
    if (array_filter($_POST, 'is_array')) {
        exit(PwSah::text('input_error'));
    }
    if (isset($_POST['test'])) {
        $result = $helper->check(['regionCode'=>'US','addressLines'=>['1600 Amphitheatre Parkway'],
            'locality'=>'Mountain View','administrativeArea'=>'CA','postalCode'=>'94043']);
        $message = $result ? PwSah::text('key_verified') : $esc($helper->error);
    } else {
        $key = trim((string)($_POST['key'] ?? ''));
        $countries = strtoupper(preg_replace('/\s+/', '', (string)($_POST['countries'] ?? '')));
        if (!preg_match('/^[A-Z]{2}(,[A-Z]{2})*$/D', $countries) || ($key !== '' && !preg_match('/^[A-Za-z0-9_-]{15,180}$/D', $key))) {
            $message = PwSah::text('invalid_settings');
        } else {
            $c['countries'] = $countries;
            $c['key'] = isset($_POST['forget']) ? '' : ($key ?: $c['key']);
            foreach ($flags + $accountFlags as $k=>$label) {
                $c[$k] = (int)isset($_POST[$k]);
            }
            foreach ($numbers as $k=>[$label,$low,$high]) {
                $c[$k] = max($low, min($high, (int)($_POST[$k] ?? 0)));
            }
            if (!$c['key']) {
                $c['enabled'] = $c['autocomplete'] = 0;
                $c['account_autocomplete'] = $c['account_validation'] = 0;
            }
            $helper->save('settings', json_encode($c));
            zen_redirect(zen_href_link('pw_sah', 'saved=1'));
        }
    }
}
?>
<!doctype html>
<html <?= HTML_PARAMS ?>><head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
#sah{max-width:980px;margin:24px auto;color:#173550;padding:0 16px}
#sah section,#sah footer{padding:21px;border:1px solid #ccdbe6;border-radius:10px;margin:14px 0}
#sah h2{font-size:19px;margin:0 0 16px}
#sah label{display:block;margin:10px 0;font-weight:500}
#sah .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:0 24px}
#sah .usage{background:#12466b;color:white;font-size:16px}
#sah footer{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px}
</style></head><body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<main id="sah">
<h1><?= PwSah::text('shipping_address_helper_validation') ?></h1>
<p>PRO-Webs, Inc. &nbsp; / &nbsp; <?= PwSah::text('free') ?> &nbsp; / &nbsp; v1.0.4</p>
<?php if ($message || isset($_GET['saved'])): ?>
<div class="alert alert-info"><?= $message !== '' ? $message : PwSah::text('saved') ?></div>
<?php endif ?>
<section class="usage grid">
<strong><?= date('Y-m') ?> <?= PwSah::text('attempts') ?></strong>
<span><?= PwSah::text('validation') ?> &nbsp; <?= $helper->count('check') ?> / <?= (int)$c['limit'] ?></span>
<span><?= PwSah::text('places') ?> &nbsp; <?= $helper->count('places') ?> / <?= (int)$c['places_limit'] ?></span>
</section>
<?= zen_draw_form('pw_sah', 'pw_sah') ?>
<section>
<h2><?= PwSah::text('google_connection') ?></h2>
<p><?= PwSah::text('enable') ?> <a target="_blank" rel="noopener" href="https://developers.google.com/maps/documentation/address-validation"><?= PwSah::text('address_validation_api') ?></a> <?= PwSah::text('and_restrict_the_key_to_your_server_ip') ?></p>
<label><?= PwSah::text('server_api_key') ?> <?= $c['key'] ? PwSah::text('saved_leave_blank_to_keep') : PwSah::text('required') ?>
<input class="form-control" type="password" name="key" autocomplete="new-password"></label>
<label><input type="checkbox" name="forget"> <?= PwSah::text('remove_saved_key_and_turn_off_google_requests') ?></label>
</section>
<section>
<h2><?= PwSah::text('shipping_rules') ?></h2>
<label><?= PwSah::text('country_codes_separated_by_commas') ?><input class="form-control" required name="countries" value="<?= $esc($c['countries']) ?>"></label>
<div class="grid">
<?php foreach ($flags as $k=>$label): ?>
<label><input type="checkbox" name="<?= $k ?>" <?= $c[$k] ? 'checked' : '' ?>> <?= $label ?></label>
<?php endforeach ?>
</div>
<p><?= PwSah::text('clear_the_override_option_to_require_a_verified') ?></p>
</section>
<section>
<h2><?= PwSah::text('create_account') ?></h2>
<p><?= PwSah::text('these_independent_options_apply_only_to_the_standalone') ?></p>
<div class="grid">
<?php foreach ($accountFlags as $k=>$label): ?>
<label><input type="checkbox" name="<?= $k ?>" <?= $c[$k] ? 'checked' : '' ?>> <?= $label ?></label>
<?php endforeach ?>
</div>
<p><?= PwSah::text('autocomplete_uses_places_api_new_validation_checks_the') ?></p>
</section>
<section><h2><?= PwSah::text('request_limits') ?></h2>
<div class="grid">
<?php foreach ($numbers as $k=>[$label,$low,$high]): ?>
<label><?= $label ?><input class="form-control" type="number" required name="<?= $k ?>" min="<?= $low ?>" max="<?= $high ?>" value="<?= (int)$c[$k] ?>"></label>
<?php endforeach ?>
</div>
<p><?= PwSah::text('zero_stops_requests_for_that_service_limits_are') ?></p>
</section>
<button class="btn btn-primary btn-lg"><?= PwSah::text('save_settings') ?></button>
<button class="btn btn-default" name="test" value="1"><?= PwSah::text('test_saved_key') ?></button> <?= PwSah::text('uses_one_validation_attempt') ?>
</form>
<footer>
<a href="https://pro-webs.net/" target="_blank" rel="noopener"><img alt="PRO-Webs" width="192" src="data:image/webp;base64,<?= base64_encode(file_get_contents(__DIR__ . '/includes/pro-webs.webp')) ?>"></a>
<a class="btn btn-success btn-lg" href="https://pro-webs.net/zen-cart-support-helpdesk.php" target="_blank" rel="noopener"><?= PwSah::text('pro_webs_helpdesk') ?></a>
</footer>
</main>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body></html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
