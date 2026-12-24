#!/bin/sh
set -eu
cd "$(dirname "$0")"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
python3 -B ../build.py "$tmp/rc2.zip"
python3 -B delta.py "$tmp/rc3.zip"
unzip -q "$tmp/rc2.zip" -d "$tmp/files"
run_case() {
    "${PHP_BIN:-php}" -d serialize_precision=-1 verify.php "$tmp/files" "$1" > "$tmp/result" || { cat "$tmp/result"; exit 1; }
    grep -i "^$1 " "$tmp/result"
}
run_case rc2
unzip -oq "$tmp/rc3.zip" -d "$tmp/files"
python3 - "$tmp/files" <<'PY'
import hashlib,json,sys,pathlib
d=pathlib.Path(sys.argv[1])
before=json.loads((d/'MANIFEST.json').read_text())['files']
delta=json.loads((d/'DELTA.json').read_text())['files']
assert len(delta)==4
for n,h in before.items():
    if n in delta:
        assert delta[n]['before']==h
        h=delta[n]['after']
    assert hashlib.sha256((d/n).read_bytes()).hexdigest()==h,n
PY
for file in "$tmp/files/mu-plugins/00-lora-5post-production.php" "$tmp/files/private/release/delivery-01-sync-manual/sync-manifest.php" "$tmp/files/private/release/delivery-01-single-scan/lora-delivery-locality-adapter.php" "$tmp/files/private/release/delivery-01-single-scan/single-scan-checkout.php"; do
    "${PHP_BIN:-php}" -l "$file"
done
run_case rc3
if [ "${RUNNER_ENVIRONMENT:-}" = github-hosted ]; then
    php proof-ci.php "$tmp/files"
fi
