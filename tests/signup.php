<?php
define("SAH_ONLY_CHECKOUT", true);
// Reuse the offline harness and the target release's real event dispatcher.
$lookupMode=$argv[2] ?? null; unset($argv[2]);
ob_start();
require __DIR__ . '/checkout.php';
ob_end_clean();
const TABLE_COUNTRIES='countries', ENTRY_PASSWORD_MIN_LENGTH=8, ACCOUNT_SUBURB='true', ACCOUNT_STATE='true',
    ENTRY_STREET_ADDRESS_MIN_LENGTH=5, ENTRY_CITY_MIN_LENGTH=2, ENTRY_POSTCODE_MIN_LENGTH=4;
class AccountDb extends FakeDb {
    public function Execute($sql) {
        $row=parent::Execute($sql);
        $row->fields['iso']='US';
        return $row;
    }
}
$db=new AccountDb();
$o=new TestOrder();
$db->cfg['enabled']=0;
$current_page_base='create_account';
$_SESSION=['securityToken'=>'xyz'];
$_POST=[];
$messageStack=new class {
    public string $text='';
    function add($key,$message) {
        check($key==='create_account','wrong message stack');
        $this->text=$message;
    }
};
$country=223;
$city='Mountain View';
$street_address='1600 Amphitheatre Parkway';
$suburb='';
$zone_name='California';
$zone_id=12;
$state='';
$postcode='94040';
$password=$confirmation='private-test-value';
$antiSpam='';
$calls=0;
$result=['verdict'=>['possibleNextAction'=>'CONFIRM'],'address'=>['postalAddress'=>[
    'regionCode'=>'US','locality'=>$city,'postalCode'=>'94043','addressLines'=>[$street_address]]]];
$submit=function() use ($o,$messageStack) {
    $error=false;
    $messageStack->text='';
    $o->notify('NOTIFY_CREATE_ACCOUNT_VALIDATION_CHECK',[],$error);
    return $error;
};
$script=function() use ($o) {
    ob_start();
    $o->notify('NOTIFY_HTML_HEAD_END','create_account');
    $o->notify('NOTIFY_FOOTER_END','create_account');
    return substr_count(ob_get_clean(),'id="pw-sah-shipping"');
};
$obs=new zcObserverPwSah();
check(!$submit() && !$calls && !$script(),'off by default');
$db->cfg['account_autocomplete']=1;
$obs=new zcObserverPwSah();
check($script()===1 && !$submit() && !$calls,'autocomplete alone');
if ($lookupMode !== null) {
    $mockResponse=['suggestions'=>[['placePrediction'=>['placeId'=>'demoID','text'=>['text'=>'1600 Amphitheatre Parkway']]]]];
    $_POST=['sah_country'=>223,'sah_lookup'=>'1600 Amph','securityToken'=>'xyz'];
    if ($lookupMode==='bad') $_POST['securityToken']='invalid';
    $o->notify('NOTIFY_HEADER_START_CREATE_ACCOUNT');
    throw new Exception('lookup did not exit');
}
$db->cfg['account_validation']=1;
$db->cfg['account_autocomplete']=0;
$obs=new zcObserverPwSah();
$antiSpam='spam';
check(!$submit() && !$calls && !$script(),'skip spam');
$antiSpam='';
check($submit() && $calls===1 && str_contains($messageStack->text,'94043'),'review correction');
check(!str_contains(serialize($_SESSION).json_encode($body),$password),'password not stored or transmitted');
check($postcode==='94040','no silent correction');
$token=$_SESSION['pw_sah_signup']['token'];
$_POST['pw_sah_choice']='suggested-'.$token;
check(!$submit() && $postcode==='94043' && $calls===1,'accept suggestion');
$postcode='94041';
check($submit() && $calls===2 && $postcode==='94041','reject stale choice');
$_POST['pw_sah_choice']='original-'.$_SESSION['pw_sah_signup']['token'];
check(!$submit() && $postcode==='94041','keep original');
$o->notify('NOTIFY_MODULE_CREATE_ACCOUNT_ADDED_ADDRESS_BOOK_RECORD');
check(!isset($_SESSION['pw_sah_signup']),'cleanup');
$db->cfg['override']=0;
$obs=new zcObserverPwSah();
$result=['verdict'=>['possibleNextAction'=>'CONFIRM_ADD_SUBPREMISES']];
check($submit() && str_contains($messageStack->text,'apartment') && !str_contains($messageStack->text,'original-'),'unit strict');
$suburb='Suite 2';
$result=['verdict'=>['possibleNextAction'=>'ACCEPT']];
check(!$submit(),'address edited');
$code=503;
$suburb='Suite 3';
check(!$submit(),'outage open');
$db->cfg['open']=0;
$obs=new zcObserverPwSah();
check($submit(),'outage closed');
echo "PASS standalone Create Account\n";
$code=200;
$suburb='Unit 10';
$result=['verdict'=>['possibleNextAction'=>'ACCEPT'],'uspsData'=>['dpvNoStat'=>'Y','dpvConfirmation'=>'S']];
check($submit() && str_contains($messageStack->text,'not receiving delivery') &&
    str_contains($messageStack->text,'could not confirm the apartment'),'USPS concerns override generic acceptance');
check(PwSah::deliveryWarnings(['uspsData'=>['dpvConfirmation'=>'Y']])===[],'no spurious warning');
check(PwSah::deliveryWarnings(['uspsData'=>['dpvConfirmation'=>'N','dpvVacant'=>'Y']])===['vacant','check_delivery'],'vacant and unconfirmed');
$current_page_base='login';
$db->cfg['account_autocomplete']=1;
$obs=new zcObserverPwSah();
ob_start();
$o->notify('NOTIFY_HTML_HEAD_END','login');
$o->notify('NOTIFY_FOOTER_END','login');
$html=ob_get_clean();
check(substr_count($html,'data-registration="1"')===1,'embedded registration script once');
echo "PASS login and postal warnings\n";
