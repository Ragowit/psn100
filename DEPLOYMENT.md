# Deployment

Production runs on AlmaLinux 10 with nginx, PHP 8.6 (Remi, php-fpm) and MySQL 9.7 LTS,
behind Cloudflare. The server itself (nginx, php-fpm, cron, backups) is built from a
separate install package; this file only covers what the app needs from it.

## Checklist

- [ ] `database/psn100.sql` and `database/histograms.sql` are imported
- [ ] `DB_HOST`, `DB_NAME`, `DB_USER` and `DB_PASSWORD` reach both php-fpm and cron, as environment
  variables or in `/etc/psn100/database.env` (see [Database credentials](#database-credentials))
- [ ] `IGDB_CLIENT_ID` and `IGDB_CLIENT_SECRET` reach cron (see [IGDB](#igdb))
- [ ] nginx routes, blocks and protects paths as below
- [ ] At least one `admin_user` row exists
- [ ] Cron jobs run via the PHP CLI
- [ ] [Verification](#verification) passes

## Requirements

- **nginx** with php-fpm over a Unix socket
- **PHP 8.6** with `pdo_mysql`, `curl`, `gd`, `mbstring`, `intl`, `bcmath`, `gmp`, `zip`
- **MySQL 9.7 LTS** (`database/histograms.sql` uses `AUTO UPDATE` histograms, which need 8.4+)

## Database

Import `database/psn100.sql` (structure only; includes indexes and CHECK constraints), then
`database/histograms.sql`. Re-run the histogram script after large bulk imports.
`player_ranking` and `trophy_earned` are intentionally left without histograms; see the
comments in the script.

## nginx

The document root is `wwwroot/`. The server block must:

- send unknown paths to the front controller: `try_files $uri $uri/ /index.php?$query_string;`
- return 403 for `/cron`, `/config`, `/classes`, dotfiles, `database.php` and
  `init.php`
- run only these PHP files when they are opened by address: `index.php`, `add_to_queue.php`,
  `check_queue_position.php`, `igdb_filter_options.php`, `scan_log_poll.php` and
  `stream/index.php` (the OBS overlay at `/stream/`), and return 404 for every other `.php`
  outside `/admin/`
- protect `/admin/` with `auth_basic` and an htpasswd file kept outside the document root
- use the client IP from Cloudflare (`real_ip_header CF-Connecting-IP` plus Cloudflare's
  ranges in `set_real_ip_from`)

With nginx's real-IP module in place, `TRUSTED_PROXY_IPS` can stay unset; set it
only if PHP itself sees a proxy as `REMOTE_ADDR` (see [README.md](README.md)).

## Admin access

Admin has two layers: nginx HTTP Basic auth and the application login against `admin_user`
(session + CSRF). Create the HTTP Basic user with `htpasswd` and the application user like
this:

```bash
php -r "echo password_hash('your-password', PASSWORD_DEFAULT), PHP_EOL;"
```

```sql
INSERT INTO admin_user (username, password_hash) VALUES ('admin', '$2y$10$...');
```

The application login lets an IP address try five times in 15 minutes (`ip_rate_limit`).

## Cron

Cron scripts must run from the CLI. They answer 403 to any HTTP request, and nginx blocks
`/cron/` as well.

| Script | Schedule |
|--------|----------|
| `wwwroot/cron/5th_minute.php` | Every 5 minutes |
| `wwwroot/cron/30th_minute.php worker=N` | Every minute per worker, wrapped in `flock -n` |
| `wwwroot/cron/hourly.php` | Hourly |
| `wwwroot/cron/daily.php` | Daily. It goes on to `psnp_plus.php`, which needs no schedule of its own |
| `wwwroot/cron/weekly.php` | Weekly |
| `wwwroot/cron/igdb.php` | Every 10 minutes |

Cron jobs retry forever on purpose (see [AGENTS.md](AGENTS.md)), so one can still be running
when it is time for the next. Every script but `30th_minute.php` then ends at once, and says so
in the PHP error log. The scan workers need `flock -n` with a lock file each.

## Database credentials

`DatabaseConfig` takes `DB_HOST`, `DB_NAME`, `DB_USER` and `DB_PASSWORD` from the environment
and reads any that are missing from `/etc/psn100/database.env` (another path can be set in
`PSN100_DATABASE_ENV_FILE`). One `KEY=value` per line; the value is used exactly as written, so
don't quote it. Lines starting with `#` are ignored. Keep the file `root:psn100` mode `0640`, so
php-fpm and cron (both running as `psn100`) can read it and nobody else can, and make sure
php-fpm's `open_basedir`, if set, includes it. The file is not meant to be sourced by a shell.

## IGDB

Game pages show genres, release dates, companies and similar data from
[IGDB](https://www.igdb.com/) for trophy lists that are linked to an IGDB game. Admins set
the link under *Game Details*. The website only reads local tables; `cron/igdb.php` is the
only code that calls IGDB:

- every run it tries up to 100 unlinked lists and links those with a safe automatic match (see below)
  and fetches games that were linked since the last run
- once a day it refetches linked games that changed on IGDB
- once a week it refetches every linked game and removes games nothing links to

It needs a Twitch application's credentials in `IGDB_CLIENT_ID` and `IGDB_CLIENT_SECRET`
(cron only; php-fpm doesn't need them) and outbound HTTPS to `id.twitch.tv` and
`api.igdb.com`. The access token is cached in `igdb_state`. Without the credentials the
script exits with an error. Failed IGDB calls are logged to `log` and retried with a
growing pause, like the other cron jobs.

Visitors can suggest the IGDB game for a list without a link, or report a wrong link, on
`/game-igdb/<game>`; the cron job looks up the named games on IGDB, and admins review them under
*IGDB Suggestions* (`/admin/igdb.php`). A replaced or removed IGDB game is remembered in
`igdb_rejection` for that list.

Automatic matches: a list is linked (source *Automatic match*) only when exactly one IGDB game
carries the list's name, or one of its alternative names, on one of the list's platforms,
ignoring marks such as "™" and tags such as "(PS4)". Editions, DLC, bundles and similar entries
don't count, and a game in `igdb_rejection` for the list is never linked automatically. Merged
lists and lists with open visitor submissions are skipped. Every attempt is stored in
`igdb_match_attempt`; lists without a safe match are tried again after 30 days, most owned first.
Removing an automatic link under *Game Details* or *IGDB Suggestions* rejects that game for the list.

New installs get the tables from `database/psn100.sql`; existing databases run
`database/migrations/igdb/01_create_tables.sql`, `02_submissions.sql` and `03_match_attempts.sql`
(rollback: `99_rollback.sql`).

## Opt-outs

Players opt out with `PSN100 OPTOUT` in their PSN "About Me" text and back in with
`PSN100 OPTIN`, or are opted out by an admin under *Delete Player*. The next scan of the player
applies it: an opt-out deletes their data and stores the account ID in `player_opt_out`, which
keeps later scans from adding them again.

New installs get the table from `database/psn100.sql`; existing databases run
`database/migrations/player_opt_out/01_create_table.sql` **before** the code is uploaded, because
every scan reads it (rollback: `99_rollback.sql`).

After restoring a backup without replaying the binlogs up to the failure, copy `player_opt_out`
from the old database if it can still be read. A restored player with a row in it is deleted by
the next scan; delete them under *Delete Player* to have it done at once.

## Private profiles and missing accounts

A player whose PSN profile is private is checked monthly, and one whose account Sony no longer
finds (status 5) daily. `player.private_since` holds when the profile was first found private or
missing; the first check three months or more after that deletes the player. They are not opted out, so they can be added again. Players tagged as cheaters keep that
status and are checked the same way, without their trophies being updated. Whether they are
deleted or opt out, `player_cheat_manual_flag` and the auto-rule rows in `player_cheat_finding`
are kept, so the tag returns if they are added again. Existing databases run
`database/migrations/player_private_since/01_add_column.sql` **before** the code is uploaded
(rollback: `99_rollback.sql`).

## Verification

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://psn100.net/              # 200
curl -s -o /dev/null -w "%{http_code}\n" https://psn100.net/cron/hourly.php  # 403
curl -s -o /dev/null -w "%{http_code}\n" https://psn100.net/database.php  # 403
curl -s -o /dev/null -w "%{http_code}\n" https://psn100.net/admin/        # 401
curl -s -o /dev/null -w "%{http_code}\n" https://psn100.net/stream/       # 200
```

Then log in to `/admin/` in a browser and check that a CSRF-protected action works.

## Development

The PHP built-in server reads no nginx config: `/admin` is reachable without HTTP Basic
(application login still applies). The scripts in `/cron` answer 403 there too.
See [AGENTS.md](AGENTS.md) for local setup.
