<?php
define('ABSPATH','/var/www/test/');
$GLOBALS['wpdb']=(object)['base_prefix'=>'wpstg0_'];
function home_url($p){return 'https://loraleya.ru/test/';}
function site_url($p){return home_url($p);}
function add_action(...$args) {}
function add_filter(...$args) {}
require __DIR__.'/lora-delivery-locality-adapter.php';
function loc($city,$type,$region,$regionType,$code){return array_combine(llr2loc_fields(),[$city,$type,$region,$regionType,$code]);}
$n=0;function check($name,$ok){global $n;if(!$ok)throw new Exception('FAIL '.$name);echo "PASS $name\n";$n++;}
$a=loc('Берёзовка с','с','Регион А','обл','x');$b=loc('Берёзовка с','с','Регион Б','обл','x');$c=loc('Берёзовка с','с','Регион А','обл','y');$d=loc('Берёзовка п','п','Регион А','обл','x');
check('normalization',llr2loc_normal('  БЕРЁЗОВКА  ')==='березовка');
check('terminal suffix',llr2loc_display_city($a)==='Берёзовка');
check('interior suffix preserved',llr2loc_display_city(loc('Село с внутри','с','А','обл','x'))==='Село с внутри');
check('unique exact',llr2loc_resolve([$a],'березовка')['status']==='UNIQUE');
check('duplicate row collapsed',llr2loc_resolve([$a,$a],'Берёзовка')['status']==='UNIQUE');
check('same FIAS different region ambiguous',llr2loc_resolve([$a,$b],'Берёзовка')['status']==='AMBIGUOUS');
check('same region different FIAS ambiguous',llr2loc_resolve([$a,$c],'Берёзовка')['status']==='AMBIGUOUS');
check('different type ambiguous',llr2loc_resolve([$a,$d],'Берёзовка')['status']==='AMBIGUOUS');
check('typed name disambiguates',llr2loc_resolve([$a,$d],'Берёзовка п')['status']==='UNIQUE');
check('truncated never auto-resolves',llr2loc_resolve([$a],'Берёзовка',true)['status']==='REFINE');
check('prefix never auto-resolves',llr2loc_resolve([$a],'Бер')['status']==='NOT_FOUND');
check('identity requires entire tuple',!llr2loc_same($a,$b)&&!llr2loc_same($a,$c)&&!llr2loc_same($a,$d));
check('missing field rejected',llr2loc_identity(['address_city'=>'Москва'])===null);
check('empty region rejected',llr2loc_identity(loc('Москва','г','','','x'))===null);
check('empty city rejected',llr2loc_identity(loc('','г','Москва','г','x'))===null);
echo "TOTAL $n PASS\n";
