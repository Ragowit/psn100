<?php

declare(strict_types=1);

use PSN100\Admin\PsnPlayerLookupException;
use PSN100\Admin\PsnPlayerLookupRequestHandler;
use PSN100\Admin\PsnPlayerLookupService;
use PSN100\Admin\Worker;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/../wwwroot/classes/PsnHttpExceptionClassifier.php';

final class PsnPlayerLookupServiceTest extends TestCase
{
    public function testLookupReturnsProfileDataAsArray(): void
    {
        $worker = new Worker(1, '', 'valid-npsso', '', new DateTimeImmutable('2024-01-01T00:00:00+00:00'), null);

        $capturedPath = null;
        $capturedQuery = null;
        $capturedHeaders = null;
        $capturedSummaryPath = null;
        $capturedSummaryQuery = null;
        $capturedSummaryHeaders = null;

        $service = new PsnPlayerLookupService(
            static fn (): array => [$worker],
            function () use (&$capturedPath, &$capturedQuery, &$capturedHeaders, &$capturedSummaryPath, &$capturedSummaryQuery, &$capturedSummaryHeaders): object {
                return new StubClient(
                    profileHandler: function (string $path, array $query, array $headers) use (&$capturedPath, &$capturedQuery, &$capturedHeaders): object {
                        if (str_contains($path, '/trophySummary')) {
                            throw new RuntimeException('Unexpected trophy summary request in profile handler.');
                        }

                        $capturedPath = $path;
                        $capturedQuery = $query;
                        $capturedHeaders = $headers;

                        return (object) [
                            'profile' => (object) [
                                'onlineId' => 'Example',
                                'accountId' => '1234567890',
                                'currentOnlineId' => 'ExampleNew',
                                'npId' => base64_encode('example@a6.us'),
                            ],
                        ];
                    },
                    summaryHandler: function (string $path, array $query, array $headers) use (&$capturedSummaryPath, &$capturedSummaryQuery, &$capturedSummaryHeaders): object {
                        $capturedSummaryPath = $path;
                        $capturedSummaryQuery = $query;
                        $capturedSummaryHeaders = $headers;

                        return (object) [
                            'accountId' => '1234567890',
                            'earnedTrophies' => (object) [
                                'bronze' => 1,
                                'silver' => 2,
                                'gold' => 3,
                                'platinum' => 4,
                            ],
                        ];
                    }
                );
            }
        );

        $result = $service->lookup(' Example ');

        $this->assertSame(
            'https://us-prof.np.community.playstation.net/userProfile/v1/users/Example/profile2',
            $capturedPath
        );
        $this->assertSame(['fields' => 'accountId,onlineId,currentOnlineId,npId'], $capturedQuery);
        $this->assertSame(['content-type' => 'application/json'], $capturedHeaders);
        $this->assertSame(
            'https://m.np.playstation.com/api/trophy/v1/users/1234567890/trophySummary',
            $capturedSummaryPath
        );
        $this->assertSame([], $capturedSummaryQuery);
        $this->assertSame(['content-type' => 'application/json'], $capturedSummaryHeaders);
        $this->assertSame('Example', $result['profile']['onlineId']);
        $this->assertSame('1234567890', $result['profile']['accountId']);
        $this->assertSame('ExampleNew', $result['profile']['currentOnlineId']);
        $this->assertSame(4, $result['trophySummary']['earnedTrophies']['platinum']);
    }

    public function testLookupThrowsNotFoundException(): void
    {
        $worker = new Worker(1, '', 'valid-npsso', '', new DateTimeImmutable('2024-01-01T00:00:00+00:00'), null);

        $service = new PsnPlayerLookupService(
            static fn (): array => [$worker],
            static fn (): object => new StubClient(
                profileHandler: static function (string $path = '', array $query = [], array $headers = []): object {
                    $response = new StubResponse(404);

                    throw new StubHttpException('Not Found', $response);
                }
            )
        );

        try {
            $service->lookup('missing-player');
            $this->fail('Expected PsnPlayerLookupException to be thrown.');
        } catch (PsnPlayerLookupException $exception) {
            $this->assertSame('Player "missing-player" was not found.', $exception->getMessage());
            $this->assertSame(404, $exception->getStatusCode());
        }
    }

    public function testLookupReturnsProfileWhenTrophySummaryRequestFails(): void
    {
        $worker = new Worker(1, '', 'valid-npsso', '', new DateTimeImmutable('2024-01-01T00:00:00+00:00'), null);

        $service = new PsnPlayerLookupService(
            static fn (): array => [$worker],
            static fn (): object => new StubClient(
                profileHandler: static function (string $path = '', array $query = [], array $headers = []): object {
                    return (object) [
                        'profile' => (object) [
                            'onlineId' => 'Example',
                            'accountId' => '1234567890',
                        ],
                    ];
                },
                summaryHandler: static function (string $path = '', array $query = [], array $headers = []): object {
                    $response = new StubResponse(503);

                    throw new StubHttpException('Service Unavailable', $response);
                }
            )
        );

        $result = $service->lookup('Example');

        $this->assertSame('Example', $result['profile']['onlineId']);
        $this->assertSame('1234567890', $result['profile']['accountId']);
        $this->assertFalse(array_key_exists('trophySummary', $result));
    }

    public function testLookupSkipsWorkersThatFailToAuthenticate(): void
    {
        $workers = [
            new Worker(1, '', 'bad-npsso', '', new DateTimeImmutable('2024-01-01T00:00:00+00:00'), null),
            new Worker(2, '', 'good-npsso', '', new DateTimeImmutable('2024-01-02T00:00:00+00:00'), null),
        ];

        $clients = [
            new StubClient(
                profileHandler: static function (string $path, array $query, array $headers): object {
                    throw new RuntimeException('Client should not perform profile requests when login fails.');
                },
                loginHandler: static function (): void {
                    throw new RuntimeException('Invalid credentials.');
                }
            ),
            new StubClient(
                profileHandler: static function (string $path = '', array $query = [], array $headers = []): object {
                    return (object) [
                        'profile' => (object) [
                            'onlineId' => 'Hunter',
                            'accountId' => '42',
                        ],
                    ];
                }
            ),
        ];

        $service = new PsnPlayerLookupService(
            static fn (): array => $workers,
            static function () use (&$clients): object {
                if ($clients === []) {
                    throw new RuntimeException('No more clients available.');
                }

                return array_shift($clients);
            }
        );

        $result = $service->lookup('Hunter');

        $this->assertSame('Hunter', $result['profile']['onlineId']);
        $this->assertSame('42', $result['profile']['accountId']);
    }

    public function testLookupSucceedsWhenRefreshTokenPersistenceFails(): void
    {
        $worker = new Worker(1, '', 'valid-npsso', '', new DateTimeImmutable('2024-01-01T00:00:00+00:00'), null);

        $service = new PsnPlayerLookupService(
            static fn (): array => [$worker],
            static fn (): object => new class {
                public function loginWithNpsso(string $npsso): void
                {
                }

                public function getRefreshToken(): object
                {
                    return new class {
                        public function getToken(): string
                        {
                            return 'refresh-token';
                        }
                    };
                }

                public function get(string $path = '', array $query = [], array $headers = []): object
                {
                    return (object) [
                        'profile' => (object) [
                            'onlineId' => 'Hunter',
                            'accountId' => '42',
                        ],
                    ];
                }
            },
            static function (): bool {
                throw new RuntimeException('Failed to persist refresh token.');
            }
        );

        $result = $service->lookup('Hunter');

        $this->assertSame('Hunter', $result['profile']['onlineId']);
        $this->assertSame('42', $result['profile']['accountId']);
    }

    public function testLookupThrowsWhenNoWorkerCanAuthenticate(): void
    {
        $service = new PsnPlayerLookupService(
            static fn (): array => [],
            static fn (): object => new StubClient()
        );

        try {
            $service->lookup('Example');
            $this->fail('Expected RuntimeException to be thrown when no worker can authenticate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Unable to login to any worker accounts.', $exception->getMessage());
        }
    }

    public function testRequestHandlerReturnsNullForBlankInput(): void
    {
        $worker = new Worker(1, '', 'npsso', '', new DateTimeImmutable('2024-01-01T00:00:00+00:00'), null);

        $service = new PsnPlayerLookupService(
            static fn (): array => [$worker],
            static fn (): object => new StubClient()
        );

        $handled = PsnPlayerLookupRequestHandler::handle($service, '   ');

        $this->assertSame('', $handled->getNormalizedOnlineId());
        $this->assertSame(null, $handled->getResult());
        $this->assertSame(null, $handled->getErrorMessage());
        $this->assertSame(null, $handled->getDecodedNpId());
        $this->assertSame(null, $handled->getNpCountry());
    }

    public function testRequestHandlerReturnsLookupErrorMessage(): void
    {
        $worker = new Worker(1, '', 'npsso', '', new DateTimeImmutable('2024-01-01T00:00:00+00:00'), null);

        $service = new PsnPlayerLookupService(
            static fn (): array => [$worker],
            static fn (): object => new StubClient(
                profileHandler: static function (string $path = '', array $query = [], array $headers = []): object {
                    $response = new StubResponse(404);

                    throw new StubHttpException('Not Found', $response);
                }
            )
        );

        $handled = PsnPlayerLookupRequestHandler::handle($service, 'missing');

        $this->assertSame('missing', $handled->getNormalizedOnlineId());
        $this->assertSame(null, $handled->getResult());
        $this->assertSame('Player "missing" was not found.', $handled->getErrorMessage());
        $this->assertSame(null, $handled->getDecodedNpId());
        $this->assertSame(null, $handled->getNpCountry());
    }

    public function testRequestHandlerReturnsFallbackMessageForUnexpectedErrors(): void
    {
        $service = new PsnPlayerLookupService(
            static function (): array {
                throw new RuntimeException('');
            },
            static fn (): object => new StubClient()
        );

        $handled = PsnPlayerLookupRequestHandler::handle($service, 'example');

        $this->assertSame('example', $handled->getNormalizedOnlineId());
        $this->assertSame(null, $handled->getResult());
        $this->assertSame(
            'An unexpected error occurred while looking up the player. Please try again later.',
            $handled->getErrorMessage()
        );
        $this->assertSame(null, $handled->getDecodedNpId());
        $this->assertSame(null, $handled->getNpCountry());
    }

    public function testRequestHandlerIncludesNpIdMetadataWhenAvailable(): void
    {
        $worker = new Worker(1, '', 'npsso', '', new DateTimeImmutable('2024-01-01T00:00:00+00:00'), null);

        $service = new PsnPlayerLookupService(
            static fn (): array => [$worker],
            static fn (): object => new StubClient(
                profileHandler: static function (string $path = '', array $query = [], array $headers = []): object {
                    return (object) [
                        'profile' => (object) [
                            'onlineId' => 'Example',
                            'npId' => base64_encode('example@a6.us'),
                        ],
                    ];
                }
            )
        );

        $handled = PsnPlayerLookupRequestHandler::handle($service, 'Example');

        $this->assertSame('Example', $handled->getNormalizedOnlineId());
        $this->assertTrue(is_array($handled->getResult()), 'Expected lookup result to be an array.');
        $this->assertSame(null, $handled->getErrorMessage());
        $this->assertSame('example@a6.us', $handled->getDecodedNpId());
        $this->assertSame('US', $handled->getNpCountry());
    }
}

final class StubClient
{
    /** @var callable(string, array, array): object */
    private $profileHandler;

    /** @var callable(string, array, array): object */
    private $summaryHandler;

    /** @var callable(string): void */
    private $loginHandler;

    public function __construct(?callable $profileHandler = null, ?callable $summaryHandler = null, ?callable $loginHandler = null)
    {
        $this->profileHandler = $profileHandler ?? static function (): object {
            return (object) [];
        };
        $this->summaryHandler = $summaryHandler ?? static function (): object {
            return (object) [];
        };

        $this->loginHandler = $loginHandler ?? static function (): void {
        };
    }

    public function loginWithNpsso(string $npsso): void
    {
        ($this->loginHandler)($npsso);
    }

    public function get(string $path = '', array $query = [], array $headers = []): object
    {
        if (str_contains($path, '/trophySummary')) {
            return ($this->summaryHandler)($path, $query, $headers);
        }

        return ($this->profileHandler)($path, $query, $headers);
    }
}

final class StubResponse
{
    private int $statusCode;

    public function __construct(int $statusCode)
    {
        $this->statusCode = $statusCode;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}

final class StubHttpException extends RuntimeException
{
    private StubResponse $response;

    public function __construct(string $message, StubResponse $response)
    {
        parent::__construct($message);
        $this->response = $response;
    }

    public function getResponse(): StubResponse
    {
        return $this->response;
    }
}
