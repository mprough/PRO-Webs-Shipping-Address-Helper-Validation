<?php
require 'includes/application_top.php';
require_once dirname(__DIR__) . '/Helper.php';
$helper = new PwSah();
$c = $helper->cfg;
$flags = [
    'enabled'=>'Validate shipping addresses',
    'override'=>'Allow customers to keep an unverified address',
    'units'=>'Prompt for missing apartments or suites',
    'zip4'=>'Include ZIP+4 in US suggestions',
    'cass'=>'Request USPS CASS processing for US and Puerto Rico',
    'po'=>'Block PO boxes even when overrides are allowed',
    'open'=>'Allow checkout on API failure or quota exhaustion',
    'opc'=>'Check One Page Checkout shipping addresses',
    'debug'=>'Log HTTP and cURL status codes only',
    'autocomplete'=>'Enable shipping suggestions (requires Places API New)',
];
$accountFlags = [
    'account_autocomplete'=>'Enable autocomplete during account creation',
    'account_validation'=>'Enable address validation during account creation',
];
$numbers = [
    'limit'=>['Monthly validation attempts',0,1000000],
    'timeout'=>['Timeout in seconds',2,12],
    'places_limit'=>['Monthly suggestion requests',0,1000000],
    'minimum'=>['Characters before suggestions',3,12],
];
$esc = static fn($v)=>htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_SESSION['securityToken']) || !is_string($_POST['securityToken'] ?? null)
        || !hash_equals($_SESSION['securityToken'], $_POST['securityToken'])) {
        exit('Invalid form token');
    }
    if (array_filter($_POST, 'is_array')) {
        exit('Invalid settings input');
    }
    if (isset($_POST['test'])) {
        $result = $helper->check(['regionCode'=>'US','addressLines'=>['1600 Amphitheatre Parkway'],
            'locality'=>'Mountain View','administrativeArea'=>'CA','postalCode'=>'94043']);
        $message = $result ? 'Google returned a validation verdict.' : $helper->error;
    } else {
        $key = trim((string)($_POST['key'] ?? ''));
        $countries = strtoupper(preg_replace('/\s+/', '', (string)($_POST['countries'] ?? '')));
        if (!preg_match('/^[A-Z]{2}(,[A-Z]{2})*$/D', $countries) || ($key !== '' && !preg_match('/^[A-Za-z0-9_-]{15,180}$/D', $key))) {
            $message = 'Check the API key and country codes. Changes were not saved.';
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
<h1>Shipping Address Helper &amp; Validation</h1>
<p>PRO-Webs, Inc. &nbsp; / &nbsp; Free plugin &nbsp; / &nbsp; v1.0.2</p>
<?php if ($message || isset($_GET['saved'])): ?>
<div class="alert alert-info"><?= $esc($message ?: 'Settings saved.') ?></div>
<?php endif ?>
<section class="usage grid">
<strong><?= date('F Y') ?> attempts</strong>
<span>Validation &nbsp; <?= $helper->count('check') ?> / <?= (int)$c['limit'] ?></span>
<span>Places &nbsp; <?= $helper->count('places') ?> / <?= (int)$c['places_limit'] ?></span>
</section>
<?= zen_draw_form('pw_sah', 'pw_sah') ?>
<section>
<h2>Google connection</h2>
<p>Enable <a target="_blank" rel="noopener" href="https://developers.google.com/maps/documentation/address-validation">Address Validation API</a> and restrict the key to your server IP and selected APIs. Update your privacy notice before enabling.</p>
<label>Server API key <?= $c['key'] ? '(saved, leave blank to keep)' : '(required)' ?>
<input class="form-control" type="password" name="key" autocomplete="new-password"></label>
<label><input type="checkbox" name="forget"> Remove saved key and turn off Google requests</label>
</section>
<section>
<h2>Shipping rules</h2>
<label>Country codes, separated by commas<input class="form-control" required name="countries" value="<?= $esc($c['countries']) ?>"></label>
<div class="grid">
<?php foreach ($flags as $k=>$label): ?>
<label><input type="checkbox" name="<?= $k ?>" <?= $c[$k] ? 'checked' : '' ?>> <?= $label ?></label>
<?php endforeach ?>
</div>
<p>Clear the override option to require a verified or corrected address. Failure handling is independent. PO box restrictions apply when validation is enabled.</p>
</section>
<section>
<h2>Create Account</h2>
<p>These independent options apply only to the standalone registration form. Both start off.</p>
<div class="grid">
<?php foreach ($accountFlags as $k=>$label): ?>
<label><input type="checkbox" name="<?= $k ?>" <?= $c[$k] ? 'checked' : '' ?>> <?= $label ?></label>
<?php endforeach ?>
</div>
<p>Autocomplete uses Places API (New). Validation checks the primary address before registration.
A correction is saved only when selected. Country codes, override, missing unit, ZIP+4, CASS, outage and request limit settings are shared with checkout. PO box blocking applies only to shipping.</p>
</section>
<section><h2>Request limits</h2>
<div class="grid">
<?php foreach ($numbers as $k=>[$label,$low,$high]): ?>
<label><?= $label ?><input class="form-control" type="number" required name="<?= $k ?>" min="<?= $low ?>" max="<?= $high ?>" value="<?= (int)$c[$k] ?>"></label>
<?php endforeach ?>
</div>
<p>Zero stops requests for that service. Limits are per store. Set project quotas in Google Cloud too.</p>
</section>
<button class="btn btn-primary btn-lg">Save settings</button>
<button class="btn btn-default" name="test" value="1">Test saved key</button> Uses one validation attempt.
</form>
<footer>
<a href="https://pro-webs.net/" target="_blank" rel="noopener"><img alt="PRO-Webs" width="192" src="data:image/webp;base64,<?= base64_encode(file_get_contents(__DIR__ . '/includes/pro-webs.webp')) ?>"></a>
<a class="btn btn-success btn-lg" href="https://pro-webs.net/zen-cart-support-helpdesk.php" target="_blank" rel="noopener">PRO-Webs helpdesk</a>
</footer>
</main>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body></html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
