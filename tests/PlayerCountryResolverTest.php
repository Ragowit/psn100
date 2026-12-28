<?php

declare(strict_types=1);

use PSN100\Cron\PlayerCountryResolver;
use PSN100\PlayStation\PsnClient;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/FakePsnHttpTransport.php';

final class PlayerCountryResolverTest extends TestCase
{
    private PlayerCountryResolver $resolver;
    private PDO $database;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->exec(
            'CREATE TABLE player (
                account_id TEXT PRIMARY KEY,
                online_id TEXT NOT NULL,
                country TEXT
            )'
        );

        $this->resolver = new PlayerCountryResolver($this->database);
    }

    public function testExtractCountryFromNpIdDecodesTrailingCountryCode(): void
    {
        $npId = base64_encode('ExamplePlayerUS');

        $result = $this->resolver->extractCountryFromNpId($npId);

        $this->assertSame('us', $result);
    }

    public function testExtractCountryFromNpIdReturnsNullForInvalidValues(): void
    {
        $this->assertSame(null, $this->resolver->extractCountryFromNpId(''));
        $this->assertSame(null, $this->resolver->extractCountryFromNpId(null));
        $this->assertSame(null, $this->resolver->extractCountryFromNpId('not-valid-base64!!!'));
    }

    public function testFetchStoredCountryByAccountIdReturnsStoredValue(): void
    {
        $largeAccountId = '9223372036854775808';
        $statement = $this->database->prepare(
            'INSERT INTO player (account_id, online_id, country) VALUES (:account_id, :online_id, :country)'
        );
        $statement->bindValue(':account_id', $largeAccountId, PDO::PARAM_STR);
        $statement->bindValue(':online_id', 'large-id-player', PDO::PARAM_STR);
        $statement->bindValue(':country', 'se', PDO::PARAM_STR);
        $statement->execute();

        $this->assertSame('se', $this->resolver->fetchStoredCountryByAccountId($largeAccountId));
    }

    public function testUpdatePlayerCountryPersistsLowercaseCountryCode(): void
    {
        $largeAccountId = '9223372036854775808';
        $statement = $this->database->prepare(
            'INSERT INTO player (account_id, online_id, country) VALUES (:account_id, :online_id, :country)'
        );
        $statement->bindValue(':account_id', $largeAccountId, PDO::PARAM_STR);
        $statement->bindValue(':online_id', 'large-id-player', PDO::PARAM_STR);
        $statement->bindValue(':country', 'se', PDO::PARAM_STR);
        $statement->execute();

        $this->resolver->updatePlayerCountry($largeAccountId, 'NO');

        $countryQuery = $this->database->prepare('SELECT country FROM player WHERE account_id = :account_id');
        $countryQuery->execute([':account_id' => $largeAccountId]);
        $country = $countryQuery->fetchColumn();
        $this->assertSame('no', $country);
    }

    public function testResolveCountryUsesNpIdHintWithoutQueryingStoredCountry(): void
    {
        $accountId = '12345';
        $statement = $this->database->prepare(
            'INSERT INTO player (account_id, online_id, country) VALUES (:account_id, :online_id, :country)'
        );
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $statement->bindValue(':online_id', 'player-one', PDO::PARAM_STR);
        $statement->bindValue(':country', 'zz', PDO::PARAM_STR);
        $statement->execute();

        $client = new PsnClient('token', new FakePsnHttpTransport([]));

        $country = $this->resolver->resolveCountry($client, $accountId, 'player-one', 'us');

        $this->assertSame('us', $country);

        $countryQuery = $this->database->prepare('SELECT country FROM player WHERE account_id = :account_id');
        $countryQuery->execute([':account_id' => $accountId]);
        $storedCountry = $countryQuery->fetchColumn();
        $this->assertSame('us', $storedCountry);
    }

    public function testResolveCountryFallsBackToStoredCountry(): void
    {
        $accountId = '12345';
        $statement = $this->database->prepare(
            'INSERT INTO player (account_id, online_id, country) VALUES (:account_id, :online_id, :country)'
        );
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $statement->bindValue(':online_id', 'player-one', PDO::PARAM_STR);
        $statement->bindValue(':country', 'fi', PDO::PARAM_STR);
        $statement->execute();

        $client = new PsnClient('token', new FakePsnHttpTransport([]));

        $country = $this->resolver->resolveCountry($client, $accountId, 'player-one');

        $this->assertSame('fi', $country);
    }

    public function testResolveCountrySearchesForPlayersWithoutAKnownCountry(): void
    {
        $this->database->exec("INSERT INTO player (account_id, online_id, country) VALUES ('2', 'Player-One', 'zz')");
        $result = static fn (string $accountId, string $onlineId, string $country): array => [
            'socialMetadata' => ['accountId' => $accountId, 'onlineId' => $onlineId, 'country' => $country],
        ];
        $answer = FakePsnHttpTransport::json(['domainResponses' => [
            ['results' => [$result('1', 'player-one-2', 'US'), $result('2', 'PLAYER-one', 'SE')]],
        ]]);
        $client = new PsnClient('token', new FakePsnHttpTransport([$answer]));

        $this->assertSame('se', $this->resolver->resolveCountry($client, '2', 'Player-One'));
        $this->assertSame('se', $this->resolver->fetchStoredCountryByAccountId('2'));
    }

    public function testFindPlayerCountryReturnsNullWithoutAUsableAnswer(): void
    {
        $answers = [
            FakePsnHttpTransport::json(['domainResponses' => [['results' => []]]]),
            FakePsnHttpTransport::json(['domainResponses' => [
                ['results' => [['socialMetadata' => ['accountId' => '2', 'onlineId' => 'player-one']]]],
            ]]),
            FakePsnHttpTransport::json([], 403),
        ];

        foreach ($answers as $answer) {
            $client = new PsnClient('token', new FakePsnHttpTransport([$answer]));
            $this->assertSame(null, $this->resolver->findPlayerCountry($client, 'player-one'));
        }
    }
}
