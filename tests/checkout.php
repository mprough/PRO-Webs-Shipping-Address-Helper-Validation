<?php
// Run with php -n tests/checkout.php /path/to/zencart. No network or store database.
if (PHP_SAPI !== 'cli' || extension_loaded('curl')) exit("Use CLI with -n and no curl extension.\n");
error_reporting(E_ALL);
set_error_handler(static function ($level,$message) { throw new Exception($message); });
function check($value, $label) { if (!$value) throw new Exception($label); }
const IS_ADMIN_FLAG=false, DB_PREFIX='t_', PW_SAH_VERSION='1.0.4', STORE_PRODUCT_TAX_BASIS='Shipping',
    TABLE_ZONES='zones', STORE_NAME='Demo', STORE_ZONE=1;
const CURLOPT_HTTPHEADER=1, CURLOPT_RETURNTRANSFER=2, CURLOPT_CONNECTTIMEOUT=3,
    CURLOPT_TIMEOUT=4, CURLOPT_POSTFIELDS=5, CURLINFO_HTTP_CODE=6;
if (!extension_loaded('curl')) {
    function curl_errno($ch) { return 0; }
    function curl_init($url) { return $url; }
    function curl_setopt_array($ch,$opts) {}
    function curl_setopt($ch,$option,$body) { $GLOBALS['body']=json_decode($body,true); }
    function curl_exec($ch) { $GLOBALS['calls']++; return json_encode($GLOBALS['mockResponse'] ?? ['result'=>$GLOBALS['result']]); }
    function curl_getinfo($ch,$opt) { return $GLOBALS['code']; }
}
function zen_db_input($s) { return addslashes($s); }
function zen_redirect($url) { throw new RuntimeException($url); }
function zen_href_link($url,...$args) { return $url; }
class FakeDb {
    public array $cfg = ['enabled'=>1,'key'=>'demo','cass'=>1];
    public array $sql = [];
    public int $affected = 1;
    public function Execute($sql) {
        $this->sql[]=$sql;
        return (object)['fields'=>['iso'=>'US','payload'=>json_encode($this->cfg),'zone_id'=>15,'zone_name'=>'Georgia','zone_code'=>'GA'],'EOF'=>false];
    }
    public function affectedRows(){return $this->affected;}
}
$db=new FakeDb();
$dir=$argv[1].'/includes/classes/';
foreach (['traits/Singleton','EventDto','traits/ObserverManager','traits/NotifierManager','class.base'] as $file) {
    require $dir.$file.'.php';
}
$root=dirname(__DIR__).'/files/zc_plugins/ShippingAddressHelper/v1.0.4';
require $root.'/catalog/includes/classes/observers/auto.pw_sah.php';
class TestOrder extends base {
    public $content_type='physical', $delivery, $billing;
}
$current_page_base='checkout_shipping';
$obs=new zcObserverPwSah();
$o=new TestOrder();
$o->billing=$o->delivery=$original=['country'=>['id'=>223,'iso_code_2'=>'US'],'street_address'=>'123 Main',
    'city'=>'Town','postcode'=>'12345','state_code'=>'FL','state'=>'Florida','zone_id'=>10,'firstname'=>'Private'];
$_SESSION=['customer_id'=>1,'sendto'=>2,'securityToken'=>'xyz'];
$calls=0;
$code=200;
$result=['verdict'=>['possibleNextAction'=>'ACCEPT']];
$tax=10;
$country=223;
$run=function () use ($o,&$country,&$tax) {
    $o->notify('NOTIFY_ORDER_CART_AFTER_ADDRESSES_SET','',$country,$tax);
};
$o->content_type='virtual';
$run();
check($calls===0,'virtual skipped');
$o->content_type='physical';
$run();
$run();
check($calls===1 && $_SESSION['pw_sah']['status']==='Accepted','duplicate');
check($body['enableUspsCass'] && !str_contains(json_encode($body),'Private'),'minimal Google request');
check(PwSah::decide(['verdict'=>['possibleNextAction'=>'FIX']],true)==='fix','fix');
check(PwSah::decide(['verdict'=>['possibleNextAction'=>'CONFIRM_ADD_SUBPREMISES']],true)==='unit','unit');
check(PwSah::box(['addressLines'=>['P.O. Box 15']]),'PO box');
check(!PwSah::box(['addressLines'=>['150 Boxwood Lane']]),'street');
$code=503;
$o->delivery['city']='Other';
$run();
check($calls===2 && str_starts_with($_SESSION['pw_sah']['status'],'Unchecked'),'outage');
$code=200;
$result=['verdict'=>['possibleNextAction'=>'CONFIRM'],'address'=>['postalAddress'=>[
    'regionCode'=>'US','locality'=>'Atlanta','administrativeArea'=>'GA','postalCode'=>'30301','addressLines'=>['123 Main St']]]];
$o->delivery=$original;
if (isset($argv[2])) {
    if ($argv[2]==='box') {
        $db->cfg['po']=1;
        $obs=new zcObserverPwSah();
        $o->delivery['street_address']='PO Box 7';
    }
    if ($argv[2]==='strict') {
        $db->cfg['override']=0;
        $obs=new zcObserverPwSah();
    }
    if ($argv[2]==='opc') {
        $current_page_base='checkout_one_confirmation';
        $obs=new zcObserverPwSah();
    }
    $run();
    throw new Exception('Expected review');
}
$method=new ReflectionMethod($obs,'suggest');
if (PHP_VERSION_ID < 80100) $method->setAccessible(true);
$change=$method->invoke($obs,$result['address']['postalAddress'],$original);
check($change['zone_id']===15,'zone map');
$cfg=(new PwSah())->cfg;
$_SESSION['pw_sah']=['action'=>'confirm','hash'=>hash('sha256',serialize([1,2,PwSah::postal($original),$cfg])),
    'token'=>'token','suggestion'=>$change];
$_POST=['securityToken'=>'xyz','sah_choice'=>'suggested','sah_token'=>'token'];
$_SESSION['shipping']=['id'=>'old'];
try { $run(); throw new Exception('missing redirect'); }
catch (RuntimeException $e) { check($e->getMessage()==='checkout_shipping','return to quotes'); }
check(!isset($_SESSION['shipping']),'reset shipping');
$run();
check($tax===15 && $o->delivery['city']==='Atlanta' && $o->billing===$original,'shipping only');
$fields=$original;
$customer=1;
$address=2;
$o->notify('NOTIFY_ZEN_ADDRESS_LABEL',null,$customer,$address,$fields);
check($fields['city']==='Atlanta','label');
$current_page_base='checkout_process';
$obs=new zcObserverPwSah();
$o->delivery=$original;
$run();
check($o->delivery['city']==='Atlanta' && $calls===2,'order creation');
check(PwSah::decide(['address'=>['missingComponentTypes'=>'bad']],true)==='fix','unexpected component format');
foreach (['APO'=>'AE','FPO'=>'AP','DPO'=>'AA','Montréal'=>'QC'] as $city=>$state) {
    $postal=PwSah::postal(['street_address'=>'Unit 12','suburb'=>'Box 42','city'=>$city,'state_code'=>$state,
        'postcode'=>'09012','country'=>['iso_code_2'=>$state==='QC'?'ca':'us']]);
    check($postal['locality']===$city && $postal['administrativeArea']===$state && $postal['addressLines'][1]==='Box 42','postal preservation');
}
$order=$o;
$messageStack=new class {
    public $page;
    public function add_session($page,$text,$kind) { $this->page=$page; }
};
$_SESSION['paypal_ec_token']='test';
$_SESSION['paypal_ec_payer_info']=['ship_street_1'=>'Uncorrected'];
try {
    $o->notify('NOTIFY_PAYPALWPP_BEFORE_DOEXPRESSCHECKOUT');
    throw new Exception('Express should stop');
} catch (RuntimeException $e) {
    check($e->getMessage()==='shopping_cart' && $messageStack->page==='shopping_cart' && !isset($_SESSION['paypal_ec_token']),'Express retry');
}
$o->notify('NOTIFY_ORDER_DURING_CREATE_ADDED_ORDER_HEADER',['orders_id'=>47]);
check(str_contains(end($db->sql),'order47') && !isset($_SESSION['pw_sah']),'order status and cleanup');
$db->affected=0;
check((new PwSah())->check(['regionCode'=>'US'])===[] && $calls===2,'quota');
echo "PASS checkout\n";

if (defined('SAH_ONLY_CHECKOUT')) { return; }
// Run the account observers with Zen Cart's actual notification dispatcher.
const ENTRY_PASSWORD_MIN_LENGTH=8, TABLE_COUNTRIES='countries';
$db->cfg['account_validation']=1;
$db->affected=1;
$current_page_base='create_account';
$accountObserver=new zcObserverPwSah();
$messageStack=new class {
    public $errors=[];
    public function add($page,$text) { $this->errors[]=$text; }
};
foreach (['password','confirmation','suburb','zone_country_id','city','street_address','postcode'] as $field) {
    $_POST=['action'=>'process',$field=>['invalid']];
    $o->notify('NOTIFY_HEADER_START_CREATE_ACCOUNT');
    check(!isset($_POST['action']) && !isset($_POST[$field]), 'registration '.$field);
}
check(count($messageStack->errors)===7 && $calls===2,'reject before lookup');
$_POST=[];
$country=223;
$state=$zone_name='Florida';
$zone_id=18;
$suburb='';
$city='Miami';
$postcode='33101';
$password=$confirmation='SampleOnly1!';
$result=['verdict'=>['possibleNextAction'=>'ACCEPT']];
$code=200;
$initial=$calls;
for ($n=0;$n<11;$n++) {
    $street_address=($n+1).' Test St';
    $error=false;
    $o->notify('NOTIFY_CREATE_ACCOUNT_VALIDATION_CHECK',[],$error);
    check($error===($n===10),'registration limit '.$n);
}
check($calls===$initial+10,'lookup budget');
$_SESSION['pw_sah_attempts']=array_fill(0,10,time()-61);
$error=false;
$o->notify('NOTIFY_CREATE_ACCOUNT_VALIDATION_CHECK',[],$error);
$o->notify('NOTIFY_CREATE_ACCOUNT_VALIDATION_CHECK',[],$error);
check(!$error && $calls===$initial+11,'expired limit and cache');
require $root.'/admin/includes/classes/observers/auto.pw_sah_status.php';
$adminObserver=new zcObserverPwSahStatus();
$id=47;
$o->notify('NOTIFIER_ADMIN_ZEN_REMOVE_ORDER',[],$id);
check(end($db->sql)==="DELETE FROM t_pw_sah WHERE item='order47'",'order cleanup');
check((require $root.'/manifest.php')['pluginId']===3094,'numeric plugin ID');
echo "PASS registration, limits, cleanup and manifest\n";
