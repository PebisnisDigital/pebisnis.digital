#!/bin/sh
set -eu
if [ "${BP_PILOT_APP:-}" != 1 ]; then echo "PILOT_START_REFUSED: app flag"; exit 1; fi
if [ "${BP_TEMP_ROOT_PASSWORD:-DISABLED}" != DISABLED ]; then echo "PILOT_START_REFUSED: root variable"; exit 1; fi
if [ ! -f /pilot-private/runtime.env ] || [ -L /pilot-private/runtime.env ]; then echo "PILOT_START_REFUSED: config invalid"; exit 1; fi
. /pilot-private/runtime.env
echo "PILOT_START_CONFIG_LOADED"
export BP_PILOT_SMOKE=1 BP_PILOT_APP=1 BP_PILOT_SEND_FREE=0
exec php /opt/pebisnis-business/railway-pilot-live-smoke.php
