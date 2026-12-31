# ENSET backup and recovery guide

**Version 2 · PostgreSQL · Laravel 13**

The web app can keep existing sessions usable during a short Supabase outage. A separate job saves dated, encrypted copies for recovering deleted or damaged data. This package contains the source code and a demonstration with fictional data. Live database credentials and production data are excluded. The feature starts disabled.

Read the two-page audit in `docs/Backup-Audit.pdf` and inspect the synthetic test transcript in `docs/backup-drill.txt`.

## 1. Prove the design locally

Use a clean checkout on Linux or WSL, as a non-root user. Install PHP 8.4 with PDO PostgreSQL, Composer, Python 3.10+ with venv, Bash, OpenSSL, GnuPG 2.4 and the PostgreSQL server and client tools. Include pg_config, initdb, pg_ctl, pg_dump, pg_restore and psql. The drill was tested on PostgreSQL 18.

Run these commands from the project root. The drill runs without a Supabase account or a frontend build.

```bash
composer install
python3 -m venv ops/.venv
. ops/.venv/bin/activate
python -m pip install -r ops/requirements.txt
bash tests/standby/run.sh
```

The drill creates a private primary, a standby and disposable restore instances. It uses Unix sockets, real Laravel requests with encrypted session cookies and synthetic fixtures. It deliberately tries a wrong key, a damaged archive, missing tables, incorrect reader permissions and expired data. Expected failures appear in the terminal. Look for **Backup and standby drill passed.** The temporary databases are removed on exit.

For the regular application test suite, build the React app before running PHPUnit. The homepage test needs the generated SPA. Use an isolated checkout with no production configuration.

```bash
(cd frontend && npm ci --ignore-scripts && npm run build)
APP_KEY="base64:$(openssl rand -base64 32)" vendor/bin/phpunit
```

## 2. Prepare the standby

Choose a private PostgreSQL instance independent of Supabase. Allow connections from the web server and the scheduler. Provide space for both current and staged tables, indexes and transaction logs. Use a fresh, empty database. The owner needs permission to create a role and schemas. Keep the owner credentials off the web server.

**Upgrading from version 1.** Version 2 uses a different inventory and deployment ID. Provision a fresh standby on a separate instance, run the first refresh and test it before switching the web configuration. Keep the old deployment intact until the new check passes. The initialization script creates a cluster-wide role and runs once. Never run it against Supabase.

In psql connected to the empty destination as its owner, from the project root, run the following. Replace `enset-prod` with the same unique label everywhere in this deployment. Use a different label for staging.

```sql
\set deployment_id enset-prod
\i ops/standby-init.sql
\password enset_reader
```

The web role has read access to the standby only. Reserve the schemas `enset_control`, `enset_snapshot` and `enset_next` for these jobs. Run no migrations, seeders or manual edits there. A deployment ID catches mismatched destinations. Independently verify the source URL points at the correct project.

## 3. Configure the workers

Use a scheduler outside the web container. Install Python dependencies as in section 1. Use direct or session-mode PostgreSQL connections to the same source database for the worker and pg_dump. Use verified TLS where supported, supply the host CA when required, and percent-encode special characters in URL credentials. The source reader must be able to see all intended rows. Row filtering causes the job to fail. Preserve the source security policies.

| Setting | Refresh worker | Archive worker | Verification and drill | Laravel |
|---|---|---|---|---|
| DB_STANDBY_ID | Same label | Same label | Same label | Same label |
| SNAPSHOT_SOURCE_URL | Primary read access | Primary export access | Omit | Omit |
| SNAPSHOT_TARGET_URL | Standby owner | Omit | Omit | Omit |
| DB_STANDBY_MAX_AGE | 1800 | Omit | Omit | 1800 |
| BACKUP_DIR | Omit | Private archive directory | Same directory | Omit |
| BACKUP_KEY_FILE | Omit | Private key file | Matching key file | Omit |
| BACKUP_WORK_DIR | Omit | Protected scratch directory | Protected scratch directory | Omit |
| DB_STANDBY_URL | Omit | Omit | Omit | Standby reader only |

The app keeps its existing primary connection settings. Example worker URL format, with placeholders only, is `postgresql://USER:PASSWORD@HOST:5432/DATABASE?sslmode=verify-full`. Use your scheduler's secret store. If using the supplied cron example, each protected shell file should contain only the settings for that worker, one `export NAME='value'` per line. Keep these files outside the project and readable only by the scheduler.

Set up an encrypted scratch volume with enough space for a plaintext dump and restored cluster. The drill needs a short local socket path. Mount the archive folder on durable storage outside the database and app hosts. Protect it with separate access controls, object versioning or immutable copies. The example below assumes the parent directories are provisioned and writable by the dedicated worker account.

```bash
export BACKUP_DIR=/mnt/enset-archives
export BACKUP_KEY_FILE=/etc/enset/recovery.key
export BACKUP_WORK_DIR=/mnt/enset-private
mkdir -p -m 700 "$BACKUP_DIR" "$BACKUP_WORK_DIR"
# First installation only. Never overwrite a key used by prior archives.
(umask 077; set -C; openssl rand -base64 32 > "$BACKUP_KEY_FILE")
```

Save a second copy of the key in an independent secret vault. Losing the key prevents decryption. Keep old keys available for their corresponding archives when rotating. GnuPG handles encryption. Private scratch directories are normally removed at exit. Check for leftovers after crashes.

Run each command with the corresponding worker settings, from the checkout root.

```bash
ops/.venv/bin/python ops/refresh_standby.py
ops/.venv/bin/python ops/backup.py create
ops/.venv/bin/python ops/backup.py verify latest --max-hours 26
ops/.venv/bin/python ops/backup.py drill latest
```

The first refresh transfers all listed application tables. Later runs scan the source and destination. Only changed tables cross the network in full. A repeatable-read transaction keeps the source consistent. Existing requests finish on the old version before publication. Missing required columns or a failed copy roll back the refresh. Intentional removal of previously tracked columns needs a reviewed schema update and a newly initialized destination.

The archive worker creates a new directory each time. Its encrypted manifest and dump use the same PostgreSQL snapshot. It decrypts and checks both files before publishing. `verify` checks the key, deployment, checksum, archive list and optional age. `drill` also restores into an isolated local PostgreSQL instance and compares public application table names, row counts and content checksums. It never accepts a production restore target. Run only trusted dumps on an isolated worker.

## 4. Enable the web fallback

Keep the original APP_KEY and primary DB settings. Configure these variables on the web host. First leave the switch off, rebuild the app and test the reader. Replace the placeholder URL and configure the CA for your provider.

```dotenv
DB_CONNECTION=pgsql
DB_CONNECT_TIMEOUT=3
SESSION_DRIVER=cookie
CACHE_STORE=file
DB_STANDBY_ENABLED=false
DB_STANDBY_ID=enset-prod
DB_STANDBY_URL="postgresql://enset_reader:ENCODED_PASSWORD@standby.example.org:5432/enset?sslmode=verify-full"
DB_STANDBY_MAX_AGE=1800
DB_STANDBY_RETRY_AFTER=10
```

Run `php artisan standby:check --deep` with the web deployment configuration. It verifies reader privileges, table structure, deployment identity, snapshot age, counts and content checksums. The normal check omits the full content scans. Once the deep check passes, set `DB_STANDBY_ENABLED=true` and redeploy or refresh Laravel's configuration cache. To revert, disable this flag and reload the configuration.

On an API request, Laravel probes whether the primary is writable. A connection failure or a read-only server activates the standby if its checks pass. The browser shows the snapshot time and the API returns `X-Database-Mode` and `X-Snapshot-At`. Signed-in users can browse and log out. New logins, edits, password actions and uploads pause. Rejected changes are never queued. If connectivity drops during a write, verify the outcome before submitting it again.

After the cooldown, the next request checks the primary again. Each container keeps its own timer. No standby changes flow back. The ten-second setting is a retry interval, not a recovery guarantee. Connection attempts, DNS, network delays and traffic affect observed recovery. The public SPA and `/up` do not prove database readiness.

## 5. Schedule, monitor and rehearse

Adapt `ops/crontab.example` to the private host. The example refreshes every five minutes, archives daily, verifies age daily and restores weekly. Set up alerts for job failures, missing runs, low storage, and refresh age approaching the limit. Check transfer costs and database CPU during a rehearsal. Every selected table is scanned even when the job reuses all tables.

The default 30-minute limit starts at capture. A 12-minute-old copy has at most 18 minutes left. Role, membership or suspension changes since that capture may be absent. Use synthetic exam accounts. Leave failover off for data that cannot tolerate stale authorization. The standby contains personal records, attachments, messages and password hashes needed for Sanctum session validation. It clears remember tokens and excludes cache, jobs, reset tokens and sessions. Protect it like the primary.

Set retention on the external archive store. For example, keep 14 daily copies and eight weekly copies when school policy permits. The scripts never prune archives. Arrange separate off-site replication, monitor capacity and periodically restore from the off-site location. A daily export can miss almost a day of changes even when every run succeeds. Use provider recovery features when a shorter recovery window is required.

**Before the exam**, refresh, check the timestamp, verify an archive, and sign in while Supabase is available. Demonstrate failure on disposable instances with the supplied drill. Do not stop the shared production database.

## 6. Recover from accidental deletion

1. Preserve the existing archives. Identify a trusted directory captured before the mistake. Use its explicit path instead of `latest`.
2. Run the checks below with the matching key. Use a fresh destination on the protected scratch volume.
3. Restore into a new, isolated database with an empty default public schema and necessary dependencies. The example uses a preconfigured libpq service named `enset_recovery_test`. Confirm its host and database independently. The restore list skips only the duplicate creation of the existing public schema.

```bash
version=/mnt/enset-archives/REPLACE_WITH_SELECTED_DIRECTORY
dest=/mnt/enset-private/recovery-review
ops/.venv/bin/python ops/backup.py verify "$version"
ops/.venv/bin/python ops/backup.py drill "$version"
ops/.venv/bin/python ops/backup.py extract "$version" "$dest"
pg_restore --no-owner --no-privileges --single-transaction --exit-on-error \
  --use-list="$dest/restore.list" --dbname='service=enset_recovery_test' "$dest/public.dump"
```

4. Inspect affected records, schema, indexes, relationships, sequences, access policies and representative application queries. Rebuild required roles and permissions before serving traffic. Invalidate stale sessions and tokens. Recover only the reviewed data or perform a separately approved cutover. Preserve the current primary until reconciliation is complete. Remove plaintext recovery files securely when finished.

The [PostgreSQL export](https://www.postgresql.org/docs/18/app-pgdump.html) covers the **public schema**. Other schemas, global roles and externally installed extensions may be needed separately. Check the [PostgreSQL restore options](https://www.postgresql.org/docs/18/app-pgrestore.html) before recovery. Supabase Auth and external files require separate procedures. The [Supabase backup guide](https://supabase.com/docs/guides/platform/backups) explains the Storage limitation. The archive includes private public-schema contents such as credentials stored as hashes. Keep all archives encrypted.
