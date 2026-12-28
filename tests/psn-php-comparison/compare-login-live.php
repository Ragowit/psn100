<?php

declare(strict_types=1);

/*
 * Compares our login with that of tustin/psn-php against PSN itself. Run it on the server.
 *
 * Every login stores the worker's new refresh token, like the scanner does. Apart from that it
 * only reads. Tokens are never printed.
 *
 * Usage: php tests/psn-php-comparison/compare-login-live.php /path/to/installed/wwwroot
 */

use GuzzleHttp\Middleware;
use Psr\Http\Message\ResponseInterface;
use PSN100\Admin\Worker;
use PSN100\Admin\WorkerService;
use PSN100\Cron\CronJobBootstrapper;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnLogin;
use Tustin\PlayStation\Client;

const WORKERS_TO_COMPARE = 2;

$installedRoot = rtrim((string) ($argv[1] ?? ''), '/');

if (PHP_SAPI !== 'cli' || !is_file($installedRoot . '/vendor/autoload.php')) {
    fwrite(STDERR, "Usage: php compare-login-live.php /path/to/installed/wwwroot\n");
    exit(1);
}

// Our classes come from this checkout. Only psn-php and the settings are the installed ones.
require_once __DIR__ . '/../../wwwroot/autoload.php';
require_once $installedRoot . '/vendor/autoload.php';
require_once __DIR__ . '/CountingPsnHttpTransport.php';

$bootstrapper = CronJobBootstrapper::create($installedRoot);
$bootstrapper->bootstrap();
$workerService = new WorkerService($bootstrapper->getDatabase());

/** What Sony says about the tokens, without the tokens. */
$describeTokens = static function (string $body): string {
    $tokens = json_decode($body, true);

    return is_array($tokens)
        ? sprintf(
            'scope "%s", access %ss, refresh %ss',
            $tokens['scope'] ?? '-',
            $tokens['expires_in'] ?? '-',
            $tokens['refresh_token_expires_in'] ?? '-',
        )
        : 'unreadable';
};

/** @var array<string, Closure(string, string): array{string, int, string, Closure(): PsnClient}> $clients */
$clients = [
    'psn-php' => static function (string $method, string $credential) use ($describeTokens): array {
        $requests = 0;
        $body = '';
        $client = new Client(['connect_timeout' => 15, 'timeout' => 120]);
        $client->getHttpClient()->getConfig('handler')->unshift(Middleware::mapResponse(
            static function (ResponseInterface $response) use (&$requests, &$body): ResponseInterface {
                $requests++;
                $body = (string) $response->getBody();
                $response->getBody()->rewind();

                return $response;
            }
        ));
        $client->$method($credential);

        return [
            $client->getRefreshToken()->getToken(),
            $requests,
            $describeTokens($body),
            static fn (): PsnClient => new PsnClient($client->getAccessToken()->getToken()),
        ];
    },
    'own' => static function (string $method, string $credential) use ($describeTokens): array {
        $transport = new CountingPsnHttpTransport();
        $login = new PsnLogin($transport);
        $login->$method($credential);

        return [
            $login->refreshToken(),
            $transport->requests,
            $describeTokens($transport->lastResponse->body ?? ''),
            static fn (): PsnClient => PsnClient::fromLogin($login),
        ];
    },
];

$player = $bootstrapper->getDatabase()->query(
    'SELECT account_id, online_id FROM player WHERE status = 0 ORDER BY last_updated_date DESC LIMIT 1'
)->fetch(PDO::FETCH_ASSOC);
$isAsGood = is_array($player);

/**
 * @return string|null The new refresh token, or null when the login failed.
 */
$compare = static function (
    string $name,
    string $client,
    string $method,
    string $credential,
) use (
    $clients,
    $player,
): ?string {
    $start = hrtime(true);

    try {
        [$refreshToken, $requests, $description, $createClient] = $clients[$client]($method, $credential);
        $ms = (hrtime(true) - $start) / 1e6;
        $psnClient = $createClient();
        $isUsable = $psnClient->trophySummary((string) $player['account_id'])->level() > 0
            && $psnClient->userProfile((string) $player['account_id'])->onlineId() !== ''
            && $psnClient->profileByOnlineId((string) $player['online_id']) !== [];
        printf(
            "%-24s %-8s ok       %d requests %7.1f ms  %s, %s refresh token, reading %s\n",
            $name,
            $client,
            $requests,
            $ms,
            $description,
            $refreshToken === $credential ? 'same' : 'new',
            $isUsable ? 'works' : 'gives nothing',
        );

        return $refreshToken;
    } catch (Throwable $exception) {
        printf(
            "%-24s %-8s refused  %7.1f ms  %s, code %s\n",
            $name,
            $client,
            (hrtime(true) - $start) / 1e6,
            $exception::class,
            $exception->getCode(),
        );

        return null;
    }
};

if (!$isAsGood) {
    fwrite(STDERR, "No player to read.\n");
    exit(1);
}

$workers = array_filter(
    $workerService->fetchWorkers(),
    static fn (Worker $worker): bool => $worker->getRefreshToken() !== '' || $worker->getNpsso() !== '',
);
printf("%d workers with credentials\n", count($workers));

foreach (array_slice($workers, 0, WORKERS_TO_COMPARE) as $worker) {
    $refreshToken = $worker->getRefreshToken();

    foreach (['refresh token' => 'loginWithRefreshToken', 'NPSSO' => 'loginWithNpsso'] as $name => $method) {
        $succeeded = [];

        foreach (array_keys($clients) as $client) {
            $credential = $method === 'loginWithNpsso' ? $worker->getNpsso() : $refreshToken;

            if ($credential === '') {
                echo "worker {$worker->getId()} has no {$name}\n";
                continue 2;
            }

            $newToken = $compare("worker {$worker->getId()} {$name}", $client, $method, $credential);
            $succeeded[$client] = $newToken !== null;

            if ($newToken !== null && $newToken !== '') {
                $refreshToken = $newToken;
                $workerService->updateWorkerRefreshToken($worker->getId(), $newToken);
            }
        }

        // An old NPSSO is refused for both. Ours may not be refused where psn-php is let in.
        if ($succeeded['psn-php'] && !$succeeded['own']) {
            $isAsGood = false;
        }
    }
}

// Decides whether the scanner waits a minute or half an hour.
foreach (['loginWithRefreshToken' => 'wrong refresh token', 'loginWithNpsso' => 'wrong NPSSO'] as $method => $name) {
    foreach (array_keys($clients) as $client) {
        if ($compare($name, $client, $method, 'invalid') !== null) {
            $isAsGood = false;
        }
    }
}

echo $isAsGood ? "OK: our login is as good.\n" : "CHECK: our login is worse.\n";
