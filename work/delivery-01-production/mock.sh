#!/bin/sh
set -eu
cd "$(dirname "$0")"
: "${YK_RC2_ROOT:?Set YK_RC2_ROOT to extracted yookassa 2.18.0}"
grep -Eq 'Version:[[:space:]]+2\.18\.0[[:space:]]*$' "$YK_RC2_ROOT/yookassa.php"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
unzip -q "$1" -d "$tmp"
dir="$tmp/private/release/delivery-01-single-scan"
# Swap the WordPress/SQL environment only inside this disposable test copy.
printf '%s\n' '<?php // see mock-bridge.php' > "$dir/single-scan-wordpress.php"
# Use the existing offline SDK double, without loading A4 runtime or A4 tests.
echo '<?php' > "$tmp/http.php"
sed -n '/^final class A4OfflineHttp/,$p' ../delivery-01-single-scan/fixture-a4-yookassa.php | sed '/trace->paths\[\]=/a\        outside($path);' >> "$tmp/http.php"
"${MOCK_PHP:-php}" -n -d extension=ctype -d extension=mbstring -d allow_url_fopen=0 -d disable_functions=exec,system,passthru,shell_exec,proc_open,popen,fsockopen,pfsockopen,stream_socket_client mock-bridge.php "$dir" "$tmp/http.php"
