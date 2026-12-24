<?php
defined('IS_ADMIN_FLAG') || exit;
header('Cache-Control: private, no-store');
header('Content-Type: text/html; charset=UTF-8');
$escape = static fn($v)=>htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$render = static function ($address) use ($escape) {
    $a = PwSah::postal($address);
    return implode('<br>', array_map($escape, array_merge($a['addressLines'], [
        trim($a['locality'] . ' ' . $a['administrativeArea'] . ' ' . $a['postalCode']), $a['regionCode'],
    ])));
};
$prompt = [
    'unit'=>PwSah::text('is_there_an_apartment_suite_or_unit_number'),
    'fix'=>PwSah::text('we_could_not_verify_this_address_please_check'),
    'box'=>PwSah::text('this_store_requires_a_street_address_for_delivery'),
    'offline'=>PwSah::text('address_verification_is_temporarily_unavailable_please_retry_or'),
    'confirm'=>PwSah::text('please_check_your_shipping_address_before_continuing'),
];
?>
<!doctype html>
<html lang="<?= $escape($_SESSION['languages_code'] ?? 'en') ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= PwSah::text('check_shipping_address') ?> | <?= $escape(STORE_NAME) ?></title>
<style>
body{background:#f1f5f8;color:#18344d;font:17px/1.5 system-ui;margin:0}
main{max-width:760px;margin:6vh auto;padding:24px}
h1{font-size:clamp(25px,4vw,34px);line-height:1.2}
section{display:flex;flex-wrap:wrap;gap:16px;margin:24px 0}
article{flex:1 1 245px;border:1px solid #b6c8d6;border-radius:12px;padding:20px;background:white;display:flex;flex-direction:column;overflow-wrap:anywhere}
article p{flex:1}
button,a{font:inherit;cursor:pointer;color:#154e73}
button{border:1px solid #175884;background:white;padding:12px;border-radius:7px}
form>button{margin:0 12px 12px 0}
.primary{background:#125880;color:white}
small{font:500 14px Arial;color:#454545;display:block;margin:12px 0}
</style></head><body><main>
<strong><?= $escape(STORE_NAME) ?></strong>
<h1><?= PwSah::text('check_your_shipping_address') ?></h1>
<p><?= $prompt[$s['action']] ?></p>
<?php foreach ($s['warnings'] ?? [] as $warning): ?>
<p role="alert"><strong><?= PwSah::text($warning) ?></strong></p>
<?php endforeach ?>
<form method="post" action="<?= zen_href_link($back, '', 'SSL') ?>">
<input type="hidden" name="securityToken" value="<?= $escape($_SESSION['securityToken']) ?>">
<input type="hidden" name="sah_token" value="<?= $escape($s['token']) ?>">
<section><article><strong><?= PwSah::text('your_shipping_address') ?></strong>
<p><?= $render($d) ?></p>
<?php if ($canKeep): ?><button name="sah_choice" value="original"><?= PwSah::text('use_original_address') ?></button><?php endif ?>
</article>
<?php if (!empty($s['suggestion'])): ?>
<article><strong><?= PwSah::text('suggested_shipping_address') ?></strong>
<p><?= $render(array_replace($d, $s['suggestion'])) ?></p>
<small translate="no">Google Maps</small>
<button class="primary" name="sah_choice" value="suggested"><?= PwSah::text('use_suggested_address') ?></button></article>
<?php endif ?>
</section>
<?php if ($s['action'] === 'offline'): ?><button class="primary" name="sah_choice" value="retry"><?= PwSah::text('try_again') ?></button><?php endif ?>
<button name="sah_choice" value="edit"><?= PwSah::text('edit_shipping_address') ?></button>
<p><?= PwSah::text('any_correction_applies_to_this_order_only_your') ?></p>
<a href="<?= zen_href_link('shopping_cart', '', 'SSL') ?>"><?= PwSah::text('return_to_cart') ?></a>
</form></main></body></html>
