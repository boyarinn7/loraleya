<?php
/** LoraLeya step 07: import pinned modal demo photos and swatches into staging only. No theme edits. */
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

const L07_COMMIT='7bcb482a1e0201a7b866913e505fd19f102d117f';
const L07_MARK='_lora_demo07_source';
$modal_files=json_decode(<<<'FILES'
{"velvet-plain-emerald.webp":["e4de5888c8145ac830dcd8b38faa9d70de6f8f9a",158794,1086,1448,"cfa063da98e8153d61617c9d8d318a1cf51f0aaf79f5d0952a1fb4e11d039add"],"velvet-plain-emerald-swatch.webp":["a81523d88884b22528e3d7a5e859a4a8b0d8854a",12012,256,256,"a2e72da3a33fcedede9eeb39efce4c38b1da38414d8ec6566d8bf231d4d4f252"],"velvet-plain-burgundy.webp":["b0a3d2415d0fe5bb3f39273bdcf1a03bd8754a96",127546,1086,1448,"e4a205b2a007dc44b37ee4340d8cee4ba57633bbff6e973717f4a1a497c49516"],"velvet-plain-burgundy-swatch.webp":["4ab5ebf500e8c6389126e608e8ba6418f7ebaa31",10592,256,256,"022e4faa4edad529c284404e77dc69feb040c7c4027865f97373a8ea3f1d391d"],"velvet-pattern-beige.webp":["05cc773e0c6f91c1101bbbfc775b63aabc5c5835",244810,1086,1448,"7ec8998d6940a01558eb80dd92ef13a3448288ab276eb04cdf65a7bee980d137"],"velvet-pattern-beige-swatch.webp":["2b6f4fddffaf89a9e6b0509b59aece2741b22ff9",22352,256,256,"f7d00a3b4762af9bb878f2e7fdc35f8840ee2d89d2196a655f073888371c5792"],"velvet-pattern-graphite.webp":["f27bbeb012871a9b3964c09753df73c1090cffea",222008,1086,1448,"264017b3bf71ef6edb469a2acb40e36e0ba86f28088138d2e04b1b4801b0da7e"],"velvet-pattern-graphite-swatch.webp":["7305d42e626133990983ca6c60d37fa3ede80199",19202,256,256,"cccd29d6130c9052f0c03dcccb39110a01f2aaaeefc25b88dad0ce5f5bfd8c0e"],"tulle-mesh-white.webp":["2e0f615cdfd71d8b9efca311de9e43a56c95a1a9",482050,1086,1448,"08954a6673545ca79d6a1acc9625f34935e8e7cba7c2ba07fa4c93d5ec4ec948"],"tulle-mesh-white-swatch.webp":["5ce8f31d4c4842309af575f34c2cc077b0e69463",23646,256,256,"6c5027b626dba83c9fe017b22a5ab2806881ca31d166d9a7ac2348f1fe72cae8"],"tulle-mesh-milk.webp":["1e98ca6d45852d53bde3b2aa4118be8c76e32cb6",521476,1086,1448,"a43b5c3f53b4f7d3ef1573fea38d4c428352a69bd7bd7196f2b264b28ff41b5f"],"tulle-mesh-milk-swatch.webp":["692e2328e7e04bb0ce4e8a37e23cb6da46aafd63",23070,256,256,"28deb087e9cfff37fed9825f1ae28c50b94889b0b6b247e438994690cca59ae9"],"tulle-linen-cream.webp":["99ea420124bc481a07dd07ee00950e9858649daf",296370,1086,1448,"a2f0e2a1df00f372e0a9e419453e7a03a14fc00f16ee9958f8154b490f0b2fe6"],"tulle-linen-cream-swatch.webp":["7ee52c0337718605ce8fd9aabc94e8ced059462a",20918,256,256,"96326ac06d33c25d3dc01e3d0e052ef82ff3143134bdebfc26b993ecdca4fabc"],"tulle-linen-beige.webp":["7ba70adc0e0e33449adb4d207cfa1131073fc0b3",377346,1086,1448,"b3420d1f0934417420794f998a4d77485c28f0ef7254c325d817cb5e05c2e42d"],"tulle-linen-beige-swatch.webp":["11df9102e40df34d316e40b656fb4b08e95ed570",28060,256,256,"bbcd92808abe5475977bac458e84b61b44d929f4b745a95ad57f06e71858c919"],"tulle-embroidered-white.webp":["d09bad8557ceb8ce417ba7046dc1c62509a5b852",194494,1086,1448,"0ead61000c07e40ce61ced23e277b6d101ae5eb40b088cc01b5c49db81765942"],"tulle-embroidered-white-swatch.webp":["a78ac329af555af33ee8aa9f67cec3395d42a9a4",20558,256,256,"ae47c873b803b5384098fc621ded86a87f07e613351c61a538c993d294f9bf5e"],"tulle-embroidered-champagne.webp":["73a8a1cfd1a094a776e7bd7e071acfc2dc066e41",255080,1086,1448,"dce2c3a551ee0f32e0eea61961e922af99ec57d2d5ace1b4932f79f67015a891"],"tulle-embroidered-champagne-swatch.webp":["e8ef131e6a92c0a19819812458ec40a6e30a5d05",28578,256,256,"f903a65de6077351225880e280a8a9e0dc93d05c23db26664f836dc5dc79c3b1"],"tulle-colored-powder.webp":["9b85ac083afde47a9ce46cccde955e980d15f58b",211032,1086,1448,"998dc449120d56338ecc8a0b92ff207833759aa62e324ff433be2d941d15613a"],"tulle-colored-powder-swatch.webp":["05aa601998efe4a6faee254af41fe994bd93ef2f",15274,256,256,"f01f44852a3d8d51d6895f57027a5fb7136864aa106cd465df93dcc994a2450f"],"tulle-colored-sage.webp":["dab1b825d103ba5bb5c03f8121525e42e4eb9588",331608,1086,1448,"b146f28f14592c88890d45230294d35b5dceb1db67011f3aaa899dd7a09a451f"],"tulle-colored-sage-swatch.webp":["027532ac51d5c56d9011d8bf1b1fd58a805ca0d2",13466,256,256,"6bf83703505ab13b41b8c249de78dc5b39e73b1b50776b764123408ee0398709"]}
FILES
,true);
$modal_rows=json_decode(<<<'ROWS'
[["velvet","plain","Изумрудный","velvet-plain-emerald.webp","velvet-plain-emerald-swatch.webp"],["velvet","plain","Бордовый","velvet-plain-burgundy.webp","velvet-plain-burgundy-swatch.webp"],["velvet","pattern","Бежевый","velvet-pattern-beige.webp","velvet-pattern-beige-swatch.webp"],["velvet","pattern","Графитовый","velvet-pattern-graphite.webp","velvet-pattern-graphite-swatch.webp"],["tulle","mesh","Белый","tulle-mesh-white.webp","tulle-mesh-white-swatch.webp"],["tulle","mesh","Молочный","tulle-mesh-milk.webp","tulle-mesh-milk-swatch.webp"],["tulle","linen-look","Кремовый","tulle-linen-cream.webp","tulle-linen-cream-swatch.webp"],["tulle","linen-look","Бежевый","tulle-linen-beige.webp","tulle-linen-beige-swatch.webp"],["tulle","embroidered","Белый","tulle-embroidered-white.webp","tulle-embroidered-white-swatch.webp"],["tulle","embroidered","Шампань","tulle-embroidered-champagne.webp","tulle-embroidered-champagne-swatch.webp"],["tulle","colored","Пудровый","tulle-colored-powder.webp","tulle-colored-powder-swatch.webp"],["tulle","colored","Шалфейный","tulle-colored-sage.webp","tulle-colored-sage-swatch.webp"]]
ROWS
,true);
function l07_marker($key,$v){return L07_COMMIT.':'.$key.':'.$v[0];}
function l07_check_bytes($b,$v){
    l06_assert(is_string($b)&&strlen($b)===$v[1]&&sha1('blob '.strlen($b)."\0".$b)===$v[0]&&hash('sha256',$b)===$v[4],'Git blob hash or byte length mismatch');
    $i=@getimagesizefromstring($b);l06_assert($i&&$i[0]===$v[2]&&$i[1]===$v[3]&&$i['mime']==='image/webp','Invalid WebP dimensions or type');
}
function l07_verify_attachment($id,$key,$v,$page,$base){
    l06_assert(get_post_type($id)==='attachment' && get_post_mime_type($id)==='image/webp' && (int)get_post_field('post_parent',$id)===$page && get_post_meta($id,L07_MARK,true)===l07_marker($key,$v),'Attachment is not the expected demo image: '.$key);
    $f=get_attached_file($id,true);$real=$f?realpath($f):false;
    l06_assert($real&&$real===$f&&str_starts_with($real,$base.'/')&&!is_link($f),'Attachment path outside staging uploads: '.$key);
    l07_check_bytes(file_get_contents($real),$v);
    $url=wp_get_attachment_image_url($id,str_ends_with($key,'-swatch.webp')?'thumbnail':'large');
    l06_assert(is_string($url)&&str_starts_with($url,'https://loraleya.ru/test/wp-content/uploads/'),'Invalid staging image URL: '.$key);
    return $url;
}
function l07_existing($key,$v,$page,$base){
    $ids=get_posts(['post_type'=>'attachment','post_status'=>'inherit','post_parent'=>$page,'numberposts'=>2,'fields'=>'ids','meta_key'=>L07_MARK,'meta_value'=>l07_marker($key,$v),'suppress_filters'=>true]);
    l06_assert(count($ids)<=1,'Duplicate demo attachment: '.$key);
    if(!$ids)return 0;$id=(int)$ids[0];l07_verify_attachment($id,$key,$v,$page,$base);return $id;
}
function l07_import($key,$v,$page,$base){
    $id=l07_existing($key,$v,$page,$base);if($id)return [$id,'REUSED'];
    $url='https://raw.githubusercontent.com/boyarinn7/loraleya/'.L07_COMMIT.'/visual-content/curtains/modal/'.$key;
    $r=wp_safe_remote_get($url,['timeout'=>25,'redirection'=>0,'limit_response_size'=>$v[1]+1,'headers'=>['Accept'=>'application/octet-stream']]);
    l06_assert(!is_wp_error($r),'Git download failed: '.(is_wp_error($r)?$r->get_error_message():''));
    l06_assert(wp_remote_retrieve_response_code($r)===200,'Git HTTP '.wp_remote_retrieve_response_code($r));
    $b=wp_remote_retrieve_body($r);l07_check_bytes($b,$v);
    require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';
    $name='lora-demo07-'.$key;$tmp=wp_tempnam($name);l06_assert(is_string($tmp)&&is_file($tmp),'Cannot create temporary file');
    try{
        l06_assert(file_put_contents($tmp,$b,LOCK_EX)===strlen($b),'Cannot write temporary image');
        $id=media_handle_sideload(['name'=>$name,'tmp_name'=>$tmp],$page,'LoraLeya — демонстрационное изображение: '.$key,['post_title'=>'LoraLeya demo — '.$key,'post_content'=>'Демонстрационное изображение. Не фотография реального товара.','post_excerpt'=>'Демонстрационное изображение','post_date'=>current_time('mysql')]);
        l06_assert(!is_wp_error($id)&&is_int($id)&&$id>0,'Media import failed: '.(is_wp_error($id)?$id->get_error_message():''));
        l06_assert(add_post_meta($id,L07_MARK,l07_marker($key,$v),true),'Cannot tag imported image; inspect Media Library before retry');
        l07_verify_attachment($id,$key,$v,$page,$base);
        return [$id,'IMPORTED'];
    }finally{if(is_file($tmp))@unlink($tmp);}
}
function l07_expected($rows,$files,$page,$base,$required=false){
    $items=[];$urls=[];$ids=[];
    foreach($rows as [$item,$group,$name,$photo,$swatch]){
        $pi=l07_existing($photo,$files[$photo],$page,$base);$si=l07_existing($swatch,$files[$swatch],$page,$base);
        if($required)l06_assert($pi&&$si,'Missing pair: '.$photo);
        $items[$item][$group][]=['name'=>$name,'photo_id'=>$pi,'swatch_id'=>$si];
        if($pi&&$si){$urls[$item][$group][]=['name'=>$name,'photo'=>l07_verify_attachment($pi,$photo,$files[$photo],$page,$base),'swatch'=>l07_verify_attachment($si,$swatch,$files[$swatch],$page,$base)];$ids[]=$pi;$ids[]=$si;}
    }
    if($required)l06_assert(count(array_unique($ids))===24,'Expected 24 distinct attachments');
    return [$items,$urls];
}
function l07_read($page,$photos,$base,$rows,$files){
    [$raw,$config,$exists]=l06_read_config($page,$photos,$base);
    l06_assert($exists&&is_string($raw),'Step 06 catalog JSON missing');
    foreach($photos as $key=>$v)l06_assert(!empty($config['photos'][$key]),'Missing step 06 image: '.$key);
    $items=$config['items']??[];l06_assert(is_array($items),'Invalid items map');
    // Never overwrite actual goods or foreign data. A previously completed installation is reusable.
    $wanted=[];foreach($rows as [$item,$group,$name,$photo,$swatch])$wanted[$item][$group]=true;
    $existing=null;
    foreach($wanted as $item=>$groups){
        $current=$items[$item]??[];l06_assert(is_array($current),'Invalid existing item: '.$item);
        foreach($groups as $g=>$_){
            $value=$current[$g]??[];l06_assert(is_array($value),'Invalid existing group: '.$item.'/'.$g);
            if($value!==[]){if($existing===null)[$existing]=l07_expected($rows,$files,$page,$base,true);l06_assert($value===$existing[$item][$g],'Existing non-demo data conflict: '.$item.'/'.$g);}
        }
    }
    return [$raw,$config];
}
function l07_connect($page,$photos,$base,$rows,$files){
    [$raw,$config]=l07_read($page,$photos,$base,$rows,$files);[$expected,$urls]=l07_expected($rows,$files,$page,$base,true);
    $before=$config;$items=$config['items']??[];
    foreach($expected as $item=>$groups){if(!isset($items[$item]))$items[$item]=[];foreach($groups as $g=>$variants)$items[$item][$g]=$variants;}
    $config['items']=$items;
    $json=wp_json_encode($config,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);l06_assert(is_string($json),'Cannot encode catalog');
    [$latest,$latestConfig]=l07_read($page,$photos,$base,$rows,$files);l06_assert($latest===$raw&&$latestConfig===$before,'Concurrent catalog change');
    if($config!==$before)l06_assert(update_post_meta($page,L06_META,wp_slash($json),$raw)!==false,'Catalog update failed or concurrent change');
    [$after,$check]=l07_read($page,$photos,$base,$rows,$files);l06_assert($check===$config&&$check['photos']===$before['photos'],'Catalog readback or base photo mismatch');
    clean_post_cache($page);return $urls;
}
function l07_http_verify($urls){
    $r=wp_safe_remote_get(home_url('/curtains/?lora07_verify='.time()),['timeout'=>15,'redirection'=>0,'limit_response_size'=>2097152,'headers'=>['Cache-Control'=>'no-cache']]);
    if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200||!class_exists('DOMDocument'))return ['status'=>'NOT_VERIFIED','count'=>0,'cart'=>'NOT_VERIFIED','message'=>'HTTP/DOM check unavailable; open page manually'];
    $d=new DOMDocument();$old=libxml_use_internal_errors(true);try{$ok=$d->loadHTML('<?xml encoding="UTF-8">'.wp_remote_retrieve_body($r),LIBXML_NONET);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}
    if(!$ok)return ['status'=>'NOT_VERIFIED','count'=>0,'cart'=>'NOT_VERIFIED','message'=>'HTML parse failed'];
    $x=new DOMXPath($d);$data=json_decode($x->query('//*[@id="ll05-data"]')->item(0)?->textContent??'',true);$count=0;$missing=[];
    foreach($urls as $item=>$groups){$actual=[];foreach(($data[$item]['groups']??[]) as $g)$actual[$g['id']]=$g['variants'];foreach($groups as $g=>$variants){foreach($variants as $i=>$v){$a=$actual[$g][$i]??[];if(($a['name']??null)===$v['name']&&($a['photo']??null)===$v['photo']&&($a['swatch']??null)===$v['swatch'])$count++;else $missing[]=$item.'/'.$g.'/'.$v['name'];}}}
    $cart=$x->query('//button[contains(@class,"ll05-buy") and @disabled]')->length===1?'PASS':'FAIL';
    return ['status'=>$count===12&&$cart==='PASS'?'PASS':'NOT_VERIFIED','count'=>$count,'cart'=>$cart,'message'=>$missing?'Missing pairs (possibly cache): '.implode(', ',$missing):'12 pairs present in rendered modal JSON; browser clicks require manual verification'];
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    $lock=null;$locked=false;$response=null;
    try{
        l06_assert(check_ajax_referer('lora-step-07','nonce',false)!==false,'Invalid nonce');
        [$root,$base,$page]=l06_context($M);$lp=$root.'/.lora-step-07.lock';l06_assert(!is_link($lp),'Unsafe lock path');$lock=fopen($lp,'c');$locked=is_resource($lock)&&flock($lock,LOCK_EX|LOCK_NB);l06_assert($locked,'Another import is running');
        l07_read($page,$photos,$base,$modal_rows,$modal_files);
        $action=is_string($_POST['action']??null)?$_POST['action']:'';
        if($action==='import'){$key=is_string($_POST['key']??null)?$_POST['key']:'';l06_assert(isset($modal_files[$key]),'Invalid file name');[$id,$status]=l07_import($key,$modal_files[$key],$page,$base);$response=['key'=>$key,'id'=>$id,'status'=>$status,'hash'=>'PASS'];}
        elseif($action==='connect'){$urls=l07_connect($page,$photos,$base,$modal_rows,$modal_files);$response=['mapping'=>'PASS','count'=>12,'http'=>l07_http_verify($urls)];}
        else throw new RuntimeException('Invalid action');
    }catch(Throwable $e){$response=['error'=>$e->getMessage()];}finally{if($locked)flock($lock,LOCK_UN);if(is_resource($lock))fclose($lock);}
    wp_send_json($response,isset($response['error'])?400:200);
}
$ready=false;$error='';try{[$root,$base,$page]=l06_context($M);l07_read($page,$photos,$base,$modal_rows,$modal_files);$ready=true;}catch(Throwable $e){$error=$e->getMessage();}
header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>LoraLeya — шаг 07</title><style>body{background:#161512;color:#e8e0d0;font:16px/1.6 system-ui,sans-serif;max-width:850px;margin:40px auto;padding:0 20px}button{background:#c5a55a;color:#161512;border:0;padding:14px 20px;font:inherit;cursor:pointer}button:disabled{opacity:.5;cursor:default}pre{white-space:pre-wrap;background:#22211e;padding:16px}a{color:#d8bc7d}progress{width:100%;height:18px}code{overflow-wrap:anywhere}</style></head><body>
<h1>Шаг 07 — демонстрационные палитры</h1><p>Бархат: 4 варианта. Тюль: 8 вариантов. 12 фото и 12 образцов из Git. Данные не подтверждают реальный ассортимент. 17 фотографий страницы и шаблоны сохраняются. Покупки не активируются.</p><p><code><?php echo esc_html(L07_COMMIT); ?></code></p>
<?php if(!$ready): ?><pre>HOLD: <?php echo esc_html($error); ?></pre><?php else: ?>
<p>STAGING_GUARD=PASS. Исходные фотографии проверены. Посторонние данные не перезаписываются.</p><button id="start">Подключить палитры бархата и тюля</button><progress id="progress" max="24" value="0"></progress><pre id="log">Готово к запуску.</pre><p><a href="<?php echo esc_url(home_url('/curtains/')); ?>" target="_blank" rel="noopener">Открыть страницу штор</a></p>
<script>
'use strict';const keys=<?php echo wp_json_encode(array_keys($modal_files),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;const nonce=<?php echo wp_json_encode(wp_create_nonce('lora-step-07')); ?>;const start=document.getElementById('start'),log=document.getElementById('log'),progress=document.getElementById('progress');function line(s){log.textContent+=s+'\n';}async function request(action,key){const body=new URLSearchParams({action,nonce,key:key||''});const r=await fetch(location.pathname,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body});let j;try{j=await r.json();}catch(e){throw Error('Сервер вернул не JSON: HTTP '+r.status);}if(!r.ok||j.error)throw Error(j.error||('HTTP '+r.status));return j;}start.addEventListener('click',async()=>{start.disabled=true;log.textContent='';progress.value=0;try{for(const key of keys){const j=await request('import',key);line(j.key+' — '+j.status+' / HASH='+j.hash+' / ID='+j.id);progress.value++;}const j=await request('connect');line('\nFILES_VERIFIED=24/24');line('MODAL_PAIRS_CONNECTED='+j.count+'/12');line('MAPPING_READBACK='+j.mapping);line('HTML_CHECK='+j.http.status+' ('+j.http.count+'/12)');line('CART_DISABLED='+j.http.cart);line(j.http.message);line('BROWSER_CLICK_CHECK=PENDING_OWNER');line('Откройте страницу штор, обновите Ctrl+F5, выберите разновидность, затем нажмите на образец оттенка.');}catch(e){line('\nHOLD: '+e.message);line('Повторный запуск использует успешно импортированные файлы. При конфликте или ошибке медиафайла пришлите результат исполнителю.');}finally{start.disabled=false;}});
</script><?php endif; ?><p>После проверки установщик и файл блокировки <code>.lora-step-07.lock</code> подлежат удалению. Не запускать на боевом сайте.</p></body></html>
