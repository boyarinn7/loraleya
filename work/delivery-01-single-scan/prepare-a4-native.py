"""Generate one additional offline case from the pinned 5Post fixture, never modify the original."""
from pathlib import Path
import hashlib,sys
raw=Path(sys.argv[1]).read_bytes()
if hashlib.sha1(b'blob '+str(len(raw)).encode()+b'\0'+raw).hexdigest()!='b32edeae2ab9853a450c92868d8ba33c74846e12':
    raise ValueError('Unexpected fixture revision')
s=raw.decode().split('    $results = [];')[0]
s=s.replace("return '200.00';","return '250.00';").replace("return '50.00';","return '0.00';")
s=s.replace('2650.5','2750.5').replace('deliberate 100 RUB discount','A4 no discount')
s=s.replace("$GLOBALS['fixtureWire'] = $args['body'];","""Fiber::suspend([$url,$args]);
        $GLOBALS['fixtureWire'] = $args['body'];""")
s=s.replace('    return [\'response\'=>[\'code\'=>200',"""    $GLOBALS['a4response']=$body;
    return ['response'=>['code'=>200""")
print(s+"""    require getcwd().'/test-a4-native.inc.php';
} catch (Throwable $e) {
    fwrite(STDERR,$e->getMessage().PHP_EOL);
    exit(1);
}""")
