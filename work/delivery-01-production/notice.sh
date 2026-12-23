#!/bin/sh
set -eu
umask 077
cd "$(dirname "$0")"
exec 9>notice.lock
/usr/bin/flock -n 9 || exit 1
[ ! -e NOTICE_STOP ] && [ ! -e HOLD ] || exit 1
if /usr/bin/php job.php tick >>notice.log 2>&1; then exit 0; fi
touch NOTICE_STOP
exit 1
