<?php

declare(strict_types=1);

/*
 * Compares our PlayStation client with tustin/psn-php against a mock server.
 * Needs "composer install" in wwwroot/. Exits with 1 if our client is worse in any way.
 *
 * Usage: php tests/psn-php-comparison/compare.php
 */

use GuzzleHttp\HandlerStack;
use GuzzleHttp\Utils;
use Psr\Http\Message\RequestInterface;
use PSN100\PlayStation\PsnClient;
use Tustin\PlayStation\Client;

require_once __DIR__ . '/../../wwwroot/vendor/autoload.php';
require_once __DIR__ . '/../../wwwroot/autoload.php';
require_once __DIR__ . '/PsnClientComparison.php';
require_once __DIR__ . '/CountingPsnHttpTransport.php';

$port = 18086;
$server = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/mock-psn.php'],
    [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
    $pipes,
);

if ($server === false) {
    fwrite(STDERR, "Unable to start the mock server.\n");
    exit(1);
}

register_shutdown_function(static function () use ($server): void {
    proc_terminate($server);
});

for ($attempt = 0; @fsockopen('127.0.0.1', $port) === false; $attempt++) {
    if ($attempt === 50) {
        fwrite(STDERR, "The mock server did not start.\n");
        exit(1);
    }

    usleep(100_000);
}

$psnPhpRequests = 0;
$send = Utils::chooseHandler();
$psnPhp = new Client([
    'handler' => HandlerStack::create(
        static function (RequestInterface $request, array $options) use ($send, $port, &$psnPhpRequests): mixed {
            $psnPhpRequests++;
            $uri = $request->getUri()->withScheme('http')->withHost('127.0.0.1')->withPort($port);

            return $send($request->withUri($uri), $options);
        }
    ),
]);
$psnPhp->setAccessToken('mock-token');

$transport = new CountingPsnHttpTransport("http://127.0.0.1:{$port}");
$own = new PsnClient('mock-token', $transport, static function (int $seconds): void {
});

$comparison = new PsnClientComparison(
    static function () use (&$psnPhpRequests): int {
        return $psnPhpRequests;
    },
    static fn (): int => $transport->requests,
);
$comparison->compare($psnPhp->users()->find('42'), $own->user('42'), ['NPWR00001_00', 'NPWR00003_00'], 5);
$comparison->compareProfiles($psnPhp, $own, ['42' => 'Player42', '43' => 'Player43'], 5);
$isAsGood = $comparison->report();

$describe = static function (Closure $read): string {
    try {
        return 'level ' . $read();
    } catch (Throwable $exception) {
        return $exception::class;
    }
};

echo "\nfailures\n";
foreach (['once-429', 'once-503', 'always-429', 'always-503', 'always-401', 'always-403', 'always-404'] as $failure) {
    $run = $failure . '-' . getmypid();
    printf(
        "%-12s psn-php: %-50s own: %s\n",
        $failure,
        $describe(static fn (): int => $psnPhp->users()->find($run . 'a')->trophySummary()->level()),
        $ownResult = $describe(static fn (): int => $own->trophySummary($run . 'b')->level()),
    );

    if (str_starts_with($failure, 'once') && $ownResult !== 'level 512') {
        $isAsGood = false;
    }
}

echo $isAsGood ? "\nOK: same results and not worse.\n" : "\nFAILED: different results, or worse than psn-php.\n";
exit($isAsGood ? 0 : 1);
