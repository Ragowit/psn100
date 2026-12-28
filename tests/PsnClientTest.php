<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnInvalidResponseException;
use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\PsnUnauthorizedException;
use PSN100\PsnHttpExceptionClassifier;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/PsnClientStubs.php';
require_once __DIR__ . '/FakePsnHttpTransport.php';

final class PsnClientTest extends TestCase
{
    private const string BASE = 'https://m.np.playstation.com/api/trophy/v1/';
    private const array SUMMARY = [
        'accountId' => '42',
        'trophyLevel' => 315,
        'earnedTrophies' => ['bronze' => 4, 'silver' => 3, 'gold' => 2, 'platinum' => 1],
    ];

    private FakePsnHttpTransport $transport;

    /** @var list<int> */
    private array $sleeps = [];

    protected function setUp(): void
    {
        $this->sleeps = [];
    }

    public function testTrophySummaryIsReadWithTheAccessToken(): void
    {
        $summary = $this->client([FakePsnHttpTransport::json(self::SUMMARY)])->user('42', 'Example')->trophySummary();

        $this->assertSame(
            [315, 4, 3, 2, 1],
            [$summary->level(), $summary->bronze(), $summary->silver(), $summary->gold(), $summary->platinum()],
        );
        $this->assertSame([self::BASE . 'users/42/trophySummary'], $this->transport->urls);
        $this->assertSame('Bearer secret-token', $this->transport->headers[0]['Authorization']);
        $this->assertSame('en-US', $this->transport->headers[0]['Accept-Language']);
    }

    public function testTokenIsTakenFromTheClientThatLoggedIn(): void
    {
        $login = new class {
            public function getAccessToken(): object
            {
                return new class {
                    public function getToken(): string
                    {
                        return 'from-login';
                    }
                };
            }
        };
        $transport = new FakePsnHttpTransport([FakePsnHttpTransport::json(self::SUMMARY)]);

        $this->assertSame(315, PsnClient::fromLogin($login, $transport)->trophySummary('42')->level());
        $this->assertSame('Bearer from-login', $transport->headers[0]['Authorization']);
    }

    public function testTokenIsOnlySentToSony(): void
    {
        $client = $this->client([]);

        $this->assertThrows(
            InvalidArgumentException::class,
            static fn (): array => $client->get('https://example.test/api/trophy/v1/users/42/trophySummary'),
        );
        $this->assertThrows(
            InvalidArgumentException::class,
            static fn (): array => $client->get('https://m.np.playstation.com.example.test/api/'),
        );
        $this->assertSame([], $this->transport->urls);
    }

    public function testUserProfileIsRead(): void
    {
        $profile = $this->client([FakePsnHttpTransport::json([
            'onlineId' => 'Example',
            'aboutMe' => '',
            'isPlus' => true,
            'avatars' => [
                ['size' => 's', 'url' => 'https://example.test/s.png'],
                ['size' => 'xl', 'url' => 'https://example.test/xl.png'],
            ],
        ])])->userProfile('42');

        $this->assertSame(
            ['42', 'Example', '', true],
            [$profile->accountId(), $profile->onlineId(), $profile->aboutMe(), $profile->hasPlus()],
        );
        $this->assertSame(
            ['s' => 'https://example.test/s.png', 'xl' => 'https://example.test/xl.png'],
            $profile->avatarUrls(),
        );
        $this->assertSame(
            ['https://m.np.playstation.com/api/userProfile/v1/internal/users/42/profiles'],
            $this->transport->urls,
        );
    }

    public function testProfileIsFoundByOnlineId(): void
    {
        $answer = ['profile' => ['accountId' => '42', 'onlineId' => 'Old', 'currentOnlineId' => 'New']];
        $client = $this->client([FakePsnHttpTransport::json($answer), new PsnHttpResponse(404, [], '{}')]);

        $this->assertSame($answer, $client->profileByOnlineId('Old'));
        $this->assertSame(
            'https://us-prof.np.community.playstation.net/userProfile/v1/users/Old/profile2'
                . '?fields=accountId%2ConlineId%2CcurrentOnlineId%2CnpId',
            $this->transport->urls[0],
        );
        $this->assertThrows(PsnNotFoundException::class, static fn (): array => $client->profileByOnlineId('Nobody'));
    }

    public function testSearchIsSentAsJsonAndRetried(): void
    {
        $players = $this->client([
            new PsnHttpResponse(503, [], ''),
            FakePsnHttpTransport::json(['domainResponses' => [['results' => [
                ['socialMetadata' => ['accountId' => '42', 'onlineId' => 'Example', 'country' => 'SE']],
                ['socialMetadata' => ['accountId' => '43', 'onlineId' => 'Example2']],
            ]]]]),
        ])->searchPlayers('Example');

        $this->assertSame(
            [['42', 'Example', 'SE'], ['43', 'Example2', '']],
            array_map(static fn (object $player): array => array_values(get_object_vars($player)), $players),
        );
        $this->assertSame('https://m.np.playstation.com/api/search/v1/universalSearch', $this->transport->urls[1]);
        $this->assertSame('application/json', $this->transport->headers[1]['Content-Type']);
        $this->assertSame('Example', json_decode($this->transport->bodies[1], true)['searchTerm']);
        $this->assertSame([2], $this->sleeps);
    }

    public function testTrophyListFetchesTheNextPageOnlyWhenNeeded(): void
    {
        $titles = $this->client([
            FakePsnHttpTransport::json([
                'trophyTitles' => [self::title('NPWR00001_00'), self::title('NPWR00002_00')],
                'nextOffset' => 800,
                'totalItemCount' => 801,
            ]),
            FakePsnHttpTransport::json(['trophyTitles' => [self::title('NPWR00003_00')], 'totalItemCount' => 801]),
        ])->user('42')->trophyTitles();

        $this->assertSame('NPWR00001_00', $titles->current()->npCommunicationId());
        $this->assertCount(1, $this->transport->urls);

        $ids = [];
        foreach ($titles as $title) {
            $ids[] = $title->npCommunicationId();
        }

        $this->assertSame(['NPWR00001_00', 'NPWR00002_00', 'NPWR00003_00'], $ids);
        $this->assertSame([
            self::BASE . 'users/42/trophyTitles?limit=800&offset=0',
            self::BASE . 'users/42/trophyTitles?limit=800&offset=800',
        ], $this->transport->urls);
    }

    public function testTrophyListStopsAtAnEmptyPage(): void
    {
        $titles = $this->client([
            FakePsnHttpTransport::json(['trophyTitles' => [], 'totalItemCount' => 900]),
        ])->user('42')->trophyTitles();

        $this->assertSame([], iterator_to_array($titles, false));
    }

    public function testTrophyListEntryKeepsMissingFieldsEmpty(): void
    {
        $title = $this->client([
            FakePsnHttpTransport::json([
                'trophyTitles' => [
                    [
                        'npCommunicationId' => 'NPWR00001_00',
                        'npServiceName' => 'trophy2',
                        'trophyTitleDetail' => 'ignored for PS5',
                        'trophyTitlePlatform' => 'PS5,PSPC',
                    ],
                ],
                'totalItemCount' => 1,
            ], headers: ['x-cache' => 'HIT', 'set-cookie' => 'private']),
        ])->user('42')->trophyTitles()->current();

        $this->assertSame(['', '', '', ''], [
            $title->name(),
            $title->iconUrl(),
            $title->lastUpdatedDateTime(),
            $title->detail(),
        ]);
        $this->assertSame(['PS5', 'PSPC'], $title->platforms());
        $this->assertSame('x-cache=HIT', $title->describeResponse());
    }

    public function testAllTrophiesOfATitleAreReadWithOneRequest(): void
    {
        $title = $this->client([
            FakePsnHttpTransport::json(['trophyTitles' => [self::title('NPWR00001_00')], 'totalItemCount' => 1]),
            FakePsnHttpTransport::json([
                'trophies' => [
                    ['trophyId' => 0, 'earned' => true, 'earnedDateTime' => '2024-06-15T10:30:00Z'],
                    ['trophyId' => 1, 'earned' => false, 'progress' => '7'],
                ],
                'totalItemCount' => 2,
            ]),
        ])->user('42')->trophyTitles()->current();

        $this->assertSame(
            [[0, true, '', '2024-06-15T10:30:00Z'], [1, false, '7', '']],
            array_map(
                static fn (object $trophy): array => [
                    $trophy->id(),
                    $trophy->earned(),
                    $trophy->progress(),
                    $trophy->earnedDateTime(),
                ],
                $title->trophies(),
            ),
        );
        $this->assertSame(
            self::BASE . 'users/42/npCommunicationIds/NPWR00001_00/trophyGroups/all/trophies?npServiceName=trophy',
            $this->transport->urls[1],
        );
    }

    public function testTemporaryFailuresAreRetried(): void
    {
        $failures = [
            'too many requests' => new PsnHttpResponse(429, [], ''),
            'server error' => new PsnHttpResponse(503, [], '<html>'),
            'connection' => new PsnConnectionException('Connection reset'),
            'empty answer' => new PsnHttpResponse(200, [], ''),
            'not JSON' => new PsnHttpResponse(200, [], '<html>'),
        ];

        foreach ($failures as $description => $failure) {
            $this->sleeps = [];
            $summary = $this->client([$failure, $failure, FakePsnHttpTransport::json(self::SUMMARY)])
                ->trophySummary('42');

            $this->assertSame(315, $summary->level(), $description);
            $this->assertSame([2, 5], $this->sleeps, $description);
        }
    }

    public function testLastingFailuresBecomeTransientExceptions(): void
    {
        $failures = [
            [PsnApiException::class, 429, new PsnHttpResponse(429, [], '')],
            [PsnApiException::class, 502, new PsnHttpResponse(502, [], '')],
            [PsnConnectionException::class, null, new PsnConnectionException('Connection reset')],
            [PsnInvalidResponseException::class, null, new PsnHttpResponse(200, [], '')],
        ];

        foreach ($failures as [$class, $statusCode, $failure]) {
            $client = $this->client([$failure, $failure, $failure]);
            $exception = $this->assertThrows($class, static fn (): object => $client->trophySummary('42'));

            $this->assertCount(3, $this->transport->urls);
            $this->assertSame($statusCode, PsnHttpExceptionClassifier::determineStatusCode($exception));
            $this->assertTrue(PsnHttpExceptionClassifier::isTransient($exception));
        }
    }

    public function testRetryAfterIsRespectedWithinReason(): void
    {
        $this->client([
            new PsnHttpResponse(429, ['retry-after' => '20'], ''),
            FakePsnHttpTransport::json(self::SUMMARY),
        ])->trophySummary('42');
        $this->assertSame([20], $this->sleeps);

        $this->sleeps = [];
        $client = $this->client([new PsnHttpResponse(429, ['retry-after' => '3600'], '')]);
        $this->assertThrows(PsnApiException::class, static fn (): object => $client->trophySummary('42'));
        $this->assertSame([], $this->sleeps);
    }

    public function testWaitsUntilTheRateLimitIsLifted(): void
    {
        $limited = new PsnHttpResponse(429, [
            'x-ratelimit-next-available' => (string) (time() + 600),
            'retry-after' => '1',
        ], '');

        $this->client([$limited, FakePsnHttpTransport::json(self::SUMMARY)], maxWaitSeconds: 900)->trophySummary('42');
        $this->assertCount(1, $this->sleeps);
        $this->assertTrue($this->sleeps[0] >= 595 && $this->sleeps[0] <= 600);

        // An admin page can't wait that long.
        $this->sleeps = [];
        $client = $this->client([$limited]);
        $this->assertThrows(PsnApiException::class, static fn (): object => $client->trophySummary('42'));
        $this->assertSame([], $this->sleeps);
    }

    public function testRateLimitThatHasAlreadyBeenLiftedUsesTheNormalDelay(): void
    {
        $this->client([
            new PsnHttpResponse(429, ['x-ratelimit-next-available' => '1600000000'], ''),
            FakePsnHttpTransport::json(self::SUMMARY),
        ])->trophySummary('42');

        $this->assertSame([2], $this->sleeps);
    }

    public function testTimeoutsAreNotRepeated(): void
    {
        $client = $this->client([new PsnConnectionException('Timed out', timedOut: true)]);

        $this->assertThrows(PsnConnectionException::class, static fn (): object => $client->trophySummary('42'));
        $this->assertSame([], $this->sleeps);
    }

    public function testAnswersAboutThePlayerAreNotRetried(): void
    {
        $expected = [
            400 => [PsnApiException::class, false],
            401 => [PsnUnauthorizedException::class, true],
            403 => [PsnApiException::class, false],
            404 => [PsnNotFoundException::class, false],
            // Unknown statuses must not mark a player as private.
            302 => [PsnApiException::class, true],
            409 => [PsnApiException::class, true],
        ];

        foreach ($expected as $statusCode => [$class, $isTransient]) {
            $client = $this->client([new PsnHttpResponse($statusCode, [], '{}')]);
            $exception = $this->assertThrows($class, static fn (): object => $client->trophySummary('42'));

            $this->assertSame($statusCode, $exception->getCode());
            $this->assertSame($isTransient, PsnHttpExceptionClassifier::isTransient($exception));
            $this->assertSame(
                in_array($statusCode, [400, 403, 404], true),
                PsnHttpExceptionClassifier::shouldRetryWithDifferentServiceName($exception),
            );
            $this->assertFalse(str_contains($exception->getMessage(), 'secret-token'));
        }
    }

    public function testIncompletePayloadIsAnException(): void
    {
        $client = $this->client([FakePsnHttpTransport::json(['trophyLevel' => 1])]);
        $exception = $this->assertThrows(
            PsnInvalidResponseException::class,
            static fn (): object => $client->trophySummary('42'),
        );

        $this->assertStringContainsString('earnedTrophies', $exception->getMessage());
    }

    public function testRecentResponsesAreDescribedForTheLog(): void
    {
        $client = $this->client([
            FakePsnHttpTransport::json([], headers: ['age' => '1']),
            FakePsnHttpTransport::json([], headers: ['age' => '2']),
            FakePsnHttpTransport::json([], headers: ['age' => '3']),
        ]);

        foreach (['a', 'b', 'c'] as $path) {
            $client->get(self::BASE . $path, ['npLanguage' => 'en-US']);
        }

        $this->assertSame('b: age=2 | c: age=3', $client->describeRecentResponses());
    }

    /**
     * @param list<PsnHttpResponse|PsnConnectionException> $answers
     */
    private function client(array $answers, int $maxWaitSeconds = 30): PsnClient
    {
        $this->transport = new FakePsnHttpTransport($answers);

        return new PsnClient('secret-token', $this->transport, function (int $seconds): void {
            $this->sleeps[] = $seconds;
        }, $maxWaitSeconds);
    }

    /**
     * @template T of Throwable
     * @param class-string<T> $class
     * @return T
     */
    private function assertThrows(string $class, Closure $operation): Throwable
    {
        try {
            $operation();
        } catch (Throwable $exception) {
            $this->assertSame($class, $exception::class);

            return $exception;
        }

        $this->fail('Expected ' . $class);
    }

    /**
     * @return array<string, string>
     */
    private static function title(string $npCommunicationId): array
    {
        return ['npCommunicationId' => $npCommunicationId, 'npServiceName' => 'trophy'];
    }
}
