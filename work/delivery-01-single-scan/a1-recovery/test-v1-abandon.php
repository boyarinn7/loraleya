<?php
/** Offline fixture, no WordPress server, network or real DB. */
$old=__DIR__.'/../../delivery-01-sync-manual';
if (!is_file($old.'/sync-cycle.php')) $old=__DIR__.'/../reference';
require $old.'/sync-cycle.php';
require __DIR__.'/lora-delivery-v1-abandon.php';
define('ARRAY_A','ARRAY_A');
$n=0;
function ck($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);++$n;}
function denied($fn,$code){
    try {$fn();} catch (DomainException $e) {ck($e->getMessage()===$code,$code);return;}
    throw new RuntimeException('Unexpected allow: '.$code);
}
function row($s){return ['raw'=>json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'state'=>$s];}
function digest($row){return hash('sha256',$row['raw']);}
$s=['schema'=>1,'revision'=>str_repeat('a',64),'cycle'=>str_repeat('b',64),'phase'=>'UPDATING',
    'stage'=>'VERIFY','inflight'=>null,'next'=>25,'b_next'=>23,'last_verified_full_sync'=>12345,
    'generation'=>str_repeat('c',64),'b_retry_not_before'=>987654321,'last_http_failure'=>['status'=>429],
    'source'=>'opaque-binding','digest_a'=>str_repeat('d',64)];
$p=row($s);$rev=str_repeat('e',64);
$next=lla1_transition($p,digest($p),$rev);
$expected=$s;$expected['phase']='FAILED';$expected['stage']='STOPPED';
$expected['error']='OPERATOR_ABANDONED';$expected['revision']=$rev;
ck($next===$expected,'exact transition, all other evidence preserved');
foreach ([str_repeat('f',64),'',false,0,[]] as $v) {
    $q=$s;$q['inflight']=$v;$r=row($q);
    denied(fn()=>lla1_transition($r,digest($r),$rev),'V1_INFLIGHT_NOT_PROVEN_EMPTY');
}
$q=$s;unset($q['inflight']);$r=row($q);
denied(fn()=>lla1_transition($r,digest($r),$rev),'V1_INFLIGHT_NOT_PROVEN_EMPTY');
foreach (['FAILED','VERIFIED','UNVERIFIED'] as $phase) {
    $q=$s;$q['phase']=$phase;$r=row($q);
    denied(fn()=>lla1_transition($r,digest($r),$rev),'V1_STATE_NOT_ELIGIBLE');
}
denied(fn()=>lla1_transition($p,str_repeat('f',64),$rev),'V1_SNAPSHOT_CHANGED');
denied(fn()=>lla1_transition($p,digest($p),$s['revision']),'V1_REVISION_INVALID');
denied(fn()=>lla1_transition($p,digest($p),'bad'),'V1_REVISION_INVALID');
denied(fn()=>lla1_transition(['raw'=>null,'state'=>null],digest($p),$rev),'V1_STATE_NOT_ELIGIBLE');
$q=$s;$q['cycle']='bad';$r=row($q);
denied(fn()=>lla1_transition($r,digest($r),$rev),'V1_STATE_NOT_ELIGIBLE');
$r=$p;$r['state']['next']=99;
denied(fn()=>lla1_transition($r,digest($r),$rev),'V1_STATE_NOT_ELIGIBLE');

$lock=true;$live=$p;
function llsd_mutex_held(){return $GLOBALS['lock'];}
function llsd_mutex_name(){return 'llsd:fixture';}
function llsd_state(){return $GLOBALS['live'];}
class MockWpdb {
    public $last_error='';
    public $args=[];
    public $queries=0;
    public $writes=0;
    public $mode='ok';
    public $index='ok';
    public function get_results($sql,$format) {
        ck($sql==='SHOW INDEX FROM `wpstg0_options`','only staging schema read');
        $r=['Key_name'=>'option_name','Non_unique'=>'0','Seq_in_index'=>'1','Column_name'=>'option_name','Sub_part'=>null];
        if ($this->index==='none') return [];
        if ($this->index==='prefix') $r['Sub_part']=20;
        if ($this->index==='composite') return [$r,array_merge($r,['Seq_in_index'=>'2','Column_name'=>'other'])];
        if ($this->index==='lose_lock') $GLOBALS['lock']=false;
        return [$r];
    }
    public function prepare($sql,...$args) {
        ck(str_contains($sql,"UPDATE `wpstg0_options` SET option_value=%s WHERE option_name='ll_delivery_sync_state_v1'"),'one exact state row');
        ck(str_contains($sql,'BINARY option_value=BINARY %s AND IS_USED_LOCK(%s)=CONNECTION_ID()'),'raw CAS and same-connection lock predicate');
        ck(count($args)===3 && $args[2]===llsd_mutex_name(),'lock name');
        $this->args=$args;return $sql;
    }
    public function query($sql) {
        ++$this->queries;
        if ($this->mode==='lose_before_update') $GLOBALS['lock']=false;
        if ($this->mode==='changed') $GLOBALS['live']['raw'].=' ';
        if (!$GLOBALS['lock']||$GLOBALS['live']['raw']!==$this->args[1]) return 0;
        ++$this->writes;
        $GLOBALS['live']=['raw'=>$this->args[0],'state'=>json_decode($this->args[0],true)];
        if ($this->mode==='lose_after_update') $GLOBALS['lock']=false;
        if ($this->mode==='bad_readback') $GLOBALS['live']['raw'].=' ';
        return 1;
    }
}
function fresh($p){$GLOBALS['lock']=true;$GLOBALS['live']=$p;return new MockWpdb();}
$d=fresh($p);lla1_commit_locked($d,$p,digest($p),$rev);
ck($d->queries===1&&$d->writes===1&&$live['state']===$expected,'one exact successful write');
$d=fresh($p);$lock=false;
denied(fn()=>lla1_commit_locked($d,$p,digest($p),$rev),'V1_MUTEX_NOT_HELD');
ck($d->queries===0&&$d->writes===0,'busy lock no write');
foreach (['none','prefix','composite'] as $index) {
    $d=fresh($p);$d->index=$index;
    denied(fn()=>lla1_commit_locked($d,$p,digest($p),$rev),'V1_OPTION_INDEX_UNVERIFIED');
    ck($d->queries===0&&$d->writes===0,'bad index no write');
}
$d=fresh($p);$d->index='lose_lock';
denied(fn()=>lla1_commit_locked($d,$p,digest($p),$rev),'V1_MUTEX_NOT_HELD');
ck($d->queries===0&&$d->writes===0,'lost lock before update no write');
foreach (['lose_before_update','changed'] as $mode) {
    $d=fresh($p);$d->mode=$mode;
    denied(fn()=>lla1_commit_locked($d,$p,digest($p),$rev),'V1_CAS_NOT_CONFIRMED');
    ck($d->queries===1&&$d->writes===0,'CAS predicate refusal, no retry');
}
foreach (['lose_after_update','bad_readback'] as $mode) {
    $d=fresh($p);$d->mode=$mode;
    denied(fn()=>lla1_commit_locked($d,$p,digest($p),$rev),'V1_RESULT_UNKNOWN');
    ck($d->queries===1&&$d->writes===1,'ambiguous result not retried');
}
ck(!lla1_scope(),'no WP scope outside server');
echo "$n A1 MODEL ASSERTIONS PASS\n";
