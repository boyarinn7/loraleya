<?php
/** Plugin Name: LoraLeya checkout interface R1 (test only) */
defined('ABSPATH') || exit;
if (rtrim(home_url('/'), '/') !== 'https://loraleya.ru/test'
    || rtrim(site_url('/'), '/') !== 'https://loraleya.ru/test'
    || substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5) !== '/test'
    || $GLOBALS['wpdb']->base_prefix !== 'wpstg0_') return;

// Change only the privacy URL used by the existing consent renderer.
function llui_privacy_url($url) { return home_url('/privacy-policy/'); }
function llui_consents() {
    add_filter('privacy_policy_url','llui_privacy_url',PHP_INT_MAX);
    try { loraleya_checkout_privacy_consent(); }
    finally { remove_filter('privacy_policy_url','llui_privacy_url',PHP_INT_MAX); }
}
add_action('after_setup_theme',static function(){
    if (!function_exists('lldfix_rates') || !function_exists('loraleya_checkout_privacy_consent')
        || has_action('woocommerce_review_order_before_submit','loraleya_checkout_privacy_consent')!==8) {
        error_log('Lora checkout UI: expected R3 or consent renderer missing'); return;
    }
    remove_action('woocommerce_review_order_before_submit','loraleya_checkout_privacy_consent',8);
    add_action('woocommerce_review_order_before_submit','llui_consents',8);
    add_action('woocommerce_review_order_before_order_total','llui_shipping_summary',10);
    add_action('wp_footer','llui_footer',90);
},100);

// Read the actual selected WooCommerce rates. Do not recalculate or change them.
function llui_shipping_summary() {
    if (!WC()->cart || !WC()->session || !WC()->cart->needs_shipping()) return;
    $chosen=(array)WC()->session->get('chosen_shipping_methods',[]);
    $packages=WC()->shipping()->get_packages();
    $status='pending'; $total=0.0; $valid=0; $manual=0; $missing=0;
    foreach ($packages as $i=>$package) {
        $method=$chosen[$i]??'';
        $rate=$package['rates'][$method]??null;
        if (!$rate instanceof WC_Shipping_Rate) { $missing++; continue; }
        if (in_array($rate->get_method_id(),['ll_cdek','ll_yandex'],true)) { $manual++; continue; }
        if ($rate->get_method_id()!=='fivepost_shipping_method') { $missing++; continue; }
        $quote=$rate->get_meta_data()['_lldfix_quote']??null;
        if (!is_array($quote) || empty($quote['id']) || !isset($quote['customer'])
            || !is_numeric($quote['customer']) || !in_array((float)$quote['customer'],[0.0,250.0],true)
            || abs((float)$rate->get_cost()-(float)$quote['customer'])>0.00001) { $missing++; continue; }
        $valid++; $total+=(float)$rate->get_cost();
    }
    if ($packages && !$missing && $valid && !$manual) $status='confirmed';
    elseif ($packages && !$missing && $manual && !$valid) $status='manual';
    $value=$status==='confirmed' ? ($total===0.0?'Бесплатно':wc_price($total))
        : ($status==='manual'?'Рассчитает менеджер':'Выберите доступный пункт выдачи');
    echo '<tr class="llui-shipping-summary" data-llui-status="'.esc_attr($status).'"><th scope="row">Доставка</th><td data-title="Доставка">'.wp_kses_post($value).'</td></tr>';
}
function llui_footer() {
    if (!is_checkout() || is_wc_endpoint_url('order-pay') || is_wc_endpoint_url('order-received')) return;
    ?>
<style>
.woocommerce-error .llui-error-link{color:inherit;text-decoration:underline;text-underline-offset:3px;cursor:pointer}
.llui-error-target{outline:2px solid #a34a3b;outline-offset:4px;scroll-margin-top:100px}
.llui-shipping-summary td{text-align:right}
</style>
<script id="llui-checkout-errors">
(function(){
'use strict';
const rules=[
 [/оферт/i,'#ll_offer_consent_field'],
 [/персональн.{0,30}данн|согласие.{0,30}обработк/i,'#ll_privacy_consent_field'],
 [/5post|пункт.{0,12}выдачи|пвз/i,'#ll-delivery-methods-host'],
 [/регион|област/i,'#billing_state_field'],
 [/город|насел[её]н/i,'#billing_city_field'],
 [/индекс/i,'#billing_postcode_field'],
 [/улиц|адрес доставки/i,'#billing_address_1_field'],
 [/телефон/i,'#billing_phone_field'],
 [/электронн.{0,10}почт|e-?mail/i,'#billing_email_field'],
 [/фамил/i,'#billing_last_name_field'],
 [/\bимя\b|имя покупателя/i,'#billing_first_name_field'],
 [/способ доставки|вариант получения/i,'#ll-delivery-methods-host']
];
let marked=null, timer=null, queued=false;
function selector(li){
 const explicit=li.getAttribute('data-id');
 if(explicit && /^[a-zA-Z0-9_-]+$/.test(explicit)){
   if(document.getElementById(explicit+'_field'))return '#'+explicit+'_field';
   if(document.getElementById(explicit))return '#'+explicit;
 }
 const text=li.textContent.trim();
 const match=rules.find(r=>r[0].test(text));return match?match[1]:null;
}
function decorate(){
 const form=document.querySelector('form.checkout');if(!form)return;
 document.querySelectorAll('ul.woocommerce-error').forEach(list=>{
   const seen=new Set();
   Array.from(list.children).filter(li=>li.tagName==='LI').forEach(li=>{
     const target=selector(li), key=li.textContent.trim().replace(/\s+/g,' ');
     if(!target||!form.querySelector(target))return;
     if(seen.has(key+'|'+target)){li.remove();return;}seen.add(key+'|'+target);
     if(li.querySelector('a,button,input'))return;
     const a=document.createElement('a');a.className='llui-error-link';a.href=target;a.dataset.lluiTarget=target;
     while(li.firstChild)a.appendChild(li.firstChild);li.appendChild(a);
   });
 });
}
function schedule(){if(queued)return;queued=true;requestAnimationFrame(()=>{queued=false;decorate();});}
document.addEventListener('click',function(e){
 const a=e.target.closest('a.llui-error-link');if(!a)return;
 const form=document.querySelector('form.checkout');const target=form&&form.querySelector(a.dataset.lluiTarget);if(!target)return;
 e.preventDefault();if(marked)marked.classList.remove('llui-error-target');clearTimeout(timer);
 marked=target;target.classList.add('llui-error-target');
 const focus=target.matches('input,select,textarea,button,a[href]')?target:Array.from(target.querySelectorAll('input:not([type=hidden]),select,textarea,button,a[href]')).find(el=>!el.disabled&&el.getClientRects().length);
 if(focus)focus.focus({preventScroll:true});
 target.scrollIntoView({block:'center',behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'});
 timer=setTimeout(()=>{if(marked)marked.classList.remove('llui-error-target');marked=null;},3000);
});
if(window.jQuery)window.jQuery(document.body).on('updated_checkout checkout_error',schedule);
new MutationObserver(schedule).observe(document.body,{childList:true,subtree:true});schedule();
})();
</script>
<?php
}
