<?php
require __DIR__.'/sync-manifest.php';
$t=0;
function check($ok,$label){global $t;if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}++$t;echo "PASS $label\n";}
function rejects($fn,$code,$label){try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$label);return;}check(false,$label);}
function pt($i,$rate=true){return ['id'=>sprintf('00000000-0000-0000-0000-%012d',$i),'region'=>'R','rate'=>$rate?[['zone'=>3,'value'=>123.45]]:[]];}
function project($p){return ['id'=>$p['id'],'region'=>$p['region'],'rates'=>$p['rate']];}
function page($n,$points,$total=3){return ['number'=>$n,'totalPages'=>(int)ceil($total/2),'totalElements'=>$total,
    'numberOfElements'=>count($points),'first'=>$n===0,'last'=>$n===(int)ceil($total/2)-1,'content'=>$points];}
$p0=page(0,[pt(1),pt(2,false)]);$p1=page(1,[pt(3)]);$empty=llsd_manifest_new(2,100);
$m0=llsd_manifest_page($empty,0,$p0,'project');$complete=llsd_manifest_page($m0,1,$p1,'project');
$rows=[['projection'=>project(pt(1)),'date_sync_utc'=>101],['projection'=>project(pt(3)),'date_sync_utc'=>102]];
check(!llsd_manifest_ready($m0),'first page alone insufficient');
check(llsd_manifest_ready($complete),'all pages incl last');
$e=llsd_manifest_db_evidence($complete,$rows,105);
check($e['pages_and_db_match']&&$e['source_count']===3&&$e['active_count']===2,'rated and unrated inventory matches');
check(!isset($e['last_verified_full_sync']),'matching pages and DB do not attest provider snapshot');
check($e===llsd_manifest_db_evidence($complete,array_reverse($rows),105),'DB row order irrelevant');
rejects(fn()=>llsd_manifest_page($empty,1,$p1,'project'),'PAGE_SEQUENCE','skip first page');
rejects(fn()=>llsd_manifest_page($m0,0,$p0,'project'),'PAGE_SEQUENCE','repeat page');
rejects(fn()=>llsd_manifest_page($m0,1,page(1,[pt(3),pt(4)],4),'project'),'PAGE_TOTAL_CHANGED','changed total');
rejects(fn()=>llsd_manifest_page($empty,0,array_replace($p0,['last'=>true]),'project'),'PAGE_BOUNDARY','false last flag');
rejects(fn()=>llsd_manifest_page($empty,0,array_replace($p0,['number'=>1]),'project'),'PAGE_BOUNDARY','wrong page number');
rejects(fn()=>llsd_manifest_page($empty,0,array_replace($p0,['numberOfElements'=>1]),'project'),'PAGE_COUNT','wrong element count');
rejects(fn()=>llsd_manifest_page($empty,0,page(0,[pt(1)]),'project'),'PAGE_COUNT','missing element');
rejects(fn()=>llsd_manifest_page($m0,1,page(1,[pt(2,false)]),'project'),'POINT_DUPLICATE','duplicate across pages even unrated');
rejects(fn()=>llsd_manifest_page($empty,0,page(0,[pt(1),pt(1)]),'project'),'POINT_DUPLICATE','duplicate within page');
rejects(fn()=>llsd_manifest_db_evidence($m0,$rows,105),'CYCLE_INCOMPLETE','partial cycle cannot verify');
rejects(fn()=>llsd_manifest_db_evidence($complete,[$rows[0]],105),'DB_MISSING','failed/missing DB write');
$extra=$rows;$extra[]=['projection'=>project(pt(2,false)),'date_sync_utc'=>103];
rejects(fn()=>llsd_manifest_db_evidence($complete,$extra,105),'DB_EXTRA_OR_DUPLICATE','old unrated active row detected');
$extra=$rows;$extra[]=$rows[0];
rejects(fn()=>llsd_manifest_db_evidence($complete,$extra,105),'DB_EXTRA_OR_DUPLICATE','duplicate active row detected');
$changed=$rows;$changed[0]['projection']['rates'][0]['value']=0;
rejects(fn()=>llsd_manifest_db_evidence($complete,$changed,105),'DB_FIELDS_MISMATCH','changed tariff detected');
$changed=$rows;$changed[0]['projection']['region']='other';
rejects(fn()=>llsd_manifest_db_evidence($complete,$changed,105),'DB_FIELDS_MISMATCH','changed region detected');
$changed=$rows;$changed[0]['date_sync_utc']=99;
rejects(fn()=>llsd_manifest_db_evidence($complete,$changed,105),'DB_SYNC_DATE','row not from current cycle');
$changed=$rows;$changed[0]['date_sync_utc']=106;
rejects(fn()=>llsd_manifest_db_evidence($complete,$changed,105),'DB_SYNC_DATE','future row rejected');
echo "TOTAL $t PASS\n";
