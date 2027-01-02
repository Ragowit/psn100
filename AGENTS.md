# AGENTS.md

PSN 100% is a PHP 8.6 + MySQL web application that tracks PlayStation trophies. The
web frontend lives in `wwwroot/` (custom front controller in `wwwroot/index.php`),
domain logic in `wwwroot/classes/`, and a custom test suite in `tests/`.

## Cursor Cloud specific instructions

Use PHP 8.6 (CLI + `pdo_mysql`, `curl`, `gd` with WebP, `mbstring`, `intl`, `bcmath`,
`gmp`, `zip`). There are no Composer dependencies. The VM image includes MySQL 8.0. The
notes below cover the non-obvious steps to actually run the services.

### Database (MySQL)

- MySQL does not auto-start. Start it each session with `sudo service mysql start`.
- The app reads its DB connection from **environment variables**: `DB_HOST`,
 `DB_NAME`, `DB_USER`, `DB_PASSWORD` (see `wwwroot/classes/DatabaseConfig.php` /
 `ApplicationContainer::create()`). `DatabaseConfig::fromEnvironment()` falls
 back to `getenv()` when `$_ENV` is empty, and then to the root-owned file
 `/etc/psn100/database.env` (one `KEY=value` per line; another path can be set with
 `PSN100_DATABASE_ENV_FILE`). Missing values still produce a clear connection error.
- IP rate limits use `REMOTE_ADDR` unless `TRUSTED_PROXY_IPS` lists the direct
 client as a trusted proxy, in which case the leftmost valid `X-Forwarded-For`
 address is used.
- Dev database/credentials used during setup: db `psn100`, user `psn100`,
  password `psn100`, host `127.0.0.1`.
- The committed schema is **structure-only** (`database/psn100.sql`, no rows). If the
  `psn100` database is missing on a fresh VM, recreate and (optionally) seed it:
  ```bash
  sudo mysql -e "CREATE DATABASE IF NOT EXISTS psn100 CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
    CREATE USER IF NOT EXISTS 'psn100'@'127.0.0.1' IDENTIFIED BY 'psn100';
    GRANT ALL PRIVILEGES ON psn100.* TO 'psn100'@'127.0.0.1'; FLUSH PRIVILEGES;"
  sudo mysql psn100 < database/psn100.sql
  ```
  The schema imports cleanly on the bundled MySQL 8.0 even though production runs
  MySQL 9.7 LTS. Skip `database/histograms.sql` on 8.0 (`AUTO UPDATE` needs 8.4+).

### Web app (PHP built-in server)

- Production uses nginx with `try_files ... /index.php` (see `DEPLOYMENT.md`).
  The PHP built-in server has no equivalent, so pretty URLs (`/about/`, `/game/1`,
  `/player/<id>`) need a tiny router script that serves real files directly and
  routes everything else through `index.php`.
- `$_ENV` is only populated when `variables_order` includes `E`, which the default
  php.ini does not. Pass `-d variables_order=EGPCS` (or export+`-d`) or the DB env
  vars will not reach the app and the connection will fail.
- Start the dev server from inside `wwwroot/` (relative `require` paths in endpoints
  like `add_to_queue.php` resolve against the cwd):
  ```bash
  # one-time: create the dev router
  cat > /tmp/psn100-router.php <<'PHP'
  <?php
  $docroot = '/workspace/wwwroot';
  $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
  $candidate = realpath($docroot . $uri);
  if ($uri !== '/' && $candidate !== false && is_file($candidate) && str_starts_with($candidate, $docroot . '/')) {
      return false;
  }
  $_SERVER['SCRIPT_NAME'] = '/index.php';
  $_SERVER['SCRIPT_FILENAME'] = $docroot . '/index.php';
  require $docroot . '/index.php';
  PHP

  cd wwwroot && DB_HOST=127.0.0.1 DB_NAME=psn100 DB_USER=psn100 DB_PASSWORD=psn100 \
    php -d variables_order=EGPCS -S 0.0.0.0:8000 /tmp/psn100-router.php
  ```
- The "Update" box on the front page posts a PSN name as `q` to `add_to_queue.php`, with the
  CSRF token of the page. Valid names (`PsnOnlineIdValidator::isValidOnlineId()`, 3–16
  characters, starting with a letter; letters, numbers, hyphens, and underscores allowed)
  are inserted into `player_queue`. This is a quick way to exercise a real DB write. The
  page then asks `check_queue_position.php?q=<name>` how it goes, which only answers about
  names that the same session has added.

### `/admin` and `/cron` access control

- In production nginx protects `/admin/` with HTTP Basic auth and blocks `/cron`
  (see `DEPLOYMENT.md`).
- The PHP built-in server applies neither. Admin is intentionally left reachable in dev for
  login testing. The cron scripts answer 403, because each of them loads `cron/bootstrap.php`
  first, which only lets the PHP CLI go on. Run them as `php wwwroot/cron/hourly.php`.

### Cron job retry loops

Cron jobs are **intentionally written with infinite retry loops** (`while (true)` with
`sleep` / backoff between attempts). The site depends on these jobs eventually
succeeding — player scans, rankings, trophy metadata, and related data go stale or stop
updating if a cron run gives up.

- Do **not** cap retries, add `maxAttempts`, or refactor infinite loops into "fail
  fast" error handling unless explicitly asked. That pattern is deliberate, not a bug.
- `CronJobRunner` connects to the database, and starts a job over on a new connection when it
  loses the first one. `CronJobSteps` runs each part of a job until it succeeds, and logs every
  failure. The scan workers (`ThirtyMinuteCronJob`) retry PSN and database failures themselves.
- A process keeps the code that it started with. A job that still fails when new code has been
  uploaded ends, so that cron can start it with the new code.
- Cron starts a job on time even if the last run is still going. `CronJobRunner::runAlone()`
  locks the script file, so the new process leaves the work to the old one. Work that needs
  another site has a script of its own, so that nothing else waits when that site is away:
  `daily.php` goes on to `psnp_plus.php`, which has its own lock.
- What a job does must be possible to do again from the start, and it should never keep the scans
  waiting: read under `READ COMMITTED`, and save a few rows at a time with
  `CronJobSteps::runInRanges()`.
- A scan that can't be finished now starts over (`RestartScanException`). Something odd from
  Sony is only believed when it is the same the second time; `PlayerScanRetries` remembers
  what the scan has started over for. A player whose data stays unusable is postponed for an
  hour (`PlayerScanQueue::postpone()`), so the worker goes on with others.
- `CronJobStepsTest` and `CronJobRunnerTest` check that there is no end to the retries — keep
  that guarantee when touching cron code.
- The scan workers (`ThirtyMinuteCronJob`, started every minute by cron under `flock`) are
  long-lived and keep the classes they loaded at start-up. Between players they ask
  `CodeChangeWatcher` whether the PHP files under `classes/` or `cron/` changed, and exit
  cleanly once an upload has settled, so cron starts them again with the new code.
- When improving cron code, preserve or strengthen retry behavior (e.g. better logging,
  backoff tuning). Only exit a loop after success or when the work item is definitively
  unrecoverable (e.g. invalid player data), not on transient errors.

- Everything that visitors and admins can only do so many times in a while, the admin login
  included, is counted by `IpRateLimitService` in `ip_rate_limit`. The limits are in
  `IpRateLimitBucket`. The hourly job deletes the old counts.

### Tests

- Run the full suite with `php tests/run.php` (custom runner, no PHPUnit). Everything that
  uses the database is tested against MySQL 9.7, so start a server first:

  ```bash
  docker run --rm -d --name psn100-test-mysql -p 127.0.0.1:3306:3306 \
      -e MYSQL_ROOT_PASSWORD=root mysql:9.7
  PSN100_INTEGRATION_TEST_DB=1 php tests/run.php
  ```

  The suite takes about a minute. Without `PSN100_INTEGRATION_TEST_DB=1` the tests that need
  MySQL are left out, and the last lines say how many classes that was. With it, a server that
  can't be reached is an error. `DB_HOST`, `DB_USER` and `DB_PASSWORD` point the tests at
  another server; the user must be allowed to create databases and to set `sql_log_bin`.
- Extend `MysqlTestCase` for a test that uses the database. Each test starts with empty tables
  in a throwaway `psn100_it_*` database, which `MysqlTestDatabase` creates from
  `database/psn100.sql` and drops when the run ends. `$this->fixture` (`MysqlTrophyFixture`)
  adds games, trophies, players and what they have earned, and its `insert()` fills in the
  columns that a test says nothing about. `InterruptedPdo` lets something happen right before a
  statement, such as an error or a change from another connection. `CatalogTestCase`,
  `CheatTestCase`, `CronJobTestCase` and `MergeTestCase` have more helpers, and `ScanTestCase`
  runs whole scans: `FakeSony` answers the requests with the players and titles of the test and
  records what was asked for.
- `tests/run.php` turns every PHP warning, notice and deprecation into a test error
  (except ones silenced with `@`). Fix the cause; do not silence it. A
  `#[\NoDiscard]` call whose result is unused needs `(void)`.
- The code uses PHP 8.5+ syntax (e.g. the pipe operator), so older PHP fails with a
  parse error. On an Ubuntu 24.04 sandbox without PHP 8.6 (e.g. Claude Code cloud
  sessions, which ship PHP 8.3), run `scripts/install-php86-sandbox.sh` first. It
  installs PHP 8.6 from the ondrej/php PPA via `http://ppa.launchpad.net` (the
  `ppa.launchpadcontent.net` host is usually blocked by the sandbox proxy; packages are
  still signature-checked) and makes it the default `php`. Run the tests before
  opening a PR.
- CI: `.github/workflows/tests.yml` runs `php tests/run.php` on PHP 8.6 with a MySQL 9.7
  service for every push and pull request to `master`.
- Coding standard: PSR-12, configured in `phpcs.xml.dist`, including the 120-character
  line limit. The line-length, namespace, side-effect and multiple-class sniffs are
  excluded only for `tests/`, whose files keep SQL fixtures on one line and their helper
  classes next to the test. In page templates, break long lines only where the rendered
  HTML stays the same: between attributes, between class names, at existing whitespace
  in text, or inside `<?= ... ?>` blocks. Never inside other attribute values.
  Check with `phpcs` and auto-fix with `phpcbf` (PHP_CodeSniffer 4.x) from the repo
  root. CI runs `phpcs` in the `coding-standard` job.
- Static analysis: PHPStan level 8 on `wwwroot/classes`, configured in
  `phpstan.neon.dist`. Run `phpstan analyse --memory-limit=2G` from the repo root. CI
  runs it in the `static-analysis` job. Each `ignoreErrors` entry is a documented, deliberate
  exception; fix new findings instead of adding entries.

### Security headers

- `init.php` sends an enforced `Content-Security-Policy` header (via
  `ContentSecurityPolicy`) alongside existing security headers. `script-src` is
  `'self'` without `'unsafe-inline'`, so templates must not use inline `<script>`
  blocks or `on*=` attributes (`ContentSecurityPolicyTest` checks this). Controls that
  submit their form on change carry `data-auto-submit` (`/js/auto-submit.js`, loaded by
  `footer.php`); forms that ask first carry `data-confirm="Question?"`
  (`/js/form-confirm.js`). `<script type="application/json">` data blocks are fine.
- `script-src` also carries a fresh per-request `'nonce-…'`. Our templates do not use
  it; it exists because Cloudflare copies the nonce from the header onto the scripts it
  injects at the edge (JavaScript detections). Do not cache HTML responses at the edge,
  or every visitor would share one nonce.
- Cloudflare Web Analytics is allowed: `https://static.cloudflareinsights.com` in
  `script-src` and `https://cloudflareinsights.com` in `connect-src`. Remove both if
  Web Analytics is turned off for the zone.
- Scripts only give `new Date()` the standard's format, `2026-12-30T12:00:00Z`. Safari doesn't read
  `2026-12-30 12:00:00 UTC`, which Chrome and Firefox do (`ScriptDateTest` checks this).
- Date localization uses `/js/localized-date-formatter.js`; the changelog, whose headings depend on
  the time zone, uses `/js/changelog.js`; the "Update" box on the front page uses
  `/js/player-queue.js`; the scan log on `/about` uses `/js/scan-log.js` (HTML from
  `scan_log_poll.php`, which has the same template as the page: `scan_log.php`); admin
  reported-player deletes use `/js/admin-report-delete.js`; admin log bulk actions use
  `/js/admin-log-bulk-actions.js`; the admin pages for merging, copying and rescanning
  games use `/js/admin-task-form.js`; admin player queue
  remove confirmations use `/js/admin-queue-actions.js`; the IGDB filter search on
  `/game` uses `/js/igdb-game-filter.js` (JSON from `igdb_filter_options.php`).
- Player page templates (`player.php`, `player_header.php`, `player_menu.php`,
  `player_log.php`, `player_advisor.php`, `player_random.php`, `player_report.php`,
  `player_timeline.php`, `trophy_table.php`) use `Html::escape()` for output escaping.
  `PlayerNotices` returns HTML, which they print as it is.
- Game page templates (`game.php`, `game_header.php`, `game_history.php`, `games.php`,
  `game_players.php`, `trophy.php`, `trophies.php`, `home.php`) use `Html::escape()`.
- Admin templates import `PSN100\Html`; admin request handlers
  (`GameDetailPage`, `CheaterRequestHandler`, etc.) use `Html::escape()`.

### Namespaces and autoloading

- Every class in `wwwroot/classes/` is in the `PSN100\` namespace (PSR-4:
  `PSN100\Routing\GameRouteHandler` lives in
  `wwwroot/classes/Routing/GameRouteHandler.php`, `PSN100\Html` in
  `wwwroot/classes/Html.php`). Every file holds exactly one class named after the
  file (`AutoloadTest` checks this).
- `wwwroot/autoload.php` loads them; it is required first by `index.php`, `init.php`,
  `cron/bootstrap.php`, `tests/TestCase.php` and the standalone pages `404.php` and
  `maintenance.php`. Do not `require_once` class files; import classes with `use`.
- Inside a namespace, refer to PHP's own namespaced classes with a leading
  backslash (`\Uri\Rfc3986\Uri`, `\Uri\WhatWg\Url`) and import global classes such
  as `PDO` or `Closure` with `use`, including ones only named in PHPDoc.
- Page templates, cron scripts and tests stay in the global namespace and import the
  classes they use (`use PSN100\Html;`).

### PlayStation API

- `PSN100\PlayStation\PsnLogin` logs in with a worker's refresh token or NPSSO, and
  `PsnClient::fromLogin()` takes over for all requests (trophies, profiles, looking up an
  online ID). `PlayStationWorkerAuthenticator` picks the worker, falls back from the refresh
  token to the NPSSO, and stores the new refresh token. Login requests are never retried in
  `PsnLogin`; the callers wait and log in again.
- Unofficial API documentation: https://andshrew.github.io/PlayStation-Trophies/. Read it
  before changing or adding a request.
- Sony refuses `search/v1/universalSearch` with 403 (checked 2026-12-28), so the scanner does
  not search for players. A player's country comes from the `npId` of the online ID lookup.
- The scanner reads all trophies of a title with one request, which leaves out the trophy
  group; the group comes from the `trophy` table, where a trophy id is unique per title.
- The client retries 429, 5xx, dropped connections and unusable answers twice, then throws.
  On 429 it waits until the time Sony gives: up to 30 seconds, or 15 minutes in the scanner.
  Every failure is a `PsnException`. Ask its `isTransient()` before treating it as an answer
  about a player: only when it is false may a player be marked private or missing. When it is
  also `isUnusableAnswer()`, postpone the player instead of trying the same one forever.
- Every request counts towards Sony's limit, also a login, so the scanner uses a login for
  half an hour (`ScanWorkerClients`). The scan of a player who has not played costs three
  requests: the profile, the trophy summary and the list of titles. A title that the player
  has played costs one more. It costs another four when it has not been compared with Sony
  for a day (`trophy_title.verified_at`), or when the player's data tells of something new.
