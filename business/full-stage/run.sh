#!/bin/sh
set -eu
test "$(id -un)" = www-data
root="$(mktemp -d /tmp/bp-netstage-XXXXXXXXXXXXXXXXXXXXXXXX)"
# mktemp suffix must be hex for the locked fence; use random hex instead.
rmdir "$root"
root="/tmp/bp-netstage-$(php -r 'echo bin2hex(random_bytes(12));')"
mkdir -m 0700 "$root"
pgbin="$(dirname "$(find /usr/lib/postgresql -name initdb -type f | head -1)")"
cleanup(){ "$pgbin/pg_ctl" -D "$root/pg" -m immediate stop >/dev/null 2>&1 || true; rm -rf "$root"; }
trap cleanup EXIT HUP INT TERM
env -i PATH="$PATH" "$pgbin/initdb" -D "$root/pg" -U www-data -A trust --no-locale >/dev/null
env -i PATH="$PATH" "$pgbin/pg_ctl" -D "$root/pg" -l "$root/pg.log" -o "-h '' -k $root -p 55431" -w start >/dev/null
env -i PATH="$PATH" PGHOST="$root" PGPORT=55431 PGUSER=www-data createdb fixture
env -i PATH="$PATH" PGHOST="$root" PGPORT=55431 PGUSER=www-data PGDATABASE=fixture psql -X -q -v ON_ERROR_STOP=1 -f /opt/pebisnis-business/full-stage/schema.sql -f /opt/pebisnis-business/full-stage/original-rpc.sql
env -i PATH="$PATH" PGHOST="$root" PGPORT=55431 BP_NETWORK_FIXTURE_ONLY=1 BP_NET_ROOT="$root" BP_NET_MASTER="$(php -r 'echo bin2hex(random_bytes(32));')" node /opt/pebisnis-business/full-stage/rehearse.mjs

env -i PATH="$PATH" PGHOST="$root" PGPORT=55431 PGUSER=www-data PGDATABASE=fixture psql -X -q -v ON_ERROR_STOP=1 -f /opt/pebisnis-business/full-stage/payment-fixture.sql -f /opt/pebisnis-business/full-stage/settlement-candidate.sql
env -i PATH="$PATH" PGHOST="$root" PGPORT=55431 BP_NETWORK_FIXTURE_ONLY=1 node /opt/pebisnis-business/full-stage/payment-test.mjs

env -i PATH="$PATH" PGHOST="$root" PGPORT=55431 PGUSER=www-data PGDATABASE=fixture psql -X -q -v ON_ERROR_STOP=1 -f /opt/pebisnis-business/full-stage/checkout-access-fixture.sql -f /opt/pebisnis-business/full-stage/checkout-access-candidate.sql
env -i PATH="$PATH" PGHOST="$root" PGPORT=55431 BP_NETWORK_FIXTURE_ONLY=1 node /opt/pebisnis-business/full-stage/checkout-access-test.mjs

env -i PATH="$PATH" PGHOST="$root" PGPORT=55431 PGUSER=www-data PGDATABASE=fixture psql -X -q -v ON_ERROR_STOP=1 -f /opt/pebisnis-business/full-stage/functional-fixture.sql -f /opt/pebisnis-business/full-stage/functional-closure.sql -f /opt/pebisnis-business/full-stage/create-checkout-candidate.sql
# Dispose only earlier fixture fence. No production or canonical fence is reachable.
rm -f "$root/fence.sqlite" "$root/fence.sqlite-journal" "$root/fence.sqlite-wal" "$root/fence.sqlite-shm"
env -i PATH="$PATH" PGHOST="$root" PGPORT=55431 BP_NETWORK_FIXTURE_ONLY=1 BP_NET_MASTER="$(php -r 'echo bin2hex(random_bytes(32));')" node /opt/pebisnis-business/full-stage/egress-test.mjs
