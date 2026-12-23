#!/bin/sh
set -eu
cd "$(dirname "$0")"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
python3 build.py "$tmp/candidate.zip"
unzip -q "$tmp/candidate.zip" -d "$tmp/files"
find "$tmp/files" -name '*.php' > "$tmp/code"
while read -r f; do "${PHP_BIN:-php}" -l "$f" >/dev/null; done < "$tmp/code"
sh -n "$tmp/files/private/notice.sh"
for mode in normal hold damage mismatch; do
    d="$tmp/$mode"
    mkdir -p "$d/www/loraleya.ru/wp-content"
    touch "$d/isolated"
    cp -R "$tmp/files/private" "$d/lora-5post-production"
    cp -R "$tmp/files/mu-plugins" "$d/www/loraleya.ru/wp-content/"
    "${PHP_BIN:-php}" check.php "$d" "$mode" > "$d/result"
    grep "^PASS $mode$" "$d/result"
done
