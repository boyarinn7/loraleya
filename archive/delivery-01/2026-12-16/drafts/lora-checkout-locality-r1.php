<?php
/** Plugin Name: LoraLeya checkout locality R1 (staging pilot) */
defined('ABSPATH') || exit;
if (rtrim(home_url('/'),'/')!=='https://loraleya.ru/test' || rtrim(site_url('/'),'/')!=='https://loraleya.ru/test' || substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5)!=='/test' || $GLOBALS['wpdb']->base_prefix!=='wpstg0_') return;
function llreg_fields(){return ['address_city','address_city_type','address_region','address_region_type','locality_fias_code'];}
function llreg_norm($s){return str_replace('ё','е',mb_strtolower(trim(preg_replace('/\s+/u',' ',(string)$s)),'UTF-8'));}
function llreg_city($a){return strtr($a['address_city'],[' '.$a['address_city_type']=>'']);}
function llreg_pack($a){$json=wp_json_encode($a);return base64_encode($json).'.'.wp_hash('llreg1|'.$json);}
function llreg_unpack($t){
 if(!is_string($t)||strlen($t)>2048||substr_count($t,'.')!==1)return null;
 [$b,$sig]=explode('.',$t,2);$j=base64_decode($b,true);if($j===false||!hash_equals(wp_hash('llreg1|'.$j),$sig))return null;
 $a=json_decode($j,true);if(!is_array($a)||array_keys($a)!==llreg_fields())return null;
 foreach($a as $v)if(!is_string($v)||strlen($v)>250)return null;
 return $a['address_city']!==''&&$a['address_region']!==''?$a:null;
}
function llreg_predicate($a){global $wpdb;$p=[];foreach(llreg_fields() as $f)$p[]=$wpdb->prepare("BINARY COALESCE(`$f`,'') = BINARY %s",$a[$f]);return implode(' AND ',$p);}
function llreg_lookup(){
 check_ajax_referer('llreg_lookup','nonce');
 global $wpdb;$q=isset($_POST['q'])&&is_string($_POST['q'])?llreg_norm(sanitize_text_field(wp_unslash($_POST['q']))):'';
 if(mb_strlen($q)<2||mb_strlen($q)>50)wp_send_json_success(['items'=>[],'truncated'=>false]);
 $fields=implode(',',array_map(static function($f){return "BINARY COALESCE(`$f`,'') AS `$f`";},llreg_fields()));
 $rows=$wpdb->get_results($wpdb->prepare("SELECT DISTINCT $fields FROM `{$wpdb->base_prefix}fivepost_pickup_points` WHERE is_active=1 AND ext_status='ACTIVE' AND address_region IS NOT NULL AND address_region<>'' AND REPLACE(LOWER(address_city),'ё','е') LIKE %s ORDER BY address_city,address_region LIMIT 151",$wpdb->esc_like($q).'%'),ARRAY_A);
 if($wpdb->last_error||!is_array($rows))wp_send_json_error(['message'=>'Справочник временно недоступен'],503);
 $items=[];$counts=[];foreach(array_slice($rows,0,150) as $a){$city=llreg_city($a);$label=$a['address_city'].' — '.$a['address_region'];if($a['address_region_type']!==''&&mb_stripos($a['address_region'],$a['address_region_type'])===false)$label.=' '.$a['address_region_type'];$counts[$label]=($counts[$label]??0)+1;$items[]=['city'=>$city,'region'=>$a['address_region'],'label'=>$label,'code'=>$a['locality_fias_code'],'token'=>llreg_pack($a)];}
 foreach($items as &$i){if($counts[$i['label']]>1)$i['label'].=' (код: '.($i['code']?:'не указан').')';unset($i['code']);}unset($i);
 wp_send_json_success(['items'=>$items,'truncated'=>count($rows)>150]);
}
function llreg_post(){ $d=[];if(isset($_POST['post_data'])&&is_string($_POST['post_data']))parse_str(wp_unslash($_POST['post_data']),$d);else $d=wp_unslash($_POST);return $d; }
function llreg_selected($d){foreach((array)($d['shipping_method']??[]) as $m)if(is_string($m)&&strpos($m,'fivepost_shipping_method')===0)return true;return false;}
// Scope only the two exact native directory SELECT forms in 1.0.12. No changes to the carrier files.
function llreg_query($sql){
 global $wpdb;$ajax=isset($_GET['wc-ajax'])&&is_string($_GET['wc-ajax'])?$_GET['wc-ajax']:'';
 $map=wp_doing_ajax()&&($_POST['action']??'')==='fivepost_load_points'&&isset($_POST['llreg_token']);
 $checkout=in_array($ajax,['update_order_review','checkout'],true);
 if(!$map&&!$checkout)return $sql;
 $prefix="SELECT * FROM `{$wpdb->base_prefix}fivepost_pickup_points` WHERE ";
 if(strpos($sql,$prefix)!==0)return $sql;
 $tail=substr($sql,strlen($prefix));
 if($map){if(strpos($tail,'is_active = 1')!==0||strpos($tail,' ORDER BY name ASC LIMIT ')===false)return $sql;$a=llreg_unpack(isset($_POST['llreg_token'])?wp_unslash($_POST['llreg_token']):'');
 // The native handler validates the signature before it issues this query.
 $raw=isset($_POST['search_params'])&&is_string($_POST['search_params'])?base64_decode(wp_unslash($_POST['search_params']),true):false;
 $p=$raw===false?null:json_decode($raw,true);$city=is_array($p)?($p['city']??''):'';
 }else{if(strpos($tail,'(is_active = 1)')!==0)return $sql;$d=llreg_post();if(!llreg_selected($d))return $sql;$a=llreg_unpack($d['llreg_token']??'');$city=$d['billing_city']??'';}
 $pred=$a&&is_string($city)&&llreg_norm($city)===llreg_norm(llreg_city($a))?llreg_predicate($a)." AND ext_status='ACTIVE'":'1=0';
 // Insert before native WHERE conditions; preserve ordering and pagination.
 return $prefix.'('.$pred.') AND '.$tail;
}
function llreg_validate($data,$errors){
 if(!llreg_selected($data))return;
 global $wpdb;$d=llreg_post();$a=llreg_unpack($d['llreg_token']??'');[$id,$zone]=lldfix_selection();
 if(!$a||!$id||llreg_norm($data['billing_city']??'')!==llreg_norm(llreg_city($a))||llreg_norm($data['billing_state']??'')!==llreg_norm($a['address_region'])){$errors->add('llreg_invalid','Выберите населённый пункт из списка и доступный ПВЗ.');return;}
 $count=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$wpdb->base_prefix}fivepost_pickup_points` WHERE id=%s AND is_active=1 AND ext_status='ACTIVE' AND ".llreg_predicate($a),$id));
 if($wpdb->last_error||(int)$count!==1)$errors->add('llreg_point','Выбранный ПВЗ не относится к указанному населённому пункту. Выберите его повторно.');
}
add_action('after_setup_theme',static function(){
 if(!function_exists('lldfix_selection')||!function_exists('llui_shipping_summary'))return;
 $base=WP_PLUGIN_DIR.'/fivepost/classes/';
 foreach(['shipping.class.php'=>'6f54541af97e335ad4aa72593292e6411221f3c622336fd8a985c50d033f8369','fivepost-wp.class.php'=>'3faf1475095055b65a352fdf540b454fa4a70488dfb1f2179071196eb4183ffd'] as $f=>$sha){if(!is_readable($base.$f)||hash_file('sha256',$base.$f)!==$sha){error_log('Lora locality: unsupported 5Post source, pilot not activated');return;}}
 add_action('wp_ajax_llreg_lookup','llreg_lookup');add_action('wp_ajax_nopriv_llreg_lookup','llreg_lookup');
 add_filter('query','llreg_query');
 add_action('woocommerce_after_checkout_validation','llreg_validate',98,2);
 add_action('wp_footer','llreg_footer',95);
},101);
function llreg_footer(){if(!is_checkout()||is_wc_endpoint_url('order-pay')||is_wc_endpoint_url('order-received'))return;
 $cfg=['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('llreg_lookup')]; ?>
<style>
.llreg-hide{display:none!important}.llreg-options{display:grid;gap:4px;margin:6px 0}.llreg-options button{background:#24211d;color:#e5d6b7;border:1px solid #776744;text-align:left;padding:9px;white-space:normal;cursor:pointer}.llreg-message{margin:6px 0;font-size:14px;color:#cbb888}.llreg-wait .fivepost-button-map,.llreg-wait #ll-fivepost-map-action{display:none!important}
</style>
<script id="llreg-ui">
(function($){'use strict';if(!$)return;
const cfg=<?php echo wp_json_encode($cfg,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
const form=document.querySelector('form.checkout'),city=document.getElementById('billing_city'),state=document.getElementById('billing_state'),stateField=document.getElementById('billing_state_field');
if(!form||!city||!state||!stateField||state.tagName!=='INPUT')return;
const token=document.createElement('input');token.type='hidden';token.name='llreg_token';form.appendChild(token);
const wrap=document.createElement('div'),msg=document.createElement('div'),opts=document.createElement('div');msg.className='llreg-message';msg.setAttribute('role','status');opts.className='llreg-options';wrap.append(msg,opts);city.parentElement.appendChild(wrap);
let selected=null,seq=0,timer=null,wasActive=false,busy=false;
const norm=s=>String(s||'').trim().toLocaleLowerCase('ru').replace(/ё/g,'е').replace(/\s+/g,' ');
function active(){const el=form.querySelector('input[name^="shipping_method"]:checked')||form.querySelector('input[type=hidden][name^="shipping_method"]');return !!el&&el.value.startsWith('fivepost_shipping_method');}
function resetPoint(){['fivepost_point_id','fivepost_point_zone','fivepost_point_pay_cash','fivepost_point_pay_card','billing_address_1'].forEach(id=>{const e=document.getElementById(id);if(e)e.value='';});window._fivepost_selected_point=null;}
function update(){ $(document.body).trigger('update_checkout'); }
function visibility(){const on=active();wrap.hidden=!on;stateField.classList.toggle('llreg-hide',on);form.classList.toggle('llreg-wait',on&&(!selected||busy));if(on&&selected&&state.value!==selected.region)state.value=selected.region;}
function select(item){selected=item;city.value=item.city;state.value=item.region;token.value=item.token;opts.replaceChildren();msg.textContent=item.region;resetPoint();busy=true;visibility();update();}
async function lookup(){const version=++seq,q=city.value;opts.replaceChildren();if(norm(q).length<2){msg.textContent='Введите населённый пункт';return;}
 msg.textContent='Поиск населённого пункта…';try{const r=await fetch(cfg.url,{method:'POST',credentials:'same-origin',body:new URLSearchParams({action:'llreg_lookup',nonce:cfg.nonce,q})});const j=await r.json();if(version!==seq||!active()||norm(q)!==norm(city.value))return;if(!j.success)throw Error();const {items,truncated}=j.data;const exact=items.filter(i=>norm(i.city)===norm(q));if(exact.length===1&&!truncated){select(exact[0]);return;}msg.textContent=items.length?(truncated?'Уточните название населённого пункта':'Выберите населённый пункт'):'Не найдено. Проверьте название';for(const item of (exact.length?exact:items).slice(0,40)){const b=document.createElement('button');b.type='button';b.textContent=item.label;b.addEventListener('click',()=>select(item));opts.appendChild(b);}}
 catch(e){if(version===seq)msg.textContent='Справочник временно недоступен. Повторите ввод.';}}
function invalidate(){selected=null;token.value='';state.value='';resetPoint();busy=false;seq++;clearTimeout(timer);visibility();timer=setTimeout(lookup,300);}
city.addEventListener('input',()=>{if(active()&&(!selected||norm(city.value)!==norm(selected.city)))invalidate();});
function refresh(){const on=active();if(on&&!wasActive){wasActive=true;invalidate();}else if(!on&&wasActive){wasActive=false;seq++;clearTimeout(timer);selected=null;token.value='';busy=false;opts.replaceChildren();}visibility();}
$(document.body).on('updated_checkout',()=>{busy=false;refresh();});$(document.body).on('change','input[name^="shipping_method"]',refresh);
$.ajaxPrefilter(function(options){if(!active())return;const d=typeof options.data==='string'?new URLSearchParams(options.data):null;if(d&&d.get('action')==='fivepost_load_points'){d.set('llreg_token',selected?selected.token:'');options.data=d.toString();}});
form.addEventListener('click',e=>{if(active()&&(!selected||busy)&&e.target.closest('.fivepost-button-map,#ll-fivepost-map-action')){e.preventDefault();e.stopImmediatePropagation();city.focus();}},true);
refresh();
})(window.jQuery);
</script><?php }
