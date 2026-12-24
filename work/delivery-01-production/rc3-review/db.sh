#!/bin/sh
set -eu
for mode in burst busy early omitted manual changed off checkout integrity success; do
    "${PHP_BIN:-php}" lock-test.php "$1" "$mode"
done
