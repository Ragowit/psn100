# Deployment checklist

Use this checklist when deploying PSN 100% to a production Apache host. The application
also enforces access in PHP (`CronCliAccessGuard`, admin session auth, rate limits), but
Apache rules should be enabled on every production server.

## Quick checklist

- [ ] `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` are set for the web and cron environments
- [ ] `database/psn100.sql` and `database/histograms.sql` are imported
- [ ] `wwwroot/vendor/` is installed (`composer install` in `wwwroot/`) for admin/cron PSN scanning
- [ ] **`wwwroot/admin/.htaccess`** is created from `wwwroot/admin/.htaccess.example`
- [ ] **`wwwroot/cron/.htaccess`** is created from `wwwroot/cron/.htaccess.example`
- [ ] Admin HTTP Basic password file exists and `AuthUserFile` points at it
- [ ] At least one `admin_user` row exists for application login
- [ ] Cron jobs are scheduled via **CLI**, not HTTP
- [ ] Post-deploy verification (see [Verification](#verification)) passes

## Prerequisites

- **Apache 2.4+** with `AllowOverride` enabled for `wwwroot/` so `.htaccess` files are read
- **`mod_auth_basic`** enabled (admin HTTP Basic authentication)
- **PHP 8.6** with extensions used by the app (`pdo_mysql`, `curl`, `gd`, `mbstring`, `intl`, `bcmath`, `gmp`, `zip`)
- **MySQL 9.7 LTS** (`database/histograms.sql` uses `AUTO UPDATE` histograms, which need 8.4+)
- Paths to password files and cron runner IP addresses decided before go-live

Committed templates (safe to version):

| Template | Production file (gitignored) |
|----------|------------------------------|
| `wwwroot/admin/.htaccess.example` | `wwwroot/admin/.htaccess` |
| `wwwroot/cron/.htaccess.example` | `wwwroot/cron/.htaccess` |

`wwwroot/admin/.htpasswd` is also gitignored if you store a local copy beside the site.

## Admin HTTP Basic authentication

The admin UI uses **two layers**: Apache HTTP Basic auth (network gate) and application login
against `admin_user` (session + CSRF). Enable both in production.

### 1. Create the password file

From the server (adjust username and path):

```bash
htpasswd -c /path/to/.htpasswds/admin/passwd admin-gate
```

Use `-c` only when creating a new file. Omit it to add more users later.

### 2. Install `admin/.htaccess`

```bash
cp wwwroot/admin/.htaccess.example wwwroot/admin/.htaccess
```

Edit `wwwroot/admin/.htaccess` and set `AuthUserFile` to the absolute path of the file from
step 1:

```apache
AuthUserFile "/path/to/.htpasswds/admin/passwd"
```

Leave the other directives as in the example (`AuthName`, `AuthType Basic`, `Require valid-user`).

### 3. Create an application admin account

Generate a bcrypt hash:

```bash
php -r "echo password_hash('your-password', PASSWORD_DEFAULT), PHP_EOL;"
```

Insert into the database:

```sql
INSERT INTO admin_user (username, password_hash) VALUES ('admin', '$2y$10$...');
```

Application login is rate-limited (`admin_login_throttle`: five failed attempts per IP, then
a 15-minute lockout). HTTP Basic credentials are separate from this username/password.

## Cron directory IP allowlisting

Cron scripts must run from the **CLI**. The `.htaccess` in `cron/` is defense in depth: it
rejects web requests before PHP runs. `CronCliAccessGuard` in PHP also returns **403** for any
HTTP request under `/cron/`, including from the allowlisted IP.

### 1. Install `cron/.htaccess`

```bash
cp wwwroot/cron/.htaccess.example wwwroot/cron/.htaccess
```

### 2. Set the cron runner IP

Replace `127.0.0.1` with the address of the host that runs scheduled jobs:

- **Same machine as the web server:** keep `127.0.0.1`
- **Dedicated cron host:** use that host's outbound IP as seen by the web server
- **Multiple runners:** add additional `Require ip` lines (Apache 2.4)

Example for Apache 2.4+:

```apache
Require all denied
Require ip 127.0.0.1
Require ip 10.0.0.5
```

An Apache 2.2 equivalent is commented in the template.

### 3. Schedule CLI cron jobs

Run from the repository root (or use absolute paths). Each entry script loads
`cron/bootstrap.php`, which calls `CronCliAccessGuard::requireCliExecution()`.

| Script | Typical schedule |
|--------|------------------|
| `php wwwroot/cron/5th_minute.php` | Every 5 minutes |
| `php wwwroot/cron/30th_minute.php` | Every 30 minutes |
| `php wwwroot/cron/hourly.php` | Hourly |
| `php wwwroot/cron/daily.php` | Daily |
| `php wwwroot/cron/weekly.php` | Weekly |

Pass the same `DB_*` environment variables (or php.ini / pool config) that the web app uses.
Cron jobs use intentional infinite retry loops; they should be supervised (systemd, cron
wrapper, or monitoring) so a crashed process is restarted.

**Do not** invoke these URLs over HTTP, even from the allowlisted IP—the PHP guard will
respond with `403 Forbidden`.

## Verification

Run after copying and editing both `.htaccess` files.

### Admin

```bash
# Expect 401 Unauthorized (HTTP Basic challenge)
curl -s -o /dev/null -w "%{http_code}" https://your-host/admin/login.php

# Expect 200 only after valid HTTP Basic credentials
curl -s -o /dev/null -w "%{http_code}" -u 'admin-gate:secret' https://your-host/admin/login.php
```

Then log in through the browser with your `admin_user` credentials and confirm CSRF-protected
actions work.

### Cron

```bash
# Expect 403 from Apache and/or PHP (never 200)
curl -s -o /dev/null -w "%{http_code}" https://your-host/cron/hourly.php

# CLI must start without "Forbidden" (job may run a long time; Ctrl+C after it begins)
DB_HOST=... DB_NAME=... DB_USER=... DB_PASSWORD=... php wwwroot/cron/hourly.php
```

### Public site

Confirm pretty URLs still route through `wwwroot/.htaccess` (`FallbackResource /index.php`).

## Reverse proxies and rate limits

If the site sits behind a trusted reverse proxy, set `TRUSTED_PROXY_IPS` so queue, report,
and admin throttle logic see the real client IP. See [README.md](README.md#reverse-proxies).

## Development environments

The PHP built-in server does **not** read `.htaccess`:

- `/admin` remains reachable without HTTP Basic (application login still applies)
- `/cron` HTTP requests are blocked by `CronCliAccessGuard` in `init.php`

Local setup details are in [AGENTS.md](AGENTS.md).

## Database

Import `database/psn100.sql` (structure only; includes indexes, CHECK constraints and the
`trophy_earned` triggers), then `database/histograms.sql`. Re-run the histogram script
after large bulk imports. `player_ranking` and `trophy_earned` are intentionally left
without histograms; see the comments in the script.
