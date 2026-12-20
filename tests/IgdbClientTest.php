<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbApiException;
use PSN100\Igdb\IgdbClient;
use PSN100\Igdb\IgdbConfig;
use PSN100\Igdb\IgdbHttpResponse;
use PSN100\Igdb\IgdbHttpTransport;
use PSN100\Igdb\IgdbStateRepository;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/IgdbTestDatabase.php';

final class IgdbClientTestTransport implements IgdbHttpTransport
{
    /** @var list<array{url: string, headers: array<string, string>, body: string}> */
    public array $requests = [];

    /** @var list<IgdbHttpResponse> */
    private array $responses = [];

    public function queue(int $statusCode, string $body): void
    {
        $this->responses[] = new IgdbHttpResponse($statusCode, $body);
    }

    public function post(string $url, array $headers, string $body): IgdbHttpResponse
    {
        $this->requests[] = ['url' => $url, 'headers' => $headers, 'body' => $body];

        $response = array_shift($this->responses);
        if ($response === null) {
            throw new IgdbApiException('No queued response.');
        }

        return $response;
    }
}

final class IgdbClientTest extends TestCase
{
    private const string TOKEN_URL = 'https://id.twitch.tv/oauth2/token';

    private IgdbClientTestTransport $transport;

    private IgdbStateRepository $state;

    /** @var list<float> */
    private array $sleeps = [];

    private float $now = 1_800_000_000.0;

    protected function setUp(): void
    {
        $this->transport = new IgdbClientTestTransport();
        $this->state = new IgdbStateRepository(IgdbTestDatabase::create());
        $this->sleeps = [];
        $this->now = 1_800_000_000.0;
    }

    public function testFetchesTokenOnceAndSendsIgdbHeaders(): void
    {
        $this->transport->queue(200, '{"access_token":"tok-1","expires_in":5000000,"token_type":"bearer"}');
        $this->transport->queue(200, '[{"id":1,"name":"A"}]');
        $this->transport->queue(200, '[]');

        $client = $this->createClient();
        $this->assertSame([['id' => 1, 'name' => 'A']], $client->query('games', 'fields name; where id = 1;'));
        $this->assertSame([], $client->query('games', 'fields name; where id = 2;'));

        $this->assertCount(3, $this->transport->requests);
        $this->assertSame(self::TOKEN_URL, $this->transport->requests[0]['url']);
        $this->assertStringContainsString('grant_type=client_credentials', $this->transport->requests[0]['body']);
        $this->assertSame('https://api.igdb.com/v4/games', $this->transport->requests[1]['url']);
        $this->assertSame('client-id', $this->transport->requests[1]['headers']['Client-ID']);
        $this->assertSame('Bearer tok-1', $this->transport->requests[2]['headers']['Authorization']);
    }

    public function testReusesCachedTokenUntilItIsAboutToExpire(): void
    {
        $this->state->set(
            IgdbStateRepository::ACCESS_TOKEN,
            json_encode(['token' => 'cached', 'expires_at' => (int) $this->now + 10], JSON_THROW_ON_ERROR)
        );
        $this->transport->queue(200, '[]');

        $this->createClient()->query('games', 'fields name;');

        $this->assertCount(1, $this->transport->requests);
        $this->assertSame('Bearer cached', $this->transport->requests[0]['headers']['Authorization']);

        $this->now += 20;
        $this->transport->queue(200, '{"access_token":"fresh","expires_in":5000000}');
        $this->transport->queue(200, '[]');
        $this->createClient()->query('games', 'fields name;');

        $this->assertSame(self::TOKEN_URL, $this->transport->requests[1]['url']);
        $this->assertSame('Bearer fresh', $this->transport->requests[2]['headers']['Authorization']);
    }

    public function testRenewsTokenOnceAfter401(): void
    {
        $this->transport->queue(200, '{"access_token":"old","expires_in":5000000}');
        $this->transport->queue(401, '{"message":"Authorization Failure"}');
        $this->transport->queue(200, '{"access_token":"new","expires_in":5000000}');
        $this->transport->queue(200, '[{"id":3}]');

        $this->assertSame([['id' => 3]], $this->createClient()->query('games', 'fields id;'));
        $this->assertSame('Bearer new', $this->transport->requests[3]['headers']['Authorization']);
    }

    public function testRetriesAfter429(): void
    {
        $this->transport->queue(200, '{"access_token":"t","expires_in":5000000}');
        $this->transport->queue(429, 'Too Many Requests');
        $this->transport->queue(200, '[]');

        $this->assertSame([], $this->createClient()->query('games', 'fields id;'));
        $this->assertTrue(in_array(1.0, $this->sleeps, true), 'Expected a one second pause after HTTP 429.');
    }

    public function testThrowsOnOtherErrors(): void
    {
        $this->transport->queue(200, '{"access_token":"t","expires_in":5000000}');
        $this->transport->queue(400, '[{"title":"Syntax Error"}]');

        try {
            $unused = $this->createClient()->query('games', 'fields id');
            $this->fail('Expected IgdbApiException.');
        } catch (IgdbApiException $exception) {
            $this->assertStringContainsString('HTTP 400', $exception->getMessage());
        }
    }

    public function testRejectsInvalidEndpoint(): void
    {
        try {
            $unused = $this->createClient()->query('games/../x', 'fields id;');
            $this->fail('Expected IgdbApiException.');
        } catch (IgdbApiException) {
            $this->assertCount(0, $this->transport->requests);
        }
    }

    public function testKeepsRequestsApartToStayUnderRateLimit(): void
    {
        $this->transport->queue(200, '{"access_token":"t","expires_in":5000000}');
        $this->transport->queue(200, '[]');

        $this->createClient()->query('games', 'fields id;');

        $this->assertTrue($this->sleeps !== [], 'Expected the client to pause between back-to-back requests.');
    }

    private function createClient(): IgdbClient
    {
        return new IgdbClient(
            new IgdbConfig('client-id', 'client-secret'),
            $this->transport,
            $this->state,
            function (float $seconds): void {
                $this->sleeps[] = $seconds;
                $this->now += $seconds;
            },
            fn(): float => $this->now,
        );
    }
}
