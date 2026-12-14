#!/bin/sh
set -eu
if [ "${BP_PILOT_APP:-}" != 1 ]; then echo "PILOT_START_REFUSED: app flag"; exit 1; fi
if [ "${RAILWAY_VOLUME_MOUNT_PATH:-}" != /pilot-private ]; then echo "PILOT_START_REFUSED: volume"; exit 1; fi
if [ ! -f /pilot-private/runtime.env ]; then echo "PILOT_START_REFUSED: config missing"; exit 1; fi
if [ -L /pilot-private/runtime.env ]; then echo "PILOT_START_REFUSED: config symlink"; exit 1; fi
if [ "${BP_TEMP_ROOT_PASSWORD:-DISABLED}" != DISABLED ]; then echo "PILOT_START_REFUSED: root variable"; exit 1; fi
if [ ! -f /pilot-private/runtime.env ] || [ -L /pilot-private/runtime.env ]; then echo "PILOT_START_REFUSED: config invalid"; exit 1; fi
. /pilot-private/runtime.env
echo "PILOT_START_CONFIG_LOADED"
export BP_PILOT_APP=1
export BP_PILOT_WORKER=1
export PORT=80
# Only the pilot service accepts a private manifest zip; sandbox limits unchanged.
printf 'upload_max_filesize=110M\npost_max_size=115M\nmemory_limit=256M\nmax_execution_time=240\n' > /usr/local/etc/php/conf.d/pilot-uploads.ini
php /var/www/html/artisan business:pilot-check
php /opt/pebisnis-business/pilot-csv-selftest.php
install -d -m 0700 -o www-data -g www-data /pilot-private/legacy-members /pilot-private/runtime-lab /pilot-private/cross-system-fence
php /opt/pebisnis-business/pilot-legacy-member-selftest.php
php /opt/pebisnis-business/pilot-migration-control-selftest.php
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-migration-control-audit.php'
php /opt/pebisnis-business/pilot-cutover-selftest.php
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-cutover-audit.php'
php /opt/pebisnis-business/pilot-final-readiness-selftest.php
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/release-railway-check.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-final-readiness-audit.php'
php /opt/pebisnis-business/pilot-blocker-selftest.php
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-blocker-audit.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-bot-parity-test.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-member-library-test.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-admin-ops-test.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-runtime-test.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-shadow-audit.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-transport-test.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-security-load-test.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-final-delta-audit.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-clearance19.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-provider-fence-test.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-cross-system-test.php'
su -s /bin/sh www-data -c 'php /opt/pebisnis-business/pilot-network-stage-test.php'
# Optional fidelity gate must never unlock production; failure is visible in logs.
if su -s /bin/sh www-data -c 'sh /opt/pebisnis-business/full-stage/run.sh'; then echo BP_FULL_STAGE_REHEARSAL_PASS; else echo BP_FULL_STAGE_REHEARSAL_HOLD; fi
# PHP Apache requires prefork; enforce a single MPM before starting the worker.
a2dismod mpm_event mpm_worker >/dev/null 2>&1 || true
a2enmod mpm_prefork >/dev/null 2>&1
apache2ctl configtest
# One worker, a private on-disk lock prevents overlap; a dry-run unless explicitly enabled.
(while true; do su -s /bin/sh www-data -c 'php /var/www/html/artisan business:pilot-worker' || true; su -s /bin/sh www-data -c 'php /var/www/html/artisan business:mock-transport-worker' || true; sleep 60; done) &
exec apache2-foreground
