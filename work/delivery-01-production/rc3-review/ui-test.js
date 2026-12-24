const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const src=fs.readFileSync(process.argv[2]+'/lora-delivery-locality-adapter.php','utf8');
const body=src.split('<script id="llra-ui">')[1].split('</script>')[0]
 .replace(/const cfg=.*?;\s*$/m,'const cfg={};')
 .replace('refresh();\n})(window.jQuery);','refresh(); window.pick=choose;window.status=()=>({pending,retries,busy});\n})(window.jQuery);');
function field(value=''){
 const cl=new Set();
 return {setAttribute(){},value,children:[],dataset:{},cl,classList:{toggle:(k,on)=>on?cl.add(k):cl.delete(k)},
  addEventListener(k,f){this[k]=f;},appendChild(o){this.children.push(o);},
  append(...a){this.children.push(...a);},replaceChildren(){this.children=[];}};
}
let method='fivepost_shipping_method:pickup',id=0,unblocks=0;
const listeners={},queue=new Map(),form=field(),city=field(),receipt=field(),point=field();
const fields={billing_city:city,billing_state:{...field(),tagName:'INPUT'},billing_state_field:field(),
 'llra-review-receipt':receipt,fivepost_point_id:point,billing_address_1:field()};
city.parentElement=field();form.querySelectorAll=()=>[{value:method}];
const document={body:{},querySelector:k=>k==='form.checkout'?form:null,
 getElementById:k=>fields[k]||null,createElement:()=>field(),addEventListener(){}};
const jq=()=>({on:(k,...args)=>listeners[k]=args.at(-1),trigger:k=>listeners[k](),unblock:()=>unblocks++});
const window={jQuery:jq};
vm.runInNewContext(body,{window,document,setTimeout:(fn,delay)=>{queue.set(++id,{fn,delay});return id;},clearTimeout:k=>queue.delete(k)});
const epoch=form.children.find(e=>e.name==='llra_review_epoch');
const wrap=city.parentElement.children[0],msg=wrap.children[0],btn=wrap.children.at(-1);
const send=()=>listeners.update_checkout(),busy=()=>listeners.updated_checkout({}, {llra_retry:epoch.value});
const submit=()=>listeners.checkout_place_order();
const tick=ms=>{assert.equal(queue.size,1);const [key,x]=[...queue][0];assert.equal(x.delay,ms);queue.delete(key);x.fn();};
function reply(ok){
 receipt.dataset={llraEpoch:epoch.value,llraReady:'1',llraConfirmed:ok?'1':'0',llraPrice:'0'};
 listeners.updated_checkout({},{});
}
window.pick({region:'Москва',city:'Москва',token:'sample'});
busy();assert.equal(submit(),false);assert.match(msg.textContent,/Повторно/);
tick(1200);reply(false);assert.equal(submit(),false);
point.value='OM127233';fields.billing_address_1.value='Арбат 24';
for(let i=0;i<3;i++){
 send();const old=epoch.value;
 busy();tick(1200);listeners.updated_checkout({},{llra_retry:old});assert.equal(queue.size,0);
 busy();tick(2200);busy();tick(3200);reply(true);
 assert.equal(point.value,'OM127233');assert.equal(submit(),undefined);assert.match(msg.textContent,/бесплатно/);
}
send();
for(const d of [1200,2200,3200,4200]){busy();tick(d);}
busy();assert.equal(queue.size,0);assert.equal(btn.hidden,false);assert.equal(submit(),false);
btn.click();busy();assert.equal(queue.size,1);
method='ll_cdek:manager';listeners.change();
assert.equal(queue.size,0);assert.equal(submit(),undefined);assert.equal(point.value,'');
assert.equal(form.cl.has('llra-pending'),false);assert.equal(unblocks>0,true);
console.log('PASS UI: 3 repeated reviews, stale response, no submit pending, bounded retry, manual retry, voluntary switch');
