const capable=document.createElement('input');
capable.type='hidden';capable.name='llra_retry_capable';capable.value='1';form.appendChild(capable);
let retryTimer=null,retries=0,pending=false;
const delays=[1200,2200,3200,4200];
function stopRetry(){
 clearTimeout(retryTimer);retryTimer=null;
}
function waiting(value){
 pending=value;form.classList.toggle('llra-pending',value);
}
function cancelRetry(){
 stopRetry();retries=0;waiting(false);retryButton.hidden=true;
}
const retryButton=document.createElement('button');
retryButton.type='button';retryButton.textContent='Повторить расчёт';retryButton.hidden=true;
retryButton.addEventListener('click',()=>{if(active()){retries=0;retryButton.hidden=true;update();}});
wrap.appendChild(retryButton);
function retryReview(value){
 // WC normally releases these overlays when replacing both fragments.
 // A busy reply deliberately replaces neither, so the carrier stays editable.
 $('.woocommerce-checkout-payment, .woocommerce-checkout-review-order-table').unblock();
 if(!active()||!value||value!==epoch.value)return;
 stopRetry();waiting(true);busy=true;visibility();
 if(retries>=delays.length){
  msg.textContent='Стоимость доставки 5Post пока не подтверждена. Повторите расчёт или выберите другую доставку.';
  retryButton.hidden=false;return;
 }
 msg.textContent='Выбор 5Post сохранён. Повторно рассчитываем доставку…';
 retryTimer=setTimeout(()=>{
  retryTimer=null;
  if(active()&&value===epoch.value&&pending)update();
 },delays[retries++]);
}
function notConfirmed(){
 if(!active())return false;
 const r=byId('llra-review-receipt')?.dataset;
 return pending||busy||!selected||!epoch.value||r?.llraEpoch!==epoch.value||
        r.llraReady!=='1'||r.llraConfirmed!=='1';
}
$(form).on('checkout_place_order',function(){if(notConfirmed())return false;});
form.addEventListener('submit',e=>{
 if(notConfirmed()){e.preventDefault();e.stopImmediatePropagation();}
},true);
