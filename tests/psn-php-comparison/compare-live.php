<?php

declare(strict_types=1);

/*
 * Compares our PlayStation client with tustin/psn-php against PSN itself. Run it on the server.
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
use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\TrophyIconUrl;

const TITLES_TO_COMPARE = 4;
const LISTS_TO_CHECK = 6;
const PROFILES_TO_COMPARE = 10;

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
$own = PsnClient::fromLogin($psnPhp, $transport);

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

// Titles with several trophy groups are the ones that can go wrong.
$groupCount = $database->prepare('SELECT COUNT(*) FROM trophy_group WHERE np_communication_id = ?');
$countGroups = static function (string $npCommunicationId) use ($groupCount): int {
    $groupCount->execute([$npCommunicationId]);

    return (int) $groupCount->fetchColumn();
};
foreach ($titlesByPlatform as $platform => $npCommunicationIds) {
    $groupCounts = array_combine($npCommunicationIds, array_map($countGroups, $npCommunicationIds));
    arsort($groupCounts);
    // Not the very largest: psn-php needs a request per trophy.
    $groupCounts = array_filter($groupCounts, static fn (int $count): bool => $count <= 6);
    $titlesByPlatform[$platform] = array_keys($groupCounts);
}
$titlesByPlatform = array_filter($titlesByPlatform);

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

// Of players that were just scanned, so their profiles exist.
$players = $database->query(
    'SELECT account_id, online_id FROM player WHERE status = 0 ORDER BY last_updated_date DESC LIMIT '
    . PROFILES_TO_COMPARE
)->fetchAll(PDO::FETCH_KEY_PAIR);
$comparison->compareProfiles($psnPhp, $own, $players, 3);

// Shows what Sony says when it refuses a search, and how many players lack a country without it.
try {
    printf("search: %d results\n", count($own->searchPlayers((string) array_first($players))));
} catch (PsnApiException $exception) {
    printf(
        "search: HTTP %d, %s, %s\n",
        $exception->getCode(),
        $transport->lastResponse?->headers['content-type'] ?? 'no content type',
        mb_strimwidth((string) preg_replace('/\s+/', ' ', $transport->lastResponse->body ?? ''), 0, 300, '…'),
    );
}
printf(
    "players without a country: %d of %d\n",
    ...$database->query("SELECT COALESCE(SUM(country = 'zz'), 0), COUNT(*) FROM player")->fetch(PDO::FETCH_NUM),
);

// The scanner takes the group of each trophy from our catalog instead of from Sony.
$catalog = $database->prepare('SELECT order_id, group_id FROM trophy WHERE np_communication_id = ?');
$checkedTrophies = 0;
$wrongGroups = [];
foreach ($own->user($accountId)->trophyTitles() as $title) {
    $npCommunicationId = $title->npCommunicationId();

    if (!in_array($npCommunicationId, $selected, true)) {
        continue;
    }

    $catalog->execute([$npCommunicationId]);
    $catalogGroups = $catalog->fetchAll(PDO::FETCH_KEY_PAIR);
    $serviceName = new ReflectionProperty($title, 'npServiceName')->getValue($title);
    $groupsUrl = PsnClient::TROPHY_URL . "users/{$accountId}/npCommunicationIds/{$npCommunicationId}/trophyGroups";

    foreach ($own->get($groupsUrl, ['npServiceName' => $serviceName])['trophyGroups'] as $group) {
        $groupId = (string) $group['trophyGroupId'];
        $trophies = $own->get("{$groupsUrl}/{$groupId}/trophies", ['npServiceName' => $serviceName])['trophies'];

        foreach ($trophies as $trophy) {
            $checkedTrophies++;

            if (($catalogGroups[$trophy['trophyId']] ?? null) !== $groupId) {
                $wrongGroups[] = "{$npCommunicationId}/{$groupId}/{$trophy['trophyId']}";
            }
        }
    }
}
printf("groups: %d trophies checked, %d in another group in our catalog\n", $checkedTrophies, count($wrongGroups));
foreach (array_slice($wrongGroups, 0, 20) as $wrongGroup) {
    echo '  ', $wrongGroup, "\n";
}

echo $comparison->report() && $wrongGroups === [] ? "OK: same results and not worse.\n" : "CHECK: different results, or worse.\n";
