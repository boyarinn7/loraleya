// DOM/checkout-event model for the exact embedded JS. No real WooCommerce or browser session.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const php=fs.readFileSync(__dirname+'/lora-delivery-locality-adapter.php','utf8');
const source=php.split('<script id="llra-ui">')[1].split('</script>')[0].replace(/<\?php[\s\S]*?\?>/g,'{"url":"/test/wp-admin/admin-ajax.php","nonce":"fixture"}');
class Node{constructor(tag='DIV'){this.tagName=tag;this.children=[];this.handlers={};this.value='';this.dataset={};this.hidden=false;this.classes=new Set();this.classList={toggle:(c,on)=>on?this.classes.add(c):this.classes.delete(c),contains:c=>this.classes.has(c)};}
 append(...n){this.children.push(...n);n.forEach(x=>x.parentElement=this);}appendChild(n){this.append(n);return n;}replaceChildren(...n){this.children=[];this.append(...n);}setAttribute(k,v){this[k]=v;}addEventListener(k,f){this.handlers[k]=f;}focus(){this.focused=true;}}
const form=new Node('FORM'),city=new Node('INPUT'),state=new Node('INPUT'),field=new Node(),parent=new Node(),shipping=new Node('INPUT'),address=new Node('INPUT'),pvz=new Node('INPUT'),zone=new Node('INPUT'),summary=new Node('TR'),receipt=new Node(),cash=new Node('INPUT'),card=new Node('INPUT');
parent.append(city);form.append(parent,field);field.append(state);shipping.value='fivepost_shipping_method:pickup';city.value='Санкт-Петербург';pvz.value='old';zone.value='3';address.value='old address';
const ids={billing_city:city,billing_state:state,billing_state_field:field,billing_address_1:address,fivepost_point_id:pvz,fivepost_point_zone:zone,fivepost_point_pay_cash:cash,fivepost_point_pay_card:card,'llra-review-receipt':receipt};
form.querySelectorAll=()=>[shipping];const ev={},timers=new Map(),fetches=[];let next=1,updates=0;
const document={body:new Node(),querySelector:s=>s==='form.checkout'?form:s==='.llui-shipping-summary'?summary:null,getElementById:id=>ids[id]||null,createElement:t=>new Node(t.toUpperCase()),addEventListener:(k,f)=>ev[k]=f};
const jq=()=>({trigger:e=>{if(e==='update_checkout')updates++;if(ev[e])ev[e]();},on:(e,...a)=>ev[e]=a.at(-1)});
const sandbox={document,window:{jQuery:jq},URLSearchParams,AbortController,setTimeout:f=>{const id=next++;timers.set(id,f);return id;},clearTimeout:id=>timers.delete(id),fetch:(url,opt)=>new Promise(resolve=>fetches.push({resolve,opt})),console};
vm.runInNewContext(source,sandbox);
const token=form.children.find(n=>n.name==='llra_locality'),epoch=form.children.find(n=>n.name==='llra_review_epoch'),wrap=parent.children[1],msg=wrap.children[0],opts=wrap.children[1];
let count=0;function check(label,fn){fn();console.log('PASS '+label);count++;}function tick(){for(const [id,f] of [...timers]){timers.delete(id);f();}}async function response(data,ok=true){fetches.shift().resolve({ok,json:async()=>({success:ok,data})});await Promise.resolve();await Promise.resolve();await new Promise(r=>setImmediate(r));}
const item=(city,region,token)=>({city,region,token,label:city+' — '+region});
(async()=>{
 check('initial 5Post hides region and invalidates old point',()=>{assert(field.classList.contains('llra-hide'));assert.equal(pvz.value,'');assert.equal(token.value,'');});
 tick();await response({status:'UNIQUE',items:[item('Санкт-Петербург','Санкт-Петербург','one')]});
 check('unique locality automatically sets hidden region',()=>{assert.equal(state.value,'Санкт-Петербург');assert.equal(token.value,'one');assert(updates>0);});
 const firstEpoch=epoch.value;
 ev.updated_checkout();check('generic review event does not release map',()=>assert(form.classList.contains('llra-wait')));
 receipt.dataset={llraEpoch:firstEpoch,llraReady:'0'};ev.updated_checkout();check('matching but failed review keeps map locked',()=>assert(form.classList.contains('llra-wait')));
 receipt.dataset={llraEpoch:firstEpoch,llraReady:'1'};ev.updated_checkout();check('native map allowed after matching successful review',()=>assert(!form.classList.contains('llra-wait')));
 city.value='Берёзовка';pvz.value='old';city.handlers.input();tick();await response({status:'AMBIGUOUS',items:[item('Берёзовка','Регион A','a'),item('Берёзовка','Регион Б','b')]});
 check('ambiguous name requires explicit choice',()=>{assert.equal(opts.children.length,2);assert.equal(state.value,'');assert.equal(token.value,'');assert.equal(pvz.value,'');});
 opts.children[1].handlers.click();check('explicit choice binds correct option',()=>{assert.equal(state.value,'Регион Б');assert.equal(token.value,'b');});
 const secondEpoch=epoch.value;
 check('new locality has a different review marker',()=>assert.notEqual(firstEpoch,secondEpoch));
 receipt.dataset={llraEpoch:firstEpoch,llraReady:'1'};ev.updated_checkout();check('late response for previous locality cannot unlock',()=>assert(form.classList.contains('llra-wait')));
 receipt.dataset={llraEpoch:secondEpoch,llraReady:'1'};ev.updated_checkout();check('current review unlocks map',()=>assert(!form.classList.contains('llra-wait')));
 ev.update_checkout();check('new checkout AJAX locks map again',()=>assert(form.classList.contains('llra-wait')));
 receipt.dataset={llraEpoch:secondEpoch,llraReady:'1'};ev.updated_checkout();check('old same-locality review cannot unlock newer request',()=>assert(form.classList.contains('llra-wait')));
 const link={dataset:{lluiTarget:'#billing_state_field'},href:'#billing_state_field'};ev.click({target:{closest:s=>s==='a.llui-error-link'?link:null}});check('hidden region error redirects to visible city',()=>assert.equal(link.dataset.lluiTarget,'#billing_city_field'));
 city.value='Старый';city.handlers.input();tick();city.value='Новый';city.handlers.input();tick();await response({status:'UNIQUE',items:[item('Старый','Старый регион','old')]});
 check('obsolete response cannot restore old token',()=>{assert.equal(token.value,'');assert.equal(city.value,'Новый');});
 await response({status:'UNIQUE',items:[item('Новый','Новый регион','new')]});check('latest lookup accepted',()=>assert.equal(token.value,'new'));
 city.value='Ошибка';city.handlers.input();tick();await response({},false);check('lookup failure is pending',()=>{assert.equal(token.value,'');assert(form.classList.contains('llra-wait'));assert(msg.textContent.includes('недоступен'));});
 // Select a PVZ then switch carrier: clear both the UI address and native technical fields.
 city.value='Берёзовка';city.handlers.input();tick();await response({status:'UNIQUE',items:[item('Берёзовка','Регион Б','last')]});
 pvz.value='pvz-123';zone.value='3';cash.value='yes';card.value='yes';address.value='Адрес ПВЗ';sandbox.window._fivepost_selected_point={address:'Адрес ПВЗ'};
 shipping.value='ll_cdek:manager';ev.change();check('manual carrier unhides region and clears adapter state',()=>{assert(!field.classList.contains('llra-hide'));assert(!form.classList.contains('llra-wait'));assert.equal(token.value,'');});
 check('manual carrier clears PVZ address id zone flags and native selection',()=>{assert.equal(address.value,'');assert.equal(pvz.value,'');assert.equal(zone.value,'');assert.equal(cash.value,'');assert.equal(card.value,'');assert.equal(sandbox.window._fivepost_selected_point,null);});
 address.value='Новый адрес СДЭК';pvz.value='late';zone.value='3';ev.updated_checkout();check('late 5Post fragment clears technical fields but preserves manual address',()=>{assert.equal(address.value,'Новый адрес СДЭК');assert.equal(pvz.value,'');assert.equal(zone.value,'');});
 address.value='Адрес ПВЗ';ev.updated_checkout();check('without PVZ evidence a deliberately entered manual address is preserved',()=>assert.equal(address.value,'Адрес ПВЗ'));
 address.value='Адрес СДЭК';state.value='Ручной регион';shipping.value='fivepost_shipping_method:pickup';ev.change();tick();await response({status:'UNIQUE',items:[item('Берёзовка','Регион Б','return')]});
 pvz.value='new-pvz';address.value='Другой ПВЗ';shipping.value='ll_cdek:manager';ev.change();check('actual prior manual address can be restored for same city',()=>{assert.equal(address.value,'Адрес СДЭК');assert.equal(state.value,'Ручной регион');assert.equal(pvz.value,'');});
 console.log('TOTAL '+count+' PASS');
})().catch(e=>{console.error(e);process.exitCode=1;});
