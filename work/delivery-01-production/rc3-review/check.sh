#!/bin/sh
set -eu
cd "$(dirname "$0")"
out="$1"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
python3 -B make.py "$out/RC3-review.zip"
unzip -q "$out/RC3-review.zip" -d "$tmp"
for file in "$tmp"/mu-plugins/*.php "$tmp"/private/release/*/*.php; do "${PHP_BIN:-php}" -l "$file"; done
python3 - "$tmp" <<'PY'
import sys,json,pathlib,hashlib
d=pathlib.Path(sys.argv[1])
m=json.loads((d/'REVIEW.json').read_text())
assert len(m)==3
g=(d/'mu-plugins/00-lora-5post-production.php').read_text()
for path,item in m.items():
    assert hashlib.sha256((d/path).read_bytes()).hexdigest()==item['after']
    if path.startswith('private/'):assert item['after'] in g
PY
root="$tmp/private/release/delivery-01-single-scan"
node ui-test.js "$root"
if [ "${RUNNER_ENVIRONMENT:-}" = github-hosted ]; then sh db.sh "$root"; fi
