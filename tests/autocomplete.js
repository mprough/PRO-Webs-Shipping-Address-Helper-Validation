// Offline DOM fixtures for both Zen Cart state controls and OPC field suffixes.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const js = require('node:fs').readFileSync(__dirname + '/../files/zc_plugins/ShippingAddressHelper/v1.0.5/shipping.js','utf8');
async function run({street, extra='', lines, dropdown=false, login=false, noSuburb=false, suffix=''}) {
    const listeners = {};
    let button, timer;
    const input = value => ({value, tagName:'INPUT', dispatchEvent(){}, focus(){}, getClientRects:()=>[1]});
    const fields = {street_address:input(street), suburb:input(extra), city:input(''), postcode:input(''),
        state:input(''), zone_id:input(''), zone_country_id:input('223')};
    if (noSuburb) delete fields.suburb;
    if (dropdown) {
        fields.zone_id = {...input(''),tagName:'SELECT',options:[{value:'18'}]};
        fields.state.getClientRects=()=>[];
    }
    const target = fields.street_address;
    const location = new URL('https://store.example/index.php?main_page=' + (login?'login':'checkout_shipping_address'));
    const form = {action:input('process'),getAttribute:()=>'/index.php?main_page=create_account',
        elements:{namedItem:name=>Object.entries(fields).find(([k])=>k+suffix===name)?.[1]}};
    Object.assign(target,{form, name:'street_address'+suffix,isConnected:true,after(){}});
    const document = {
        currentScript:{dataset:{min:'4',registration:login?'1':'0',token:'test'}},
        addEventListener:(k,f)=>listeners[k]=f,
        getElementById:()=>({checked:suffix==='[bill]'}),
        createElement:tag=>({style:{},remove(){},append(el){if(el.type==='button')button=el;}})
    };
    const calls=[];
    vm.runInNewContext(js,{document,location,URL,URLSearchParams,Event,clearTimeout(){},setTimeout:f=>timer=f,
        fetch:async (url,params)=>{
            calls.push(String(url));
            return {json:async()=>params.body.has('sah_details')?
                {addressLines:lines,zone:18,administrativeArea:'FL',locality:'Miami',postalCode:'33131'}:[['Miami','id']]};
        }});
    listeners.input({target});
    await timer();
    await button.onclick();
    assert.equal(calls.length,2);
    if(login) assert.ok(calls.every(x=>x.endsWith('main_page=create_account')));
    assert.equal(fields.city.value,'Miami');
    assert.equal(String(dropdown?fields.zone_id.value:fields.state.value),dropdown?'18':'FL');
    return [target.value,fields.suburb?.value];
}
(async()=>{
    const first='1450 Brickell Ave', lines=[first], street=first+' Apt 10';
    for(const suffix of ['', '[ship]', '[bill]']) {
        for(const dropdown of [false,true]) {
            assert.deepEqual(await run({street,lines,suffix,dropdown}),[first,'Apt 10']);
        }
    }
    assert.deepEqual(await run({street,lines,login:true}),[first,'Apt 10']);
    assert.deepEqual(await run({street,lines,noSuburb:true}),[street,undefined]);
    assert.deepEqual(await run({street,lines:[street]}),[street,'']);
    assert.deepEqual(await run({street:first,lines,extra:'Suite 12'}),[first,'Suite 12']);
    assert.deepEqual(await run({street:'123 Stevens',lines:['123 Stevens']}),['123 Stevens','']);
    console.log('PASS autocomplete');
})().catch(error=>{console.error(error);process.exitCode=1;});
