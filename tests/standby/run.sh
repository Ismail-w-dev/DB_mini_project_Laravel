#!/usr/bin/env bash
# Run from a clean checkout as a non-root user. All servers use private Unix sockets.
set -euo pipefail
cd "$(dirname "$0")/../.."
export PATH="$(pg_config --bindir):$PATH"
TEST_TMP="$(mktemp -d /tmp/enset-test.XXXXXXXX)"
export TEST_TMP
umask 077
export BACKUP_WORK_DIR="$TEST_TMP"
unset PGOPTIONS PGDATABASE PGHOST PGSERVICEFILE PGUSER PGPORT PGHOSTADDR PGSERVICE
export PGUSER=exam PGPORT=5432 PGDATABASE=postgres
start_db() {
    pg_ctl -D "$TEST_TMP/$1" -l "$TEST_TMP/$1.log" -o "-k $TEST_TMP/$1 -h '' -p 5432" -w start || { cat "$TEST_TMP/$1.log"; exit 1; }
}
stop_db() {
    pg_ctl -D "$TEST_TMP/$1" -m fast -w stop
}
cleanup() {
    if [[ -d "$TEST_TMP/keyring" ]]; then gpgconf --homedir "$TEST_TMP/keyring" --kill gpg-agent || true; fi
    for name in primary backup; do
        if [[ -f "$TEST_TMP/$name/postmaster.pid" ]]; then stop_db "$name"; fi
    done
    rm -rf -- "${TEST_TMP:?}"
}
trap cleanup EXIT
for name in primary backup; do
    initdb --no-locale -E UTF8 --no-sync -A trust -U exam -D "$TEST_TMP/$name" >/dev/null
    start_db "$name"
done
export APP_CONFIG_CACHE="$TEST_TMP/config.php" APP_KEY="base64:$(openssl rand -base64 32)"
export APP_ENV=local APP_DEBUG=false LOG_CHANNEL=stderr APP_URL=http://localhost
export DB_CONNECTION=pgsql DB_HOST="$TEST_TMP/primary" DB_PORT=5432 DB_SSLMODE=disable
export DB_DATABASE=postgres DB_USERNAME=exam DB_PASSWORD='' DB_URL='' DB_SEARCH_PATH=public
export SESSION_DRIVER=cookie CACHE_STORE=file DB_STANDBY_ENABLED=true DB_STANDBY_RETRY_AFTER=0
export SANCTUM_STATEFUL_DOMAINS=localhost:5173 DB_STANDBY_MAX_AGE=1800
export DB_STANDBY_ID=enset-test
export SNAPSHOT_SOURCE_URL="host=$DB_HOST dbname=postgres user=exam"
export SNAPSHOT_TARGET_URL="host=$TEST_TMP/backup dbname=postgres user=exam"
export DB_STANDBY_URL="postgresql://enset_reader@localhost/postgres?host=$TEST_TMP/backup&sslmode=disable"
primary() { psql -Xq -h "$DB_HOST" -v ON_ERROR_STOP=1 "$@"; }
backup() { psql -Xq -h "$TEST_TMP/backup" -v ON_ERROR_STOP=1 "$@"; }
check_api() { php tests/standby/request.php "$1" "$2" "$3" "$4" "${5:-}"; }
expect_failure() {
    if "$@"; then echo "Unexpected success for $1" >&2; exit 1; fi
}
php artisan migrate --no-interaction --quiet
primary -v hash="$(php -r 'echo password_hash("example", PASSWORD_BCRYPT);')" -f tests/standby/fixture.sql
backup -v deployment_id="$DB_STANDBY_ID" -f ops/standby-init.sql
check_api GET /sanctum/csrf-cookie 204 -
check_api POST /api/login 200 primary test@example.org
TEST_STUDENT=1 check_api GET /sanctum/csrf-cookie 204 -
TEST_STUDENT=1 check_api POST /api/login 200 primary student@example.org
echo "=== Initial publication and readiness ==="
expect_failure php artisan standby:check
python3 ops/refresh_standby.py
php artisan standby:check --deep
DB_STANDBY_ID=wrong-site expect_failure php artisan standby:check
DB_STANDBY_ID=wrong-site expect_failure python3 ops/refresh_standby.py
backup -c "GRANT UPDATE ON enset_snapshot.espace TO enset_reader"
expect_failure php artisan standby:check
backup -c "REVOKE UPDATE ON enset_snapshot.espace FROM enset_reader"
[[ "$(backup -Atc 'SELECT bool_and(remember_token IS NULL) FROM enset_snapshot.users')" = t ]]
[[ "$(backup -Atc "SELECT count(*) FROM pg_tables WHERE schemaname='enset_snapshot' AND tablename IN ('sessions','cache','jobs','password_reset_tokens')")" = 0 ]]
if backup -U enset_reader -c "SET default_transaction_read_only=off" -c 'DELETE FROM enset_snapshot.users' 2>/dev/null; then
    echo "Reader unexpectedly has write privileges"; exit 1
fi
echo "=== Dated archives, corruption and recovery ==="
export BACKUP_DIR="$TEST_TMP/archive" BACKUP_KEY_FILE="$TEST_TMP/secret" GNUPGHOME="$TEST_TMP/keyring"
mkdir -m 700 "$GNUPGHOME"
openssl rand -base64 32 > "$BACKUP_KEY_FILE"
archive="$(python3 ops/backup.py create)"
python3 ops/backup.py verify latest --max-hours 1
expect_failure python3 ops/backup.py verify latest --max-hours 0
cp -r "$archive" "$TEST_TMP/broken"
truncate -s 100 "$TEST_TMP/broken/public.dump.gpg"
expect_failure python3 ops/backup.py verify "$TEST_TMP/broken"
openssl rand -base64 32 > "$TEST_TMP/wrong"
BACKUP_KEY_FILE="$TEST_TMP/wrong" expect_failure python3 ops/backup.py verify "$archive"
primary -c "DELETE FROM exam_archive_probe"
newer="$(python3 ops/backup.py create)"
[[ "$archive" != "$newer" && -f "$archive/public.dump.gpg" ]]
python3 ops/backup.py extract "$archive" "$TEST_TMP/plain"
[[ -s "$TEST_TMP/plain/restore.list" ]]
echo "Checking archive still has the deleted test row"
python3 - "$TEST_TMP/plain/manifest.json" <<'PYTEST'
import json, sys
with open(sys.argv[1]) as f:
    if json.load(f)["tables"]["exam_archive_probe"]["rows"] != 1:
        sys.exit("Missing recovery test row")
PYTEST
[[ "$(primary -Atc 'SELECT count(*) FROM exam_archive_probe')" = 0 ]]
echo "=== Change detection, overlapping workers and safe publication ==="
primary -c "UPDATE espace SET num_espace='B2'"
python3 tests/standby/locking.py
python3 ops/refresh_standby.py | grep '"transferred": 0'
backup -c "UPDATE enset_snapshot.espace SET num_espace='BAD'"
expect_failure php artisan standby:check --deep
python3 ops/refresh_standby.py | grep '"transferred": 1,'
[[ "$(backup -Atc 'SELECT num_espace FROM enset_snapshot.espace')" = B2 ]]
backup -c "DELETE FROM enset_snapshot.espace"
expect_failure php artisan standby:check --deep
python3 ops/refresh_standby.py
backup -c 'ALTER TABLE enset_snapshot.activite RENAME COLUMN id_ade TO missing'
expect_failure php artisan standby:check
python3 ops/refresh_standby.py
php artisan standby:check --deep
echo "=== A reachable read-only primary is not writable ==="
primary -c "ALTER ROLE exam SET default_transaction_read_only=on"
check_api GET /api/user 200 standby test@example.org
check_api POST /api/reservations 503 standby database_read_only
primary -c "SET default_transaction_read_only=off" -c "ALTER ROLE exam RESET default_transaction_read_only"
check_api GET /api/user 200 primary test@example.org
echo "=== Incomplete source must not replace a good copy ==="
primary -c "UPDATE espace SET num_espace='C3'; ALTER TABLE activite RENAME COLUMN id_ade TO missing"
expect_failure python3 ops/refresh_standby.py
primary -c "ALTER TABLE activite RENAME COLUMN missing TO id_ade; ALTER TABLE bureau RENAME TO bureau_missing"
expect_failure python3 ops/refresh_standby.py
primary -c "ALTER TABLE bureau_missing RENAME TO bureau"
stop_db primary
echo "=== Recover the earlier version without the source database ==="
python3 ops/backup.py drill "$archive"
python3 ops/backup.py drill latest
echo "=== Session continuity, permissions and blocked writes ==="
check_api GET /up 200 -
check_api GET /api/user 200 standby test@example.org
check_api GET /api/espaces 200 standby B2
check_api GET /api/clubs 200 standby Robotique
check_api GET /api/dashboard 200 standby Robotique
check_api GET '/api/calendrier?debut=2026-12-01&fin=2026-12-31' 200 standby B2
check_api GET /api/chat/conversations/1/messages 200 standby Question
[[ "$(backup -Atc 'SELECT user_two_last_read_id FROM enset_snapshot.chat_conversations')" = 0 ]]
TEST_STUDENT=1 check_api GET /api/user 200 standby student@example.org
TEST_STUDENT=1 check_api GET /api/dashboard 200 standby Robotique
TEST_STUDENT=1 check_api GET /api/admin/users 403 standby
check_api POST /api/reservations 503 standby database_read_only
check_api PUT /api/account/profile 503 standby database_read_only
check_api POST /api/login 503 standby database_read_only
check_api DELETE /api/clubs/1 503 standby database_read_only
backup -c "INSERT INTO enset_snapshot.user_sanctions (id, user_id, created_by, type, reason)
 SELECT 1, '11111111-1111-4111-8111-111111111111', id_utilisateur, 'suspension', 'Fixture' FROM enset_snapshot.users WHERE role='administration'"
TEST_STUDENT=1 check_api GET /api/user 403 standby account_suspended
TEST_STUDENT=1 check_api GET /api/user 401 standby
echo "=== Expiry, future timestamps, failback and logout ==="
backup -c "UPDATE enset_snapshot.snapshot_info SET captured_at=now()+interval '1 day'"
check_api GET /api/user 503 unavailable database_unavailable
backup -c "UPDATE enset_snapshot.snapshot_info SET captured_at=now()-interval '1 day'"
check_api GET /api/user 503 unavailable database_unavailable
if php artisan standby:check; then echo "Old copy accepted"; exit 1; fi
backup -c "UPDATE enset_snapshot.snapshot_info SET captured_at=now()"
export DB_STANDBY_RETRY_AFTER=3
check_api GET /api/espaces 200 standby B2
start_db primary
check_api GET /api/espaces 200 standby B2
sleep 3
check_api GET /api/espaces 200 primary C3
export DB_STANDBY_RETRY_AFTER=0
stop_db primary
check_api POST /api/logout 204 standby
check_api GET /api/user 401 standby
stop_db backup
check_api GET /api/user 503 unavailable database_unavailable
echo "Backup and standby drill passed."
