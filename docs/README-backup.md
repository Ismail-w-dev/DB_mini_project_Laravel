# Vie étudiante ENSET | Database backup and recovery

**Laravel 13 · React 19 · PostgreSQL on Supabase · Backup version 2**

We added two ways to protect the ENSET student-life website. If Supabase goes offline, students and staff who are already signed in can keep browsing a recent copy. If someone accidentally deletes a record, an administrator can recover an earlier version from an encrypted archive.

**We tested both paths locally with fictional data.** The feature is disabled by default. The production site still needs an independent PostgreSQL instance, protected archive storage, credentials and scheduled jobs.

## 1. Why we built two kinds of backup

Imagine that a student opens the room calendar before an exam. Two different problems could occur.

| What goes wrong | What helps | Why |
|---|---|---|
| Supabase becomes unreachable for several minutes. | **Read-only standby** | Laravel can read room data from a copy prepared before the outage. |
| Someone deletes a room and the next refresh copies that deletion. | **Dated recovery archive** | The administrator can restore a version from before the deletion and recover the missing record. |

A standby answers **“How do we keep people browsing?”** An archive answers **“How do we get yesterday’s data back?”** We need both because a perfectly synchronized copy can contain the same mistake as the original.

## 2. How the pieces fit together

```text
                           React website
                                |
                           Laravel API
                                |
                     Is the primary writable?
                       /                  \
                     Yes                  No
                      |                    |
              Supabase PostgreSQL    Check the standby
              normal reads/writes       /          \
                      |             usable         unsafe or stale
                      |                |                 |
                      |           browse only         HTTP 503
                      |
                      +-- Refresh job --> Independent PostgreSQL standby
                      |
                      +-- Archive job --> Dated encrypted files
                                                   |
                                          Isolated restore test
```

Supabase remains the only database that receives application writes. The two background jobs read from Supabase independently. The website never needs the archive encryption key or the standby owner's password.

We chose PostgreSQL for the standby because the application uses PostgreSQL-specific queries. Several domain tables, including `club`, `activite` and `reservation`, were originally created directly in Supabase. Running Laravel migrations alone cannot reconstruct the complete application database.

## 3. What users experience during an outage

| Situation | Website behavior |
|---|---|
| Supabase is healthy | The site works normally. |
| Supabase is unreachable or read-only, and a usable snapshot exists | Existing sessions can browse. The site displays the snapshot time in French, English or Arabic. |
| Someone tries to log in, edit a profile, upload a file, approve a request or book a room | The API returns HTTP 503 with `database_read_only`. The user must submit the change again later. |
| Someone logs out while the standby is available | Laravel signs them out on the current device. |
| The copy is too old, invalid or unreachable | Protected requests return HTTP 503 with `database_unavailable`. |
| Supabase recovers | After the cooldown, the next successful primary check restores normal service automatically. |

**Why pause bookings?** If two servers independently accept a booking for the same room and time, both people could receive confirmation. Keeping one writer avoids that conflict. The application does not queue rejected edits or copy changes back to Supabase.

We also checked actions that appear to be simple reads. Opening a chat normally marks messages as read, and visiting the clubs page can trigger automatic archiving. We skip those writes during failover. The browser receives `X-Database-Mode` and, when using the standby, `X-Snapshot-At`.

## 4. How the standby stays consistent

1. **Read one version of the source.** The Python worker opens a PostgreSQL `REPEATABLE READ`, read-only transaction. It sees related tables at the same point in time, even when people are updating the primary.
2. **Check the structure.** The worker confirms that required tables and columns exist. A missing required column stops publication and leaves the last successful copy available.
3. **Compare the contents.** Each database computes a row count and a SHA-256 checksum for each selected table. Changing room A1 to B2 changes the checksum even though the table still contains one row.
4. **Copy changed tables.** PostgreSQL `COPY` transfers each changed table in full to a temporary schema. The worker verifies its contents and recreates primary keys. Unchanged tables remain in place. The comparison still scans the selected tables on both databases.
5. **Publish in one transaction.** An advisory lock prevents two refresh jobs from running together. A second lock lets active readers finish before publication. A request sees one consistent version from start to finish.
6. **Check before serving.** Laravel checks the deployment ID, reader permissions, schema, timestamp and user directory. The separate `--deep` command also checks every published table's count and checksum.

The standby omits jobs, sessions, password-reset tokens and cache entries. It clears remember-me tokens. It still contains personal records, messages, attachments and password hashes used by Sanctum to validate sessions. Protect it as carefully as the primary.

## 5. How we recover deleted data

The archive job uses `pg_dump` to export the application's `public` schema. It records the table names, row counts and checksums from the same PostgreSQL snapshot in a manifest. GnuPG encrypts the dump and manifest. Each successful run creates a new dated directory.

| Command | What it proves or produces |
|---|---|
| `python3 ops/backup.py create` | Creates a new encrypted archive, decrypts it for verification and publishes it after the checks pass. |
| `python3 ops/backup.py verify latest --max-hours 26` | Checks the key, deployment, file integrity, archive list and age. |
| `python3 ops/backup.py drill latest` | Restores the archive into a disposable local PostgreSQL instance and compares table contents with the manifest. |
| `python3 ops/backup.py extract VERSION DESTINATION` | Extracts a selected archive into a new private directory for a reviewed recovery. Replace both placeholders with paths. |

**Our first archive passed file verification.** The restore still failed because the new database already had a `public` schema. We corrected the restore list to skip that duplicate creation and ran the restore again successfully. This is why we test actual restoration.

For an accidental deletion, choose the dated archive captured **before** the mistake. Restore it in isolation, inspect the affected records and relationships, then recover the reviewed data. Never overwrite the live database as part of a demonstration. The full recovery procedure is in `docs/standby.md`.

## 6. Run the exam demonstration

Use a clean copy of the project on Linux or WSL as a non-root user. Install PHP 8.4 with PDO PostgreSQL, Composer, Python 3.10 or later with venv, Bash, OpenSSL, GnuPG 2.4, and PostgreSQL server and client tools. We used PostgreSQL 18.

Run these commands from the extracted project root.

```bash
composer install
python3 -m venv ops/.venv
. ops/.venv/bin/activate
python -m pip install -r ops/requirements.txt
bash tests/standby/run.sh
```

The drill starts temporary PostgreSQL instances, uses fictional accounts and sends requests through Laravel with real session cookies. It runs without a Supabase account or a frontend build. It deliberately tests invalid data, incorrect keys and downtime, so warnings are expected.

The final success message is `Backup and standby drill passed.`

### What to show the examiner

| Step | Result observed in the local drill |
|---|---|
| Change room A1 to B2 during a refresh | The active reader finished on A1. The next reader saw B2. The worker transferred one table and reused 39. |
| Run another refresh without changing data | The worker transferred zero tables and reused all 40. |
| Stop the primary | Student and administrator dashboards worked. Rooms, clubs, calendar and chat were readable. |
| Test permissions and writes | A student received HTTP 403 for the admin user list. Bookings, edits, deletions and new logins received HTTP 503. |
| Return the primary to service | The room changed from standby value B2 to current primary value C3 after the retry interval. |
| Delete a test record between two archives | With the source stopped, both archives restored successfully. Each matched its own 49-table manifest. |
| Try a wrong key, a truncated archive or an expired snapshot | The relevant checks rejected each case. |

The **40 standby tables** served selected application reads. The **49 archived tables** covered the broader public schema in the test fixture. These counts can differ on a live database. The existing Laravel suite also passed **174 tests with 1,909 assertions**.

## 7. Enable it on a real deployment

The local drill creates disposable databases. It does not configure production. Follow `docs/standby.md` for the exact commands, credentials and recovery procedure.

1. Create an empty PostgreSQL database on an independent server. Initialize it with `ops/standby-init.sql` and set the password for the restricted `enset_reader` role. Run that script only on the empty standby.
2. Configure a private worker outside the web container. Give it the primary read URL, standby owner URL and matching deployment ID. Run `python3 ops/refresh_standby.py`.
3. Configure the archive job with protected storage, private scratch space and a separate key file. Store a second copy of the key in an independent vault. Create, verify and restore a first archive.
4. Keep Laravel's existing primary credentials and `APP_KEY`. Configure the standby reader with the switch off. Run `php artisan standby:check --deep`.
5. Once the checks pass, set `DB_STANDBY_ENABLED=true`, reload the configuration and monitor the jobs. To disable failover, switch it back to `false` and reload.

| Laravel setting | Value or purpose |
|---|---|
| `DB_CONNECTION` | `pgsql` for the primary |
| `SESSION_DRIVER` and `CACHE_STORE` | `cookie` and `file` keep session handling and rate limits available during an outage |
| `DB_STANDBY_ID` | A label shared by Laravel, the workers and the intended standby |
| `DB_STANDBY_URL` | Private PostgreSQL URL for the read-only web role |
| `DB_STANDBY_MAX_AGE` | `1800` seconds, measured from capture |
| `DB_STANDBY_RETRY_AFTER` | `10` seconds before the next request may retry the primary |

The example in `ops/crontab.example` refreshes every five minutes, creates a daily archive, verifies it daily and performs a weekly restore drill. Install and monitor these jobs separately. The scripts retain previous archives. Set a retention policy and monitor storage space.

## 8. What we can and cannot promise

- **Availability.** The site still depends on its web server, network, current session and a usable standby. No design here guarantees continuous uptime.
- **Freshness.** With a 30-minute limit, a copy already 12 minutes old can serve for at most another 18 minutes. Recent bookings, suspensions and permission changes may be missing.
- **Recovery point objective (RPO).** This is how much recent work the team can afford to lose. A daily archive schedule can leave almost 24 hours of changes outside the latest archive, even when every job succeeds.
- **Recovery time objective (RTO).** This is how quickly service should return. The 10-second retry interval controls when Laravel checks again. Network timeouts, traffic and restoration time also matter.
- **Coverage.** The archive covers the application's public schema. Supabase Auth, external Storage files, server roles and extensions may need separate recovery procedures. The standby is designed for reading and lacks parts of the original schema.

## 9. Where to find the work

All paths below are relative to the extracted project root.

| File | Responsibility |
|---|---|
| `app/Http/Middleware/UseDatabaseStandby.php` | Chooses a database before authentication and blocks unsafe requests during an outage. |
| `app/Services/StandbySnapshot.php` | Opens and validates a read-only snapshot. |
| `routes/console.php` | Registers the `standby:check` command. |
| `config/standby-schema.json` and `config/standby-fingerprint.sql` | Define required columns and the shared content check. |
| `ops/standby-init.sql`, `ops/refresh_standby.py` and `ops/pg_support.py` | Prepare, compare and publish the standby. |
| `ops/backup.py` and `ops/crontab.example` | Manage archive creation, verification, restoration and scheduling. |
| `frontend/src/components/DatabaseNotice.jsx` | Displays the database status and snapshot time. |
| `tests/standby/run.sh` and `docs/backup-drill.txt` | Reproduce the demonstration and show its recorded results. |
| `docs/Backup-Audit.pdf` and `docs/standby.md` | Explain the design corrections and provide the deployment and recovery guide. |

## Short oral explanation

> We kept Supabase as the only writer. If it goes offline, signed-in users can consult a recent PostgreSQL copy, but they cannot book a room or change data. We also keep encrypted, dated archives because a refresh can copy an accidental deletion. We proved the difference by stopping the primary and restoring two archive versions, one from before a deletion and one from after it.
