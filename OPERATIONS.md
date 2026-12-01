# AyilArc — Backup & Recovery Operations

Operational runbook for administrators and operators.
Application documentation is in [README.md](README.md).

---

## 1. Design in one page

AyilArc stores two things that must be recovered **together**: PostgreSQL rows
and diagram files on disk. A database dump alone restores rows pointing at
files that no longer exist, so every archive carries both.

```
ayilarc-YYYY-MM-DD-HHMMSS.tar.gz
├── database.dump    pg_dump --format=custom
├── diagrams.tar     contents of storage/app/private/diagrams
└── manifest.json    versions, row counts, SHA-256 per part, HMAC signature
```

Three roles, deliberately separated:

| Who | Can | Cannot |
|---|---|---|
| `ayilarc` (web app) | read/write data, run migrations | `CREATE DATABASE`, restore |
| `ayilarc_restore` (operator) | create databases, run `pg_restore` | — (used only from a terminal) |
| Administrator (UI) | create, download, validate, delete backups; use the recycle bin | execute a restore |

**The web application cannot restore.** It does not hold the privileges and
there is no route that performs one. See §5 for why.

---

## 2. Point-in-time consistency

A dump at T and a file copy at T+n are not automatically consistent. Three
properties make them so here:

1. **`pg_dump` is atomic.** It runs in a REPEATABLE READ snapshot, so
   `database.dump` is a single instant, T.
2. **Diagram files are write-once.** An upload is written under a fresh UUID
   *before* its row is committed, and files are never modified in place — a
   new revision is a new file. So every file a row references already existed
   before T.
3. **Deletion is excluded during a backup.** `diagrams:prune` and permanent
   delete from the recycle bin take the same `ayilarc:backup-retention` lock
   the backup job holds, so nothing disappears between the dump and the tar.

Given 1–3 the tar is a **superset** of what the dump references. The job then
*proves* it rather than trusting it: every file referenced by a row created at
or before T must be in the tar, or the backup fails.

Capturing an already-damaged system is still possible with
`--allow-inconsistent`; the manifest then records exactly which files were
missing, so the archive never lies about its own completeness.

### Volatile tables

`cache`, `cache_locks`, `sessions`, `jobs`, `job_batches` and `failed_jobs`
are backed up as **schema only** (`--exclude-table-data`). Restoring their rows
does harm: `jobs` would replay queued work from the moment of the dump,
`cache_locks` resurrects mutexes that block future backups, and `sessions`
reinstates logins that should have ended.

---

## 3. Routine operations

### Scheduled

One cron entry drives everything:

```cron
* * * * * cd /var/www/ayilarc && php artisan schedule:run >> /dev/null 2>&1
```

| Time | Task | Purpose |
|---|---|---|
| 01:30 | `backup:run` | full archive |
| 03:00 | `backup:verify-restore` | restore the newest archive into a scratch database |
| 04:00 | `backup:prune` | apply retention |
| 04:30 | `diagrams:prune` | empty the recycle bin past its window |

Order matters: backup first, deletions afterwards.

A queue worker must be running, or manual backups stay `pending`:

```bash
php artisan queue:work --tries=1 --timeout=1900
```

Run it under systemd or supervisor in production.

### Retention policy

- keep the **7** most recent completed `daily` archives
- keep the **4** most recent completed `weekly` archives
- **always** keep the most recent completed archive, whatever its tier
- **always** keep the most recent *verified* archive
- failed rows are tidied after 7 days

The first successful backup of each ISO week is tiered `weekly`. Preview with
`php artisan backup:prune --dry-run`.

### Manual backup

Administration → Backups → **Create backup**. The button dispatches a queued
job; it never runs in the HTTP request. Or:

```bash
php artisan backup:run            # queued
php artisan backup:run --sync     # in this process
```

### Off-site copy

Set `AYILARC_OFFSITE_DISK` to a configured disk (mounted NAS, S3/MinIO). Each
completed archive is copied there. A failed copy alerts administrators and is
recorded on the backup row, but does not invalidate the local archive.

---

## 4. Recycle bin

Administration → Recycle Bin. Diagrams and projects use soft deletes and are
recoverable for `AYILARC_RECYCLE_DAYS` (default 30) days.

- **Restoring a project** also restores the diagrams deleted *with* it
  (matched to the project's own deletion time), while diagrams deleted
  separately stay deleted.
- A diagram **cannot** be restored while its project is still deleted — restore
  the project first. The UI disables the button and explains why.
- A diagram whose file vanished still restores, with a warning; the record
  comes back without a preview.
- Project codes are unique **among live projects only** (a partial index), so a
  code frees up when a project is recycled. If the code was reused while the
  project sat in the bin, restore is refused with an explanation.
- **Permanent delete** erases the file and cannot be undone. It is blocked
  while a backup is running.

---

## 5. Disaster recovery

### Why restore is not a button

1. The app would be destroying the database it is running on — `pg_restore
   --clean` must terminate the very connection serving the request.
2. A PostgreSQL dump is executable content (`CREATE FUNCTION`, `COPY ... FROM
   PROGRAM`). An upload-and-restore endpoint is a remote code execution path.
3. Restore needs DDL/ownership privileges. Granting them to the web role turns
   any future application vulnerability into full database control.
4. A worker killed mid-restore leaves neither the old nor the new state.

So the UI **validates** and hands you a command; a terminal **executes** it.

### Step 1 — validate in the UI

Administration → Backups → shield icon. The screen authenticates the archive
(HMAC signature + per-part checksums), shows row counts, diagram counts,
schema version and PostgreSQL version, and prints the exact command.

**A failing signature means the archive was not produced by this installation,
or has been altered.** No command is offered for it. Checksums alone prove only
that an archive is intact, not that it is ours — an attacker who swaps an
archive can recompute a checksum, but cannot forge the HMAC.

### Step 2 — restore from a terminal

```bash
export DB_RESTORE_USERNAME=ayilarc_restore
export DB_RESTORE_PASSWORD=...                 # operator shell only, never .env

php artisan backup:restore ayilarc-2026-11-28-013000.tar.gz --validate-only
php artisan backup:restore ayilarc-2026-11-28-013000.tar.gz
```

The command asks you to retype the filename unless `--force` is given, then:

1. authenticates the manifest, checksums and schema compatibility
2. takes a **fresh safety backup** of the current state
3. enters maintenance mode
4. restores into a **new database** and a **new diagram directory**
5. validates: required tables, row counts per table, every database-to-file
   reference, and the diagram file count
6. **switches over only if every check passes**
7. restarts queue workers and runs a health check
8. leaves the previous database and directory in place

If any step fails, the live database and files are untouched and the
application is brought back up.

### Rolling back a restore

The command prints both names. To go back:

```bash
export PGPASSWORD=...
php artisan down

psql -h 127.0.0.1 -U ayilarc_restore -d postgres -c \
  "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='ayilarc' AND pid <> pg_backend_pid();"
psql -h 127.0.0.1 -U ayilarc_restore -d postgres -c 'ALTER DATABASE ayilarc RENAME TO ayilarc_failed_restore;'
psql -h 127.0.0.1 -U ayilarc_restore -d postgres -c 'ALTER DATABASE ayilarc_old_YYYYMMDD_HHMMSS RENAME TO ayilarc;'

cd storage/app/private
mv diagrams diagrams-failed-restore
mv diagrams-old-YYYYMMDD-HHMMSS diagrams

cd /var/www/ayilarc && php artisan up && php artisan queue:restart
```

Then confirm: `php artisan tinker --execute='echo App\Models\Project::count();'`

### Cleaning up after a successful restore

Once you are satisfied, reclaim the space:

```bash
psql -h 127.0.0.1 -U ayilarc_restore -d postgres -c 'DROP DATABASE ayilarc_old_YYYYMMDD_HHMMSS;'
rm -rf storage/app/private/diagrams-old-YYYYMMDD-HHMMSS
```

Keep them until at least one verified backup has been taken from the new state.

---

## 6. Verification

```bash
php artisan backup:verify-restore                      # newest unverified
php artisan backup:verify-restore <archive> --keep     # leave scratch for inspection
```

It restores into `ayilarc_verify_<timestamp>` plus a scratch directory, checks
tables, row counts and file references, records the result against the backup,
and drops the scratch environment. Failures notify administrators.

**An archive is reported as `unverified` in the UI until this has succeeded
against it.** A backup nobody has ever restored is an untested assumption.

---

## 7. Deployment requirements

- **PostgreSQL client tools matching the server major version.** `pg_dump`
  refuses to dump from a newer server than itself. Server 15 → `postgresql-client-15`.
  `./setup.sh` installs a matching client automatically.
- **`tar` and `gzip`** on PATH.
- **`AYILARC_BACKUP_KEY`** set to a long random value. Without it, archives are
  signed with `APP_KEY`. Store a copy with your DR runbook, **outside** the
  backups — an archive you cannot authenticate cannot be restored.
- **A running queue worker**, or UI-triggered backups never start.
- **Disk headroom** on the backups disk for 11 archives (7 daily + 4 weekly).
- Roles created once:

```sql
CREATE ROLE ayilarc LOGIN PASSWORD '...' NOSUPERUSER NOCREATEDB NOCREATEROLE;
CREATE ROLE ayilarc_restore LOGIN PASSWORD '...' NOSUPERUSER CREATEDB NOCREATEROLE;
CREATE DATABASE ayilarc OWNER ayilarc;
GRANT CONNECT ON DATABASE ayilarc TO ayilarc_restore;
-- lets the operator SET ROLE to the app role and rename its database
GRANT ayilarc TO ayilarc_restore;
```

---

## 8. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| Backup stays `pending` | No queue worker | Start `php artisan queue:work` |
| "Another backup or retention task is already running" | Lock held | Wait, or clear a zombie lock: `DELETE FROM cache_locks WHERE key LIKE '%backup-retention%'` |
| Backup stuck `running` forever | Worker crashed | Reaped automatically after `AYILARC_BACKUP_TIMEOUT` + 5 min |
| "diagram file(s) … missing from storage" | Rows reference deleted files | Investigate first. To capture anyway: `backup:run --allow-inconsistent` |
| "Operator database credentials are not set" | Env vars absent | `export DB_RESTORE_USERNAME` / `DB_RESTORE_PASSWORD` |
| Signature INVALID on your own archive | `AYILARC_BACKUP_KEY` changed | Restore the original key; archives are only verifiable with the key that signed them |
| Signature INVALID only on archives made via the UI | Queue worker still running the old config | `php artisan queue:restart`. Workers hold config in memory — **always restart them after changing `.env`** |
| `pg_dump: server version mismatch` | Client older than server | Install the matching `postgresql-client-NN` |
| **419 Page Expired** on every login/POST | Session cookie not returned by the browser | See "Cookies behind a proxy or iframe" below |
| App renders unstyled, CSS does not load | Absolute `http://` asset URLs on an https page | Already fixed by root-relative URLs; if it recurs, check nothing reintroduced `asset()`/absolute `route()` |

### Cookies behind a proxy or iframe

Laravel defaults to `SameSite=Lax`, which browsers do **not** send when the app
is framed by another origin, or in some cross-site POST flows. The session
cookie never comes back, CSRF validation fails, and every POST returns
**419 Page Expired**.

When AyilArc is embedded cross-site **and** served over HTTPS:

```dotenv
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=none
SESSION_PARTITIONED_COOKIE=true
```

`SameSite=None` is only honoured together with `Secure`; `Partitioned` (CHIPS)
keeps it working as browsers retire unpartitioned third-party cookies.

**Do not set these on a plain-HTTP intranet deployment.** `Secure` cookies are
never sent over `http://`, so enabling them there locks every user out. A
normal same-origin HTTPS install should also leave them unset and keep the
stricter `Lax` default.
