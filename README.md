# PSN 100% <[https://psn100.net](https://psn100.net)>

## What is PSN 100%?

PSN 100% is a trophy tracking platform dedicated to creating the ultimate 'clean' trophy list. By merging game stacks and filtering out unobtainable trophies, we provide a unified list of unique, earnable trophies. This ensures every user competes on a level playing field, without the need to replay titles or miss out due to technical issues or retired services.

To maintain a competitive edge, PSN 100% calculates statistics exclusively from the top 10,000 players, offering more accurate benchmarks for dedicated hunters. Built by trophy hunters, for trophy hunters.

## What isn't PSN 100%?

PSN 100% is not a community for discussion (forum), gaming/boosting sessions or trophy guides. Other sites already handle this with greatness, please use them.

## Requirements

- PHP 8.6 (`pdo_mysql`, `sqlite3`, `curl`, `gd`, `mbstring`, `intl`, `bcmath`, `gmp`, `zip`)
- MySQL 9.7 LTS
- Composer (only for the admin/cron PSN scanning in `wwwroot/`)

## Local setup

```bash
mysql -e "CREATE DATABASE psn100 CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci"
mysql psn100 < database/psn100.sql
mysql psn100 < database/histograms.sql   # optional optimizer histograms
cd wwwroot && composer install
```

The app reads `DB_HOST`, `DB_NAME`, `DB_USER` and `DB_PASSWORD` from the environment, or from
`/etc/psn100/database.env` when they are not set (see DEPLOYMENT.md). With
PHP's built-in server, pass `-d variables_order=EGPCS` so `$_ENV` is populated. See
[AGENTS.md](AGENTS.md) for a dev router script and other local details, and
[DEPLOYMENT.md](DEPLOYMENT.md) for production (admin access, cron, verification).

Behind a reverse proxy, set `TRUSTED_PROXY_IPS` (comma-separated) so rate limits use the
real client IP from `X-Forwarded-For`.

## Tests

```bash
php tests/run.php
```

Custom runner, no PHPUnit. Most tests use in-memory SQLite and need no MySQL. MySQL
integration tests run when `PSN100_INTEGRATION_TEST_DB=1` and `DB_*` point at a database.

## Merge guideline priorities

1. Available > Delisted
2. English language > Other language
3. Digital > Physical
4. Remaster/Remake > Original
5. PS5 > PS4 > PS3 > PSVITA
6. Collection/Bundle > Single entry

## Thanks

- PSNP+ <[https://psnp-plus.netlify.app/](https://psnp-plus.netlify.app/)> ([HusKy](https://forum.psnprofiles.com/profile/229685-husky/)) for allowing PSN100 to use the "Unobtainable Trophies Master List" data.

## Other sites

- PSN Profiles <[https://psnprofiles.com/](https://psnprofiles.com/)>
- PlaystationTrophies <[https://www.playstationtrophies.org/](https://www.playstationtrophies.org/)>
- PSN Trophy Leaders <[https://psntrophyleaders.com/](https://psntrophyleaders.com/)>
- TrueTropies <[https://www.truetrophies.com/](https://www.truetrophies.com/)>
- Exophase <[https://www.exophase.com/](https://www.exophase.com/)>
