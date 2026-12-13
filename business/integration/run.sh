#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
test "$(git branch --show-current)" = v3 || { echo "Use branch v3"; exit 1; }
command -v docker >/dev/null || { echo "Docker required; no integration tests executed"; exit 1; }
docker info >/dev/null
umask 077
tmp="$(mktemp -d)"
tag="bp-ci-$(date +%s)-$$"
net="$tag-net"; db="$tag-db"; app="$tag-app"; image="$tag:local"
cleanup(){ docker rm -fv "$app" "$db" >/dev/null 2>&1 || true; docker network rm "$net" >/dev/null 2>&1 || true; docker image rm "$image" >/dev/null 2>&1 || true; rm -rf "$tmp"; }
trap cleanup EXIT
# Build from committed source only, never local .env, credentials or mounted data.
# Keep the parent temp directory and secrets private (077); only tracked source uses 022.
mkdir "$tmp/src"
(umask 022; git archive HEAD | tar -x -C "$tmp/src")
test -r "$tmp/src/laravel/bootstrap/app.php"
test ! -f "$tmp/src/laravel/.env"
docker build -t "$image" "$tmp/src"
docker pull mysql:8.4
docker network create --internal "$net" >/dev/null
root="$(openssl rand -hex 24)"; web="$(openssl rand -hex 24)"; migr="$(openssl rand -hex 24)"; marker="$(openssl rand -hex 32)"
docker run -d --name "$db" --network "$net" --network-alias bp-ci-db -e MYSQL_ROOT_PASSWORD="$root" mysql:8.4 >/dev/null
sql(){ docker exec -i -e MYSQL_PWD="$root" "$db" mysql -uroot --protocol=socket "$@"; }
for i in $(seq 1 90); do if docker exec -e MYSQL_PWD="$root" "$db" mysql -uroot --protocol=tcp -h127.0.0.1 -N -e 'SELECT 1' >/dev/null 2>&1; then break; fi; sleep 2; done
docker exec -e MYSQL_PWD="$root" "$db" mysql -uroot --protocol=tcp -h127.0.0.1 -N -e 'SELECT 1' >/dev/null
sql <<SQL
CREATE DATABASE pebisnis_business_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE TABLE pebisnis_business_dev.bp_environment(id TINYINT UNSIGNED PRIMARY KEY,instance_hash CHAR(64) NOT NULL);
INSERT INTO pebisnis_business_dev.bp_environment VALUES(1,SHA2('$marker',256));
CREATE USER 'bp_migrator'@'%' IDENTIFIED BY '$migr';
CREATE USER 'bp_web'@'%' IDENTIFIED BY '$web';
GRANT ALL PRIVILEGES ON pebisnis_business_dev.* TO 'bp_migrator'@'%';
SQL
# All values generated in this run. No GitHub secrets, no real tokens.
adminpw="$(openssl rand -hex 20)"
hash="$(docker run --rm --network none --entrypoint php "$image" -r 'echo password_hash($argv[1],PASSWORD_BCRYPT);' "$adminpw")"
appkey="$(openssl rand -base64 32)"
cat >"$tmp/env" <<ENV
APP_ENV=business-development
APP_DEBUG=false
APP_KEY=base64:$appkey
APP_URL=https://localhost
DB_HOST=bp-ci-db
DB_PORT=3306
DB_DATABASE=pebisnis_business_dev
BUSINESS_INSTANCE_ID=$marker
BUSINESS_ADMIN_ENABLED=1
BUSINESS_ADMIN_EMAIL=ci@example.invalid
BUSINESS_ADMIN_PASSWORD_HASH=$hash
BUSINESS_SEND_LIVE=0
BUSINESS_PAYMENT_LIVE=0
BUSINESS_PAYMENT_SANDBOX=1
BUSINESS_SCHEDULER_SANDBOX=1
BUSINESS_REPORT_SANDBOX=1
BUSINESS_LICENSE_SANDBOX=1
BUSINESS_MENU_PREVIEW=1
BUSINESS_PRICE_PREVIEW=1
BUSINESS_CS_PREVIEW=1
BUSINESS_BOT_CONNECTION_ENABLED=1
BUSINESS_PUBLIC_ORIGIN=https://ci-fixture-only.up.railway.app
BUSINESS_NEW_BOT_IDS=1000000001,1000000002
BP_CI_FIXTURE=1
BP_CI_ADMIN_PASSWORD=$adminpw
ENV
docker run --rm --network "$net" --env-file "$tmp/env" -e DB_USERNAME=bp_migrator -e DB_PASSWORD="$migr" -e BUSINESS_SCHEMA_INSTALL=1 --entrypoint php "$image" artisan business:install-schema
test "$(sql -N -e 'SELECT COUNT(*) FROM pebisnis_business_dev.bp_migrations')" = 12
echo 'PASS schema migration: 12'
# Synthetic test grants, table-level; never grant marker/migration writes to web role.
sql -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema='pebisnis_business_dev' ORDER BY table_name" >"$tmp/tables"
while read -r table; do
 case "$table" in bp_environment|bp_migrations) sql -e "GRANT SELECT ON pebisnis_business_dev.$table TO 'bp_web'@'%';" </dev/null;; bp_admin_account) sql -e "GRANT SELECT, UPDATE ON pebisnis_business_dev.$table TO 'bp_web'@'%';" </dev/null;; bp_*) sql -e "GRANT SELECT, INSERT, UPDATE, DELETE ON pebisnis_business_dev.$table TO 'bp_web'@'%';" </dev/null;; *) exit 1;; esac
done <"$tmp/tables"
# Assert table grants before destroying installer account.
test "$(sql -N -e "SELECT COUNT(DISTINCT TABLE_NAME) FROM information_schema.TABLE_PRIVILEGES WHERE TABLE_SCHEMA='pebisnis_business_dev' AND GRANTEE=\"'bp_web'@'%'\"")" = "$(wc -l <"$tmp/tables" | tr -d ' ')"
echo 'PASS web table grants'
sql -e "DROP USER 'bp_migrator'@'%';"
docker run -d --name "$app" --network "$net" --env-file "$tmp/env" -e DB_USERNAME=bp_web -e DB_PASSWORD="$web" "$image" >/dev/null
docker exec "$app" sh -c 'ln -s /var/www/html /opt/laravel; for f in /opt/pebisnis-business/*-smoke.php; do php "$f" || exit 1; done'
# Verify Apache configuration and www-data CLI DB readiness without logging credentials.
docker exec "$app" apache2ctl -t
docker exec -u www-data "$app" sh -ec 'test -r /var/www/html/bootstrap/app.php; test -r /var/www/html/vendor/autoload.php; test ! -w /var/www/html/bootstrap/app.php; test ! -w /var/www/html/public/index.php; test -w /var/www/html/storage/framework/sessions'
echo 'PASS web file access; application code read-only for web account'
docker exec -u www-data "$app" php -r 'require "/var/www/html/vendor/autoload.php"; $a=require "/var/www/html/bootstrap/app.php"; $a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(); if(!\App\Http\BusinessAdmin::ready()){fwrite(STDERR,"www-data CLI readiness failed\n");exit(1);} echo "PASS www-data CLI readiness\n";'
if ! docker exec "$app" php /opt/pebisnis-business/integration/scenario.php | tee "$tmp/scenario.log"; then
  echo 'Sandbox HTTP access log (status only):'
  docker logs "$app" 2>&1 | grep -E '"(GET|POST) /[^ ]* HTTP/[0-9.]+" [0-9]{3} ' | sed -E 's/^.*"(GET|POST) [^ ]* HTTP\/[0-9.]+" ([0-9]{3}).*$/HTTP \1 \2/' | tail -30 || true
  exit 1
fi
grep -Eq '^INTEGRATION CHECKS PASS: [1-9][0-9]*$' "$tmp/scenario.log"
# Stop the isolated app so source rows cannot change while comparing.
docker stop "$app" >/dev/null
# Backup and restore only disposable fixture schema; no persistent artifact.
dump(){ docker exec -e MYSQL_PWD="$root" "$db" mysqldump -uroot --protocol=socket --single-transaction --skip-comments --skip-dump-date --no-tablespaces --set-gtid-purged=OFF --order-by-primary --hex-blob "$1"; }
source_db=pebisnis_business_dev
restore_db=pebisnis_restore_test
dump "$source_db" >"$tmp/backup.sql"
test -s "$tmp/backup.sql"
sql -e 'CREATE DATABASE pebisnis_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
sql "$restore_db" <"$tmp/backup.sql"
echo 'PASS SQL backup loaded into separate empty schema'
# Compare live database contents, not mysqldump formatting.
query(){ sql --batch --skip-column-names -e "$1" </dev/null; }
for schema in "$source_db" "$restore_db"; do
  query "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='$schema' ORDER BY BINARY TABLE_NAME" >"$tmp/$schema.tables"
  query "SELECT DEFAULT_CHARACTER_SET_NAME,DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='$schema'" >"$tmp/$schema.charset"
  test "$(query "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$schema' AND TABLE_TYPE<>'BASE TABLE'")" = 0
  test "$(query "SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='$schema'")" = 0
  test "$(query "SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='$schema'")" = 0
  test "$(query "SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA='$schema'")" = 0
done
cmp -s "$tmp/$source_db.tables" "$tmp/$restore_db.tables" || { echo 'FAIL restored table inventory'; exit 1; }
cmp -s "$tmp/$source_db.charset" "$tmp/$restore_db.charset" || { echo 'FAIL restored schema charset'; exit 1; }
test "$(wc -l <"$tmp/$source_db.tables")" = "$(wc -l <"$tmp/tables")"
test -s "$tmp/$source_db.tables"
verified=0
while IFS= read -r table; do
  [[ "$table" =~ ^bp_[a-zA-Z0-9_]+$ ]] || exit 1
  # Full SHOW CREATE TABLE includes indexes, FKs, constraints and auto-increment.
  query "SHOW CREATE TABLE $source_db.$table" >"$tmp/source.ddl"
  query "SHOW CREATE TABLE $restore_db.$table" >"$tmp/restore.ddl"
  test -s "$tmp/source.ddl"
  cmp -s "$tmp/source.ddl" "$tmp/restore.ddl" || { echo "FAIL restored DDL: $table"; exit 1; }
  query "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$source_db' AND TABLE_NAME='$table' ORDER BY ORDINAL_POSITION" >"$tmp/columns"
  query "SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='$source_db' AND TABLE_NAME='$table' AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX" >"$tmp/pk"
  test -s "$tmp/columns"; test -s "$tmp/pk"
  projection=""; order=""
  while IFS= read -r col; do
    [[ "$col" =~ ^[a-zA-Z0-9_]+$ ]] || exit 1
    # Hex column bytes distinguish NULL, empty string, tabs and newlines.
    projection+="IFNULL(HEX(CAST(\`$col\` AS BINARY)),'NULL'),"
  done <"$tmp/columns"
  while IFS= read -r col; do
    [[ "$col" =~ ^[a-zA-Z0-9_]+$ ]] || exit 1
    order+="\`$col\`,"
  done <"$tmp/pk"
  projection="${projection%,}"; order="${order%,}"
  query "SELECT $projection FROM $source_db.$table ORDER BY $order" >"$tmp/source.rows"
  query "SELECT $projection FROM $restore_db.$table ORDER BY $order" >"$tmp/restore.rows"
  cmp -s "$tmp/source.rows" "$tmp/restore.rows" || { echo "FAIL restored rows: $table"; exit 1; }
  rows="$(query "SELECT COUNT(*) FROM $source_db.$table")"
  test "$rows" = "$(query "SELECT COUNT(*) FROM $restore_db.$table")"
  test "$rows" = "$(wc -l <"$tmp/source.rows" | tr -d ' ')"
  echo "PASS restored table: $table ($rows rows)"
  verified=$((verified+1))
done <"$tmp/$source_db.tables"
test "$verified" = "$(wc -l <"$tmp/$source_db.tables" | tr -d ' ')"
echo "PASS backup restore: exact table definitions and row contents ($verified tables)"
echo 'INTEGRATION SANDBOX PASS — no public port, no real member, no live transport'
