#!/bin/sh
set -eu
test "$(printenv BP_PILOT_APP)" = 1
test "$(printenv RAILWAY_VOLUME_MOUNT_PATH)" = /pilot-private
test -f /pilot-private/runtime.env
test ! -L /pilot-private/runtime.env
test -z "$(printenv BP_TEMP_ROOT_PASSWORD || true)"
. /pilot-private/runtime.env
export BP_PILOT_APP=1
export BP_PILOT_WORKER=1
export PORT=80
# Only the pilot service accepts a private manifest zip; sandbox limits unchanged.
printf 'upload_max_filesize=110M\npost_max_size=115M\nmemory_limit=256M\nmax_execution_time=240\n' > /usr/local/etc/php/conf.d/pilot-uploads.ini
php /var/www/html/artisan business:pilot-check
# One worker, a private on-disk lock prevents overlap; a dry-run unless explicitly enabled.
(while true; do su -s /bin/sh www-data -c 'php /var/www/html/artisan business:pilot-worker' || true; sleep 60; done) &
exec apache2-foreground
