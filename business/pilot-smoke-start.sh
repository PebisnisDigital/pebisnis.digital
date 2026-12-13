#!/bin/sh
set -eu
test "$(printenv BP_PILOT_APP)" = 1
test "$(printenv BP_TEMP_ROOT_PASSWORD || true)" = ""
. /pilot-private/runtime.env
export BP_PILOT_SMOKE=1 BP_PILOT_APP=1 BP_PILOT_SEND_FREE=0
exec php /opt/pebisnis-business/railway-pilot-live-smoke.php
