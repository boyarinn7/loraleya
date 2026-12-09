<?php
/** LoraLeya step 06: import pinned demo images into staging only. No theme edits. */
if (basename(__DIR__) !== 'test' || !is_file(__DIR__.'/wp-load.php')) { http_response_code(403); exit('Wrong installation directory'); }
require_once __DIR__.'/wp-load.php';
if (!is_user_logged_in() || !current_user_can('manage_options') || !current_user_can('upload_files') || !current_user_can('edit_pages')) { status_header(403); exit('Log in as staging administrator'); }
nocache_headers(); header('X-Robots-Tag: noindex, nofollow'); header('X-Content-Type-Options: nosniff');
const L06_COMMIT='e57bc3b33a06967dcfb7b17e23bdb0636ff15431';
const L06_META='lora_curtains_catalog_v2';
const L06_MARK='_lora_demo06_source';
$M=json_decode(<<<'META'
{"content_hash":"252de41b397f00a6818f9770d0ae8de6e9e3eb0ea72363cbab1a52387e1f78d3","title":"Готовые шторы, тюль и пошив штор на заказ | LoraLeya","description":"Готовые шторы и портьеры, тюль, декоративные наволочки и аксессуары для интерьера. Выберите ткань и оттенок или закажите пошив штор по вашим размерам.","header_hash":"c8fc8e628e7ad951e3cfe62c460ee8e89aacad8348e3f14a51b2c80cf6cd1824","front_hash":"13e8b7aace2082910f94fccac5d9d676cecff3846d4377a0b17e04b97999f1b1"}
META
,true);
$photos=json_decode(<<<'PHOTOS'
{"hero-curtains":["1c93b5abe74b6c490771215503d8ededb91d5eee",326032,1024,1536],"hero-tulle":["7f1a14a8d40c37db56b00fe020d2b0b4d5caee4d",218088,1024,1536],"velvet":["150bfbfa18eabbfd3e3082e3c4bfa856a00dbaae",255776,1086,1448],"jacquard":["79f9c321bb4c4daab2610a9d3d6f320a4a26d5d0",579490,1086,1448],"canvas":["ee798b5ad244b13acf98fb99652e793013078dc9",564392,1086,1448],"linen-look":["c40daece7b15838a94259247efc0cb24960ffc46",544806,1086,1448],"chenille":["4166c182baccfef98a2549fdab4964f43b920e39",564736,1086,1448],"tulle":["8185554a4cee2ee9acc9280c9988fbb5301c654a",182356,1023,1364],"pillow-plain":["eeb73e4c2d4a47c5b6bd85d11e7285e55e582600",379120,1254,1254],"pillow-pattern":["bd8680b76fbd0429cf06be8e5e1488ab1e70f887",518140,1254,1254],"pillow-shape":["a20ac97ccea7cb2d925c402d8d05a7c45c0c734f",274858,1254,1254],"tassels":["80f65ab7836e7508eb65dfe2954e406a7c139b43",372018,1448,1086],"magnets":["c41b0a7856e282ba8e516db96e2ce03c4eda61c3",421512,1448,1086],"eyelets":["6df62f93eb63f936752820fcd2e221cc11c45d5a",437294,1448,1086],"fringe":["fdcd0ce2cb190392556d51206db95d09ab06447b",360360,1448,1086],"atelier":["005c6eebeb3b69f47f4a7d7300d396802c86f01a",404318,1024,1536],"custom-curtains":["068643961c12909ba7473bf7d130164a739b3434",282198,1024,1536]}
PHOTOS
,true);
function l05_check($ok,$msg) { if (!$ok) throw new RuntimeException($msg); }
function l05_hash($p) { clearstatcache(true,$p); if (is_link($p)) throw new RuntimeException('Unexpected symbolic link: '.basename($p)); return is_file($p)?hash_file('sha256',$p):null; }
function l05_exists($p) { clearstatcache(true,$p); return file_exists($p)||is_link($p); }
function l05_prefix($path) {
    // Read only a literal $table_prefix assignment; never execute production configuration or print its contents.
    l05_check(is_file($path) && is_readable($path),'Production configuration unavailable for separation check');
    $raw=file_get_contents($path); l05_check(is_string($raw),'Cannot read production configuration');
    $tokens=array_values(array_filter(token_get_all($raw),static function($t){return !is_array($t)||!in_array($t[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true);}));
    $values=[];
    foreach($tokens as $i=>$t) if(is_array($t)&&$t[0]===T_VARIABLE&&$t[1]==='$table_prefix') {
        if (($tokens[$i+1]??null)==='=') {
            $v=$tokens[$i+2]??null;
            l05_check(is_array($v)&&$v[0]===T_CONSTANT_ENCAPSED_STRING&&($tokens[$i+3]??null)===';','Production prefix is not a literal');
            $value=substr($v[1],1,-1); l05_check(preg_match('/^[A-Za-z0-9_]+$/D',$value),'Unexpected production prefix'); $values[]=$value;
        } else { throw new RuntimeException('Ambiguous production prefix configuration'); }
    }
    l05_check(count($values)===1,'Cannot establish a unique production table prefix'); return $values[0];
}
function l05_guard() {
    global $wpdb;
    $root=realpath(__DIR__); $dir=$root.'/wp-content/themes/loraleya'; $prod=dirname($root).'/wp-content/themes/loraleya';
    l05_check($root&&basename($root)==='test'&&realpath(ABSPATH)===$root&&rtrim(home_url(),'/')==='https://loraleya.ru/test'&&rtrim(site_url(),'/')==='https://loraleya.ru/test','Not the expected test WordPress');
    l05_check(!is_multisite()&&get_stylesheet()==='loraleya'&&get_template()==='loraleya'&&realpath(get_stylesheet_directory())===$dir&&realpath(get_template_directory())===$dir&&realpath($dir)===$dir&&realpath(WP_CONTENT_DIR)===$root.'/wp-content','Unexpected test theme or content root');
    l05_check(is_file(dirname($root).'/wp-load.php')&&is_dir($prod)&&realpath($prod)!==$dir&&is_writable($dir)&&is_writable($root),'Cannot establish separate writable test directory');
    l05_check(get_option('show_on_front')==='page'&&(int)get_option('page_on_front')===876,'Unexpected front page configuration');
    l05_check((string)get_option('permalink_structure')!=='','Pretty permalinks not enabled');
    l05_check(class_exists('RankMath')||defined('RANK_MATH_VERSION'),'Rank Math not detected; SEO installation stopped');
    $prodPrefix=l05_prefix(dirname($root).'/wp-config.php'); $testPrefix=$wpdb->base_prefix;
    l05_check(is_string($testPrefix)&&preg_match('/^[A-Za-z0-9_]+$/D',$testPrefix)&&strcasecmp($testPrefix,$prodPrefix)!==0&&$wpdb->prefix===$testPrefix,'Cannot prove separate database table prefixes');
    // Exclude collisions among all standard WordPress tables, even if prefixes overlap as strings.
    $suffixes=['posts','postmeta','options','users','usermeta','terms','termmeta','term_taxonomy','term_relationships','comments','commentmeta','links'];
    $pt=array_map(static function($x)use($prodPrefix){return strtolower($prodPrefix.$x);},$suffixes);
    foreach($suffixes as $x) l05_check(!in_array(strtolower($testPrefix.$x),$pt,true),'Database table name collision');
    foreach(['posts','postmeta','options','users','usermeta','terms','termmeta','term_taxonomy','term_relationships','comments','commentmeta'] as $x) l05_check($wpdb->$x===$testPrefix.$x,'Unexpected mapped WordPress table');
    foreach(['home','siteurl'] as $k) {
        $v=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$k));
        l05_check(is_string($v)&&rtrim($v,'/')==='https://loraleya.ru/test','Actual test options table URL mismatch');
    }
    foreach(['front-page.php','header.php','page-curtains.php','page-individualnyy-zakaz.php'] as $f) {
        $a=$dir.'/'.$f;$b=$prod.'/'.$f;
        if(l05_exists($a)) {
            l05_check(is_file($a)&&!is_link($a)&&realpath($a)===$a&&is_writable($a),'Unsafe test file: '.$f);
            if(is_file($b)) { $sa=stat($a);$sb=stat($b);l05_check($sa&&$sb&&($sa['dev']!==$sb['dev']||$sa['ino']!==$sb['ino'])&&realpath($b)!==$a,'Shared production file: '.$f); }
            else l05_check($f==='page-curtains.php','Missing production comparison file');
        } else l05_check(false,'Missing test source: '.$f);
    }
    return [$root,$dir,$prod];
}
function l05_check_page($m) {
    $p=get_page_by_path('curtains',OBJECT,'page');
    l05_check($p&&$p->post_status==='publish'&&hash('sha256',$p->post_content)===$m['content_hash'],'Содержимое страницы отличается от шага 04. Остановка.');
    l05_check(get_post_meta($p->ID,'_lora_curtains_package',true)==='LORA-CURTAINS-SEO-2026-12-07-V1'&&get_post_meta($p->ID,'_wp_page_template',true)==='page-curtains.php','Неожиданный шаблон страницы штор');
    l05_check(get_post_meta($p->ID,'rank_math_title',true)===$m['title']&&get_post_meta($p->ID,'rank_math_description',true)===$m['description'],'SEO-метаданные отличаются от утверждённых');
    l05_check(in_array('noindex',(array)get_post_meta($p->ID,'rank_math_robots',true),true),'Отсутствует noindex тестовой страницы');
    $co=get_page_by_path('individualnyy-zakaz',OBJECT,'page');l05_check($co&&$co->ID===705&&$co->post_status==='publish'&&in_array(get_page_template_slug($co->ID),['','page-individualnyy-zakaz.php'],true),'Неожиданная страница индивидуального заказа');
}
function l06_assert($ok,$msg){l05_check($ok,$msg);}
function l06_upload_guard($root){
    $u=wp_upload_dir(null,false,true); $base=$root.'/wp-content/uploads';
    l06_assert(empty($u['error']) && realpath($base)===$base && realpath($u['basedir'])===$base && rtrim($u['baseurl'],'/')==='https://loraleya.ru/test/wp-content/uploads','Unexpected staging uploads directory');
    $prod=dirname($root).'/wp-content/uploads';
    l06_assert(realpath($prod)!==$base && is_writable($base),'Shared or nonwritable uploads directory');
    // Reject a symlink or path escape in any existing descendant of the target directory.
    $target=$u['path']; l06_assert(str_starts_with($target,$base.'/')||$target===$base,'Invalid upload target');
    for($p=$target;$p!==$base;$p=dirname($p)){
        l06_assert(!is_link($p)&&(!file_exists($p)||(is_dir($p)&&realpath($p)===$p)),'Unsafe upload target');
    }
    return $base;
}
function l06_context($m){
    [$root,$dir,$prod]=l05_guard();l05_check_page($m);
    l06_assert(l05_hash($dir.'/page-curtains.php')==='27aecf0b54f132dfedee61984f15980283f369ec2817931aae3e7a5ec7a89aa0','Step 05 curtain template differs; stop without changes');
    l06_assert(l05_hash($dir.'/page-individualnyy-zakaz.php')==='b1fdca6b92b1f4ebaaf8934406fde1ff40c8a9da3bb6881f7d321b7a28a26812','Step 05 order template differs');
    $base=l06_upload_guard($root);$p=get_page_by_path('curtains',OBJECT,'page');
    l06_assert(current_user_can('edit_post',$p->ID),'No permission to edit staging curtain page');
    return [$root,$base,(int)$p->ID];
}
function l06_marker($key,$v){return L06_COMMIT.':'.$key.':'.$v[0];}
function l06_check_bytes($b,$v){
    l06_assert(is_string($b)&&strlen($b)===$v[1]&&sha1('blob '.strlen($b)."\0".$b)===$v[0],'Git blob hash or byte length mismatch');
    $i=@getimagesizefromstring($b);l06_assert($i&&$i[0]===$v[2]&&$i[1]===$v[3]&&$i['mime']==='image/webp','Invalid WebP dimensions or type');
}
function l06_verify_attachment($id,$key,$v,$page,$base){
    l06_assert(get_post_type($id)==='attachment' && get_post_mime_type($id)==='image/webp' && (int)get_post_field('post_parent',$id)===$page && get_post_meta($id,L06_MARK,true)===l06_marker($key,$v),'Attachment is not the expected demo image: '.$key);
    $f=get_attached_file($id,true);$real=$f?realpath($f):false;
    l06_assert($real&&$real===$f&&str_starts_with($real,$base.'/')&&!is_link($f),'Attachment path outside staging uploads: '.$key);
    l06_check_bytes(file_get_contents($real),$v);
    $url=wp_get_attachment_image_url($id,'large');
    l06_assert(is_string($url)&&str_starts_with($url,'https://loraleya.ru/test/wp-content/uploads/'),'Invalid staging image URL: '.$key);
    return $url;
}
function l06_existing($key,$v,$page,$base){
    $ids=get_posts(['post_type'=>'attachment','post_status'=>'inherit','post_parent'=>$page,'numberposts'=>2,'fields'=>'ids','meta_key'=>L06_MARK,'meta_value'=>l06_marker($key,$v),'suppress_filters'=>true]);
    l06_assert(count($ids)<=1,'Duplicate demo attachment: '.$key);
    if(!$ids)return 0;$id=(int)$ids[0];l06_verify_attachment($id,$key,$v,$page,$base);return $id;
}
function l06_read_config($page,$photos,$base){
    $values=get_post_meta($page,L06_META,false);l06_assert(count($values)<=1,'Multiple catalog metadata values; stop');
    $raw=$values[0]??'';
    if($raw==='')$config=[];
    elseif(is_string($raw)){$config=json_decode($raw,true);l06_assert(is_array($config)&&json_last_error()===JSON_ERROR_NONE,'Invalid catalog JSON; stop');}
    else{l06_assert(is_array($raw),'Unexpected catalog type; stop');$config=$raw;}
    $map=$config['photos']??[];l06_assert(is_array($map),'Invalid photos map');
    foreach($photos as $key=>$v){if(!empty($map[$key])){l06_assert(is_numeric($map[$key])&&(int)$map[$key]>0,'Invalid existing photo: '.$key);l06_verify_attachment((int)$map[$key],$key,$v,$page,$base);}}
    return [$raw,$config,count($values)===1];
}
function l06_import($key,$v,$page,$base){
    $id=l06_existing($key,$v,$page,$base);if($id)return [$id,'REUSED'];
    $url='https://raw.githubusercontent.com/boyarinn7/loraleya/'.L06_COMMIT.'/visual-content/curtains/webp/'.$key.'.webp';
    $r=wp_safe_remote_get($url,['timeout'=>25,'redirection'=>0,'limit_response_size'=>$v[1]+1,'headers'=>['Accept'=>'application/octet-stream']]);
    l06_assert(!is_wp_error($r),'Git download failed: '.(is_wp_error($r)?$r->get_error_message():''));
    l06_assert(wp_remote_retrieve_response_code($r)===200,'Git HTTP '.wp_remote_retrieve_response_code($r));
    $b=wp_remote_retrieve_body($r);l06_check_bytes($b,$v);
    require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';
    $name='lora-demo06-'.$key.'.webp';$tmp=wp_tempnam($name);l06_assert(is_string($tmp)&&is_file($tmp),'Cannot create temporary file');
    try{
        l06_assert(file_put_contents($tmp,$b,LOCK_EX)===strlen($b),'Cannot write temporary image');
        $id=media_handle_sideload(['name'=>$name,'tmp_name'=>$tmp],$page,'LoraLeya — демонстрационное изображение: '.$key,['post_title'=>'LoraLeya demo — '.$key,'post_content'=>'Демонстрационное изображение. Не фотография реального товара.','post_excerpt'=>'Демонстрационное изображение','post_date'=>current_time('mysql')]);
        l06_assert(!is_wp_error($id)&&is_int($id)&&$id>0,'Media import failed: '.(is_wp_error($id)?$id->get_error_message():''));
        l06_assert(add_post_meta($id,L06_MARK,l06_marker($key,$v),true),'Cannot tag imported image; inspect Media Library before retry');
        l06_verify_attachment($id,$key,$v,$page,$base);
        return [$id,'IMPORTED'];
    }finally{if(is_file($tmp))@unlink($tmp);}
}
function l06_connect($page,$photos,$base){
    [$raw,$config,$exists]=l06_read_config($page,$photos,$base);$map=$config['photos']??[];$urls=[];
    foreach($photos as $key=>$v){$id=l06_existing($key,$v,$page,$base);l06_assert($id>0,'Image missing: '.$key);l06_assert(empty($map[$key])||(int)$map[$key]===$id,'Existing photo conflict: '.$key);$map[$key]=$id;$urls[$key]=l06_verify_attachment($id,$key,$v,$page,$base);}
    $config['photos']=$map;$json=wp_json_encode($config,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);l06_assert(is_string($json),'Cannot encode catalog');
    // Check latest metadata before the sole mapping write, preserving items and other keys.
    [$raw2,$c2,$exists2]=l06_read_config($page,$photos,$base);l06_assert($raw===$raw2&&$exists===$exists2,'Concurrent metadata change');
    if($exists){if($raw!==$json){$ok=update_post_meta($page,L06_META,wp_slash($json),$raw);l06_assert($ok!==false,'Catalog update failed or concurrent change');}}
    else{l06_assert(add_post_meta($page,L06_META,wp_slash($json),true)!==false,'Catalog creation failed or concurrent change');}
    [$after,$check]=l06_read_config($page,$photos,$base);l06_assert($check===$config,'Catalog readback mismatch');
    clean_post_cache($page);return $urls;
}
function l06_http_verify($urls){
    $r=wp_safe_remote_get(home_url('/curtains/?lora06_verify='.time()),['timeout'=>15,'redirection'=>0,'limit_response_size'=>2097152,'headers'=>['Cache-Control'=>'no-cache']]);
    if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200||!class_exists('DOMDocument'))return ['status'=>'NOT_VERIFIED','count'=>0,'message'=>'HTTP/DOM check unavailable; open the page manually'];
    $d=new DOMDocument();$old=libxml_use_internal_errors(true);try{$ok=$d->loadHTML('<?xml encoding="UTF-8">'.wp_remote_retrieve_body($r),LIBXML_NONET);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}if(!$ok)return ['status'=>'NOT_VERIFIED','count'=>0,'message'=>'HTML parse failed'];
    $x=new DOMXPath($d);$actual=[];foreach($x->query('//*[@id="ll05-page"]//img[@src and not(ancestor::dialog)]') as $img)$actual[]=$img->getAttribute('src');
    $missing=[];foreach($urls as $key=>$url)if(!in_array($url,$actual,true))$missing[]=$key;
    $count=count($urls)-count($missing);return ['status'=>$count===17?'PASS':'NOT_VERIFIED','count'=>$count,'message'=>$missing?'Missing exact src (possibly cache or optimization): '.implode(', ',$missing):'17 expected image URLs in rendered HTML'];
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    $lock=null;$locked=false;$response=null;
    try{
        l06_assert(check_ajax_referer('lora-step-06','nonce',false)!==false,'Invalid nonce');
        [$root,$base,$page]=l06_context($M);$lp=$root.'/.lora-step-06.lock';l06_assert(!is_link($lp),'Unsafe lock path');$lock=fopen($lp,'c');$locked=is_resource($lock)&&flock($lock,LOCK_EX|LOCK_NB);l06_assert($locked,'Another import is running');
        l06_read_config($page,$photos,$base);
        $action=is_string($_POST['action']??null)?$_POST['action']:'';
        if($action==='import'){$key=is_string($_POST['key']??null)?$_POST['key']:'';l06_assert(isset($photos[$key]),'Invalid image key');[$id,$status]=l06_import($key,$photos[$key],$page,$base);$response=['key'=>$key,'id'=>$id,'status'=>$status,'git_blob'=>'PASS'];}
        elseif($action==='connect'){$urls=l06_connect($page,$photos,$base);$response=['mapping'=>'PASS','count'=>count($urls),'http'=>l06_http_verify($urls),'page'=>home_url('/curtains/')];}
        else throw new RuntimeException('Invalid action');
    }catch(Throwable $e){$response=['error'=>$e->getMessage()];}finally{if($locked)flock($lock,LOCK_UN);if(is_resource($lock))fclose($lock);}
    wp_send_json($response,isset($response['error'])?400:200);
}
$ready=false;$error='';try{[$root,$base,$page]=l06_context($M);l06_read_config($page,$photos,$base);$ready=true;}catch(Throwable $e){$error=$e->getMessage();}
header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>LoraLeya — шаг 06</title><style>body{background:#161512;color:#e8e0d0;font:16px/1.6 system-ui,sans-serif;max-width:850px;margin:40px auto;padding:0 20px}button{background:#c5a55a;color:#161512;border:0;padding:14px 20px;font:inherit;cursor:pointer}button:disabled{opacity:.5;cursor:default}pre{white-space:pre-wrap;background:#22211e;padding:16px}a{color:#d8bc7d}progress{width:100%;height:18px}code{overflow-wrap:anywhere}</style></head><body>
<h1>Шаг 06 — демонстрационные фотографии</h1><p>17 WebP из закреплённого коммита Git. Импорт в медиатеку тестового сайта, затем подключение всех фотографий к странице штор. Шаблон и товары не изменяются.</p><p><code><?php echo esc_html(L06_COMMIT); ?></code></p>
<?php if(!$ready): ?><pre>HOLD: <?php echo esc_html($error); ?></pre><?php else: ?>
<p>STAGING_GUARD=PASS. Существующие фотографии проверены; неподтверждённые изображения не будут перезаписаны.</p><button id="start">Загрузить 17 фотографий</button><progress id="progress" max="17" value="0"></progress><pre id="log">Готово к запуску.</pre><p><a id="page" href="<?php echo esc_url(home_url('/curtains/')); ?>" target="_blank" rel="noopener">Открыть страницу штор</a></p>
<script>
'use strict';const keys=<?php echo wp_json_encode(array_keys($photos),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;const nonce=<?php echo wp_json_encode(wp_create_nonce('lora-step-06')); ?>;const start=document.getElementById('start'),log=document.getElementById('log'),progress=document.getElementById('progress');function line(s){log.textContent+=s+'\n';}async function request(action,key){const body=new URLSearchParams({action,nonce,key:key||''});const r=await fetch(location.pathname,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body});let j;try{j=await r.json();}catch(e){throw Error('Сервер вернул не JSON: HTTP '+r.status);}if(!r.ok||j.error)throw Error(j.error||('HTTP '+r.status));return j;}start.addEventListener('click',async()=>{start.disabled=true;log.textContent='';progress.value=0;try{for(const key of keys){const j=await request('import',key);line(j.key+' — '+j.status+' / GIT_BLOB='+j.git_blob+' / ID='+j.id);progress.value++;}const j=await request('connect');line('\nPHOTOS_CONNECTED='+j.count+'/17');line('MAPPING_READBACK='+j.mapping);line('HTML_CHECK='+j.http.status+' ('+j.http.count+'/17)');line(j.http.message);line('VISUAL_CHECK=PENDING_OWNER');line('Откройте страницу штор и обновите её Ctrl+F5.');}catch(e){line('\nHOLD: '+e.message);line('Повторный запуск использует ранее успешно импортированные изображения. Если ошибка касается медиафайла или конфликта, сначала пришлите результат исполнителю.');}finally{start.disabled=false;}});
</script><?php endif; ?><p>После проверки установщик и пустой файл блокировки <code>.lora-step-06.lock</code> подлежат удалению. Не запускать на боевом сайте.</p></body></html>
