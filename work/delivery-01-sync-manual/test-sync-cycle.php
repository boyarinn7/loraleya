<?php
require __DIR__.'/sync-cycle.php';
require __DIR__.'/sync-state-db.php';
require __DIR__.'/sync-state-policy.php';
$n=0;function check($ok,$label){global $n;if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}++$n;echo "PASS $label\n";}
function rejects($fn,$code,$label){try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$label);return;}check(false,$label);}
$cycle=str_repeat('a',64);$req=str_repeat('b',64);$new=str_repeat('c',64);$old=['schema'=>1,'phase'=>'VERIFIED','generation'=>str_repeat('d',64),'last_verified_full_sync'=>100,'inflight'=>null];
$s=llsd_cycle_new($old,6,101,$cycle);
check($s['phase']==='UPDATING'&&!llsd_policy($s,101)['allow'],'start immediately blocks checkout');
check($s['last_verified_full_sync']===100,'previous time preserved, not renewed');
rejects(fn()=>llsd_cycle_new($s,6,102,$new),'CYCLE_BUSY_OR_UNKNOWN','parallel cycle denied');
$claim=llsd_cycle_claim($s,$cycle,6,0,$req);
rejects(fn()=>llsd_cycle_claim($claim,$cycle,6,0,$new),'PAGE_NOT_RESERVED','parallel request denied');
rejects(fn()=>llsd_cycle_claim($s,$cycle,7,0,$req),'PAGE_NOT_RESERVED','unrelated operator denied');
rejects(fn()=>llsd_cycle_claim($s,$new,6,0,$req),'PAGE_NOT_RESERVED','wrong cycle denied');
rejects(fn()=>llsd_cycle_claim($s,$cycle,6,1,$req),'PAGE_NOT_RESERVED','skipped page denied');
rejects(fn()=>llsd_cycle_page_failed($claim,$cycle,6,$new,'ERROR'),'FAIL_CLAIM_LOST','second request cannot clear reservation');
$halt=llsd_cycle_page_failed($claim,$cycle,6,$req,'API_FAILURE');
check(!llsd_policy($halt,102)['allow']&&$halt['last_verified_full_sync']===100,'failure blocks, no new success');
check(llsd_cycle_new($halt,6,103,$new)['cycle']===$new,'new cycle only after owner stopped prior request');
$stuck=$halt;$stuck['inflight']=$req;
rejects(fn()=>llsd_cycle_new($stuck,6,999999,$new),'CYCLE_BUSY_OR_UNKNOWN','elapsed time never grants takeover');
$set=llsd_manifest_new(1,101);$id='00000000-0000-0000-0000-000000000001';
$p=['number'=>0,'totalPages'=>1,'totalElements'=>1,'numberOfElements'=>1,'first'=>true,'last'=>true,'content'=>[['id'=>$id,'rate'=>[['zone'=>3]]]]];
$m=llsd_manifest_page($set,0,$p,fn($x)=>['id'=>$x['id'],'rates'=>$x['rate']]);
$finish=llsd_cycle_page_done($claim,$cycle,6,$req,$m);
check($finish['stage']==='VERIFY'&&$finish['phase']==='UPDATING'&&!llsd_policy($finish,102)['allow'],'last page enters verification, not success');
rejects(fn()=>llsd_cycle_claim($finish,$cycle,6,1,$new),'PAGE_NOT_RESERVED','no more pages in verification');
// A mock models the single unique row and exact-byte CAS. Real SQL concurrency
// and the installed table structure remain separate runtime QA gates.
class StateDbMock {
    public $options='wpstg0_options',$last_error='',$value=null;
    function prepare($sql,...$a){return [$sql,$a];}
    function get_var($sql){return $this->value;}
    function query($q){[$sql,$a]=$q;if(strpos($sql,'INSERT IGNORE')===0){if($this->value!==null)return 0;$this->value=$a[1];return 1;}
        if(strpos($sql,'UPDATE')===0){if($this->value!==$a[2])return 0;$this->value=$a[0];return 1;}return false;}
}
$db=new StateDbMock();$r1=llsd_db_read($db);$r2=llsd_db_read($db);
check(llsd_db_cas($db,$r1,$s,str_repeat('1',64)),'first start atomic insert');
check(!llsd_db_cas($db,$r2,$s,str_repeat('2',64)),'second first-insert rejected');
$r1=llsd_db_read($db);$r2=llsd_db_read($db);
check(llsd_db_cas($db,$r1,$claim,str_repeat('3',64)),'claim uses compare and swap');
check(!llsd_db_cas($db,$r2,$claim,str_repeat('4',64)),'stale read cannot win CAS');
check(llsd_db_read($db)['state']['inflight']===$req,'winning reservation retained');
rejects(fn()=>llsd_cycle_abandon($claim,$cycle,$req,false),'RECOVERY_NOT_AUTHORIZED','no recovery without host quiescence');
rejects(fn()=>llsd_cycle_abandon($claim,$new,$req,true),'RECOVERY_NOT_AUTHORIZED','wrong cycle recovery denied');
rejects(fn()=>llsd_cycle_abandon($claim,$cycle,$new,true),'RECOVERY_NOT_AUTHORIZED','wrong request recovery denied');
$abandoned=llsd_cycle_abandon($claim,$cycle,$req,true);
check($abandoned['phase']==='FAILED'&&$abandoned['inflight']===null&&!llsd_policy($abandoned,102)['allow'],'recovery preserves safe block');
check($abandoned['last_verified_full_sync']===100&&$abandoned['generation']===$old['generation'],'recovery never advances verification evidence');
check(llsd_cycle_new($abandoned,6,103,$new)['cycle']===$new,'fresh cycle allowed after recovery');
check(llsd_cycle_abandon($s,$cycle,null,true)['phase']==='FAILED','between requests abandonment supported');
$verified=$old+['revision'=>$req];
rejects(fn()=>llsd_rollback_invalidate($verified,$new,true),'RECOVERY_NOT_AUTHORIZED','rollback requires exact revision');
check(!llsd_policy(llsd_rollback_invalidate($verified,$req,true),102)['allow'],'rollback invalidates old verified state');
echo "TOTAL $n PASS\n";
