<?php
/** Manual operator UI. No automatic cycle or implicit publication. */
function lls1_admin_menu(): void {
    add_submenu_page('woocommerce','Справочник 5Post','Справочник 5Post','manage_woocommerce','lls1-manual','lls1_admin_page');
}
function lls1_admin_policy(): array {
    global $wpdb;
    try{
        $settings=lls1_wp_settings();
        $raw=$wpdb->get_var("SELECT option_value FROM wpstg0_options WHERE option_name='ll_delivery_sync_state_v2'");
        if($wpdb->last_error||!is_string($raw))return lls1_policy(null,time());
        return lls1_wp_policy_for_source(json_decode($raw,true,32,JSON_THROW_ON_ERROR),time(),$settings['binding']);
    }catch(Throwable $e){return lls1_policy(null,time());}
}
function lls1_admin_notice(): void {
    if(!lls1_wp_scope()||!current_user_can('manage_woocommerce'))return;
    $p=lls1_admin_policy();
    if($p['notice']==='OK'){
        $status=lls1_notice_status();
        $last=$status['heartbeat']??null;
        if(is_int($last)&&$last<=time()&&time()-$last<=3600)return;
        echo '<div class="notice notice-warning"><p>5Post. Независимый контроль уведомлений не подтверждён.</p></div>';
        return;
    }
    $msg=$p['mode']==='UNSAFE'?'Целостность справочника 5Post не подтверждена.':
        ($p['mode']==='DEGRADED'?'Справочник 5Post требует обновления. Проверяйте ПВЗ заказов перед отправкой.':'Пора обновить справочник 5Post.');
    if(function_exists('lls1_notice_status')){
        $details=lls1_notice_status();
        if(($details['failures']??0)>=3)$msg.=' Достигнут предел неудачных циклов. Требуется внимание администратора.';
        if(is_int($details['failures']??null))$msg.=' Неудачных циклов: '.$details['failures'].'.';
        if(is_int($details['verified_at']??null))$msg.=' Последняя проверка: '.wp_date('d.m.Y H:i',$details['verified_at']).'.';
        if(!is_int($details['heartbeat']??null)||time()-$details['heartbeat']>3600)$msg.=' Независимый контроль уведомлений не подтверждён.';
        foreach($details['channel']??[] as $entry)if(in_array($entry['result']??null,['FAILED','RESERVED'],true)){$msg.=' Канал уведомлений требует проверки.';break;}
    }
    echo '<div class="notice notice-warning"><p>'.esc_html($msg).' <a href="'.esc_url(admin_url('admin.php?page=lls1-manual')).'">Справочник 5Post</a>.</p></div>';
}
function lls1_admin_page(): void {
    if(!lls1_wp_scope()||!current_user_can('manage_woocommerce'))return;
    $config=['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('lls1_manual_sync')];
    echo '<div class="wrap"><h1>Справочник 5Post — один обход</h1><p>Загрузка ведётся отдельно от рабочей базы. Изменения публикуются только после проверки.</p>';
    echo '<p id="lls1-status" role="status" aria-live="polite">Чтение состояния…</p><p id="lls1-progress" role="status" aria-live="polite"></p>';
    echo '<p><button class="button" id="lls1-setup" disabled>Подготовить временную таблицу</button> <button class="button" id="lls1-status-btn">Проверить состояние</button> <button class="button button-primary" id="lls1-start" disabled>Скачать / продолжить</button> <button class="button" id="lls1-abandon" disabled>Завершить прерванный цикл как неудачный</button></p>';
    echo '<div id="lls1-review" hidden><h2>Проверка изменений перед публикацией</h2><pre id="lls1-delta"></pre><p>Убедитесь, что изменения объяснимы и действующий тариф сохранён. При сомнении не публикуйте.</p><button class="button button-primary" id="lls1-confirm">Подтвердить и применить</button></div></div>';
    echo '<script>(function(){const c='.wp_json_encode($config,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';';
    echo <<<'JS'
const el=id=>document.getElementById("lls1-"+id);
let state=null,token=null,approval=null,busy=false;
const pause=s=>new Promise(r=>setTimeout(r,Math.max(1,s)*1000));
function buttons(){
  el("setup").disabled=busy||state!==null;
  el("status-btn").disabled=busy;
  el("start").disabled=busy||!state||(state.cooldown_until>Date.now()/1000)||(state.phase==="LOADING"&&(!token||state.inflight||state.expired));
  el("abandon").disabled=busy||!state||state.phase!=="LOADING"||!token||state.inflight;
  el("confirm").disabled=busy||!approval;
}
async function ask(action,extra={}){
  const r=await fetch(c.ajax,{method:"POST",credentials:"same-origin",body:new URLSearchParams({action:"lls1_"+action,nonce:c.nonce,...extra})});
  let j;try{j=await r.json();}catch(e){throw Error("HTTP "+r.status+" — ответ не подтверждён");}
  if(!r.ok||!j.success)throw Error(j.data?.code||"Ошибка запроса");
  return j.data;
}
async function status(){
  state=null;token=null;approval=null;el("review").hidden=true;
  const r=await ask("status");state=r;token=r.token;
  const time=r.verified_at?new Date(r.verified_at*1000).toLocaleString():"не подтверждено";
  el("status").textContent="Состояние: "+r.policy.mode+"; цикл: "+r.phase+"; ошибок: "+r.failures+"; последнее подтверждение: "+time+(r.inflight?"; прерванный запрос — требуется подтверждённая остановка процесса на хостинге":"")+(r.expired?"; истёк срок цикла":"")+(r.cooldown_until>Date.now()/1000?"; провайдер ограничивает новый запуск":"");
  buttons();
}
async function publish(id){
  const r=await ask("publish",{token,...(id?{approval:id}:{})});
  if(r.review){
    approval=r.review.approval;const d=r.review.delta;
    el("delta").textContent="Было: "+d.old_count+"\nСтало: "+d.new_count+"\nДобавлено: "+d.added+"\nУдалено: "+d.removed+"\nИзменено: "+d.changed+"\nДействующий тариф: "+r.review.required+"\nТарифы: "+r.review.tariffs.join(", ");
    el("review").hidden=false;el("progress").textContent="Ожидает подтверждения.";
  }else if(r.published){
    await status();el("progress").textContent="Справочник проверен и опубликован.";
  }else throw Error("Неизвестный результат публикации");
}
async function run(){
  if(!state)throw Error("Сначала проверьте состояние");
  if(state.phase!=="LOADING"){const reviewed=state.failures>=3;if(reviewed&&!window.confirm("Причины трёх неудачных циклов проверены? Подтвердите новый ручной запуск."))return;const r=await ask("begin",reviewed?{reviewed_failures:"yes"}:{});token=r.token;}
  else if(state.sealed){await publish(null);return;}
  for(let i=0;i<500;i++){
    const r=await ask("step",{token});
    if(r.failed){await status();throw Error(r.code||"Цикл завершён с ошибкой");}
    if(r.wait>0){el("progress").textContent="Пауза: "+r.wait+" с."+(r.code?" "+r.code:"");await pause(r.wait+1);continue;}
    el("progress").textContent="Получено страниц: "+r.next+" / "+r.total;
    if(r.sealed){state.sealed=true;await publish(null);return;}
    await pause(5);
  }
  throw Error("Достигнут предел шагов. Проверьте состояние.");
}
async function act(fn){
  if(busy)return;busy=true;buttons();
  try{await fn();}catch(e){el("progress").textContent=e.message+". Проверьте состояние, не запускайте повтор вслепую.";}
  finally{busy=false;buttons();}
}
el("setup").onclick=()=>act(async()=>{await ask("setup");await status();});
el("status-btn").onclick=()=>act(status);
el("start").onclick=()=>act(run);
el("confirm").onclick=()=>act(()=>publish(approval));
el("abandon").onclick=()=>act(async()=>{if(!window.confirm("Прервать цикл без публикации?"))return;await ask("abandon",{token});await status();});
act(status);
JS;
    echo '})();</script>';
}
