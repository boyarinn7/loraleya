#!/bin/sh
set -eu
cd "$(dirname "$0")"
out="$1"
phpbin="${PHP_BIN:-php}"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
python3 -B make.py "$out/RC3-trace.zip"
unzip -q "$out/RC3-trace.zip" -d "$tmp"
for file in "$tmp"/mu-plugins/*.php "$tmp"/private/release/*/*.php; do "$phpbin" -l "$file"; done
umask 077
log="$tmp/rc3-review.log"
run() { "$phpbin" test.php "$tmp" "$1"; }
run absent
test ! -e "$log"
echo 1000000000 > "$log"
run expired
test "$(wc -l < "$log")" -eq 1
date +%s > "$log"
run other
for case in busy integrity unknown off manual; do run "$case"; done
python3 - "$tmp" <<'PY'
import sys,json,pathlib,hashlib
d=pathlib.Path(sys.argv[1])
m=json.loads((d/'TRACE.json').read_text())
assert len(m)==2
for path,item in m.items():
    assert hashlib.sha256((d/path).read_bytes()).hexdigest()==item['after']
assert next(iter(m.values()))['after'] in (d/'mu-plugins/00-lora-5post-production.php').read_text()
raw=(d/'rc3-review.log').read_text()
assert 'SECRET' not in raw and 'PRIVATE_TEXT' not in raw
rows=[json.loads(line) for line in raw.splitlines()[1:]]
assert len(rows)==5
for row,code in zip(rows,['DIRECTORY_BUSY','LIVE_PROOF_MISMATCH','DOMAIN','late','late']):
    assert code in row['first'],row
    assert 'out=-' in row['events'] and row['chosen']=='C'
assert 'pre=5' in rows[0]['events'] and 'pre=-' in rows[-1]['events']
print('TRACE PASS: first reason, guard removal, missing native, sales off, redaction, expiry, no browser switch')
PY
