<?php

declare(strict_types=1);

/*
 * Compares our trophy client with tustin/psn-php against PSN itself. Run it on the server.
 *
 * It logs in with one worker, which stores a new refresh token for that worker like every
 * login does. Apart from that it only reads.
 *
 * Usage: php tests/psn-php-comparison/compare-live.php /path/to/installed/wwwroot
 */

use GuzzleHttp\Middleware;
use PSN100\Admin\PlayStationWorkerAuthenticator;
use PSN100\Admin\WorkerService;
use PSN100\Cron\CronJobBootstrapper;
use PSN100\PlayStation\PsnTrophyClient;
use PSN100\PlayStation\TrophyIconUrl;

const TITLES_TO_COMPARE = 4;
const LISTS_TO_CHECK = 6;

$installedRoot = rtrim((string) ($argv[1] ?? ''), '/');

if (PHP_SAPI !== 'cli' || !is_file($installedRoot . '/vendor/autoload.php')) {
    fwrite(STDERR, "Usage: php compare-live.php /path/to/installed/wwwroot\n");
    exit(1);
}

// Our classes come from this checkout. Only psn-php and the settings are the installed ones.
require_once __DIR__ . '/../../wwwroot/autoload.php';
require_once __DIR__ . '/PsnClientComparison.php';
require_once __DIR__ . '/CountingPsnHttpTransport.php';

$bootstrapper = CronJobBootstrapper::create($installedRoot);
$bootstrapper->bootstrap(true);
$database = $bootstrapper->getDatabase();

$psnPhp = PlayStationWorkerAuthenticator::fromWorkerService(new WorkerService($database))
    ->authenticateWithNextAvailableWorker();
$psnPhpRequests = 0;
$psnPhp->getHttpClient()->getConfig('handler')->push(Middleware::tap(
    static function () use (&$psnPhpRequests): void {
        $psnPhpRequests++;
    }
));
$transport = new CountingPsnHttpTransport();
$own = PsnTrophyClient::fromLogin($psnPhp, $transport);

// Recently scanned players with many games. They are known to be public.
$accountIds = $database->query(
    'SELECT account_id FROM player WHERE status = 0 AND trophy_count_npwr BETWEEN 15000 AND 60000
    ORDER BY last_updated_date DESC LIMIT ' . LISTS_TO_CHECK
)->fetchAll(PDO::FETCH_COLUMN);

if ($accountIds === []) {
    fwrite(STDERR, "No player to compare with.\n");
    exit(1);
}

$entries = 0;
$otherOwners = [];
$titlesByPlatform = [];

foreach ($accountIds as $accountId) {
    try {
        foreach ($own->user((string) $accountId)->trophyTitles() as $title) {
            $entries++;
            $npCommunicationId = $title->npCommunicationId();
            $owner = TrophyIconUrl::findOtherOwner($title->iconUrl(), $npCommunicationId);

            if ($owner !== null) {
                $otherOwners[$npCommunicationId] = $owner;
            }

            if ($accountId === $accountIds[0]) {
                $titlesByPlatform[$title->platforms()[0] ?? ''][] = $npCommunicationId;
            }
        }
    } catch (Throwable $exception) {
        echo 'A trophy list could not be read: ', $exception::class, ' ', $exception->getCode(), "\n";
    }
}

printf("own icons: %d entries in %d lists, %d with another title's icon\n", $entries, count($accountIds), count($otherOwners));
foreach (array_slice($otherOwners, 0, 20, true) as $npCommunicationId => $owner) {
    echo "  {$npCommunicationId} has an icon of {$owner}\n";
}
echo 'response headers: ', $transport->lastResponse?->describeHeaders() ?? '', "\n\n";

// One title per platform first, then more until there are enough.
$selected = [];
while (count($selected) < TITLES_TO_COMPARE && $titlesByPlatform !== []) {
    foreach ($titlesByPlatform as $platform => $npCommunicationIds) {
        if (count($selected) < TITLES_TO_COMPARE) {
            $selected[] = array_shift($npCommunicationIds);
        }

        if ($npCommunicationIds === []) {
            unset($titlesByPlatform[$platform]);
        } else {
            $titlesByPlatform[$platform] = $npCommunicationIds;
        }
    }
}

echo 'titles: ', implode(' ', $selected), "\n";
$accountId = (string) $accountIds[0];
$comparison = new PsnClientComparison(
    static function () use (&$psnPhpRequests): int {
        return $psnPhpRequests;
    },
    static fn (): int => $transport->requests,
);
$comparison->compare($psnPhp->users()->find($accountId), $own->user($accountId), $selected, 2);

echo $comparison->report() ? "OK: same results and not worse.\n" : "CHECK: different results, or worse.\n";
