<?php
define("SAH_ONLY_CHECKOUT", true);
require __DIR__.'/checkout.php';
const FILENAME_ORDERS='orders';
function zen_draw_form($name,$page,$params,...$args) {
    return '<form action="'.$page.'?'.$params.'">';
}
require $root.'/admin/includes/classes/observers/auto.pw_sah_status.php';
class AdminDb extends FakeDb {
    public function Execute($sql) {
        $row=parent::Execute($sql);
        if (str_contains($sql,"item='order47'")) $row->fields['payload']='Customer kept original';
        return $row;
    }
}
$db=new AdminDb();
$admin=new zcObserverPwSahStatus();
$oID=47;
$calls=0;
$delivery=$original;
$_SESSION=['securityToken'=>'demo'];
$_POST=[];
$_SERVER['REQUEST_METHOD']='GET';
$render=function($type='delivery') use ($o,&$delivery) {
    $footer='';
    $o->notify('NOTIFY_ADMIN_ORDERS_ADDRESS_FOOTERS',$type,$footer,$delivery);
    return $footer;
};
check($render('billing')==='','no billing button');
$footer=$render();
check($calls===0 && str_contains($footer['Shipping check'],'Check shipping address'),'no automatic call');
$_SERVER['REQUEST_METHOD']='POST';
$_POST=['pw_sah_order_check'=>$_SESSION['pw_sah_order_checks'][47],'securityToken'=>'wrong'];
$render();
check(!$calls,'invalid CSRF token');
$_POST['securityToken']='demo';
foreach (['Y'=>'USPS delivery point confirmed','N'=>'Address unconfirmed','D'=>'missing apartment','S'=>'could not confirm',''=>'Google accepted'] as $dpv=>$label) {
    $result=['verdict'=>['possibleNextAction'=>'ACCEPT'],'uspsData'=>['dpvConfirmation'=>$dpv],
        'address'=>['formattedAddress'=>'<example>']];
    $_POST['pw_sah_order_check']=$_SESSION['pw_sah_order_checks'][47];
    $footer=$render();
    check(str_contains($footer['Shipping check'],$label) && str_contains($footer['Shipping check'],'&lt;example&gt;'),'DPV '.$dpv);
    check($footer['At checkout']==='Customer kept original' && $delivery===$original,'order unchanged');
    $render();
}
check($calls===5,'no repeat on refresh');
$code=503;
$_POST['pw_sah_order_check']=$_SESSION['pw_sah_order_checks'][47];
check(str_contains($render()['Shipping check'],'Unable to verify'),'failed request');
echo "PASS admin shipping check\n";
