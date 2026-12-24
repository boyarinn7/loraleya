function llsd_fingerprint($value) {
    // Reproduce the existing production publication. Never accept two digests.
    $canonical=llsd_canonical($value);
    $prior=ini_get('serialize_precision');
    if($prior===false)llsd_fail('FINGERPRINT_PRECISION');
    try{
        if($prior!=='-1'&&(!is_callable('ini_set')||ini_set('serialize_precision','-1')===false
            ||ini_get('serialize_precision')!=='-1'))llsd_fail('FINGERPRINT_PRECISION');
        $json=json_encode($canonical,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
    }finally{
        if($prior!=='-1'&&ini_get('serialize_precision')!==$prior
            &&(ini_set('serialize_precision',$prior)===false||ini_get('serialize_precision')!==$prior))
            llsd_fail('FINGERPRINT_RESTORE');
    }
    return hash('sha256',$json);
}
