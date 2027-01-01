<?php

declare(strict_types=1);

use PSN100\CsrfTokenManager;
use PSN100\Queue\PlayerQueue;
use PSN100\Queue\PlayerQueueController;
use PSN100\Queue\QueueReply;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';
require_once __DIR__ . '/TestSession.php';

final class PlayerQueueControllerTest extends MysqlTestCase
{
    private const string IP_ADDRESS = '192.0.2.1';

    private MysqlTrophyFixture $fixture;

    private PlayerQueueController $controller;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        TestSession::start();
        $this->fixture = new MysqlTrophyFixture($this->database);
        $this->fixture->execute("INSERT INTO setting (id, refresh_token, npsso, scanning) VALUES (1, '', '', '1')");
        $this->controller = new PlayerQueueController($this->database);
    }

    #[\Override]
    protected function tearDown(): void
    {
        TestSession::end();
    }

    public function testThePlayerCanBeFollowedUntilTheScanIsDone(): void
    {
        $this->fixture->execute(
            "INSERT INTO player_queue (online_id, ip_address, request_time)
            VALUES ('Another', '', '2026-12-31 12:00:00')"
        );

        $this->assertReply('Hunter is in the update queue, currently in position 2.', $this->add(' Hunter '), true);

        $this->fixture->execute("DELETE FROM player_queue WHERE online_id = 'Another'");
        $this->assertReply('Hunter is in the update queue, currently in position 1.', $this->follow('Hunter'), true);

        $this->fixture->execute("UPDATE setting SET scanning = 'Hunter'");
        $this->assertReply('Hunter is currently being scanned.', $this->follow('Hunter'), true);

        $this->showProgress(['title' => 'Reading the profile.']);
        $this->assertReply('Hunter is currently being scanned. Reading the profile.', $this->follow('Hunter'), true);

        $this->fixture->execute("DELETE FROM player_queue");
        $this->fixture->execute("UPDATE setting SET scanning = '1'");
        $this->addPlayer('Hunter', 0);
        $this->assertReply('Hunter has been updated!', $this->follow('Hunter'), false);
    }

    public function testTheGameThatIsScannedIsShownWithAProgressBar(): void
    {
        (void) $this->add('Hunter');
        $this->fixture->execute("UPDATE setting SET scanning = 'Hunter'");
        $this->showProgress([
            'title' => 'ASTRO BOT™',
            'npCommunicationId' => 'NPWR33010_00',
            'current' => 2,
            'total' => 3,
        ]);

        $this->assertSame(
            [
                'messageParts' => [
                    ['type' => 'link', 'href' => '/player/Hunter', 'label' => 'Hunter'],
                    ['type' => 'text', 'value' => ' is currently being scanned. Working on '],
                    ['type' => 'emphasis', 'value' => 'ASTRO BOT™'],
                    ['type' => 'text', 'value' => ' (2/3).'],
                    ['type' => 'progress', 'percentage' => 67],
                ],
                'shouldPoll' => true,
            ],
            self::decode($this->follow('Hunter'))
        );
    }

    public function testAPlayerWhomSonyDoesNotKnowIsNotFound(): void
    {
        (void) $this->add('Nobody');
        $this->fixture->execute('DELETE FROM player_queue');

        $this->assertReply(
            'Nobody was not found or has opted out. Please check the spelling and try again.',
            $this->follow('Nobody'),
            false
        );
    }

    public function testACheaterIsNotScanned(): void
    {
        $this->addPlayer('Cheater', 1);

        $reply = $this->add('cheater');

        $this->assertReply("Player 'Cheater' is tagged as a cheater and won't be scanned. Dispute?", $reply, false);
        $this->assertStringContainsString('github.com', self::decode($reply)['messageParts'][3]['href']);
        $this->assertSame(0, $this->countQueued());

        // The scan can also be what finds it out.
        (void) $this->add('Hunter');
        $this->fixture->execute('DELETE FROM player_queue');
        $this->addPlayer('Hunter', 1);
        $this->assertReply(
            "Player 'Hunter' is tagged as a cheater and won't be scanned. Dispute?",
            $this->follow('Hunter'),
            false
        );
    }

    public function testNamesThatNobodyCanHaveAreNotQueued(): void
    {
        foreach (['', 'ab', '1Hunter', 'Hunter!', str_repeat('a', 17), ['Hunter', 'Trader']] as $name) {
            $this->assertStringContainsString('PSN name', self::read($this->add($name, '192.0.2.' . random_int(2, 254))));
        }

        $this->assertSame(0, $this->countQueued());
    }

    public function testAnAddressWithTooManyPlayersInTheQueueHasToWait(): void
    {
        for ($number = 1; $number <= PlayerQueue::MAX_PLAYERS_PER_IP_ADDRESS; $number++) {
            $this->fixture->execute(
                'INSERT INTO player_queue (online_id, ip_address) VALUES (?, ?)',
                ["Player{$number}", self::IP_ADDRESS]
            );
        }

        $this->assertReply(
            'You have already entered 10 players into the queue. Please wait a while.',
            $this->add('Hunter'),
            false
        );
    }

    public function testOnlyTheFormCanAddPlayers(): void
    {
        $token = CsrfTokenManager::getToken('public');
        $attempts = [
            [405, ['q' => 'Hunter', '_csrf_token' => $token], 'GET'],
            [403, ['q' => 'Hunter', '_csrf_token' => 'wrong'], 'POST'],
            [403, ['q' => 'Hunter'], 'POST'],
        ];

        foreach ($attempts as [$httpStatus, $post, $method]) {
            $reply = $this->controller->add($post, ['REQUEST_METHOD' => $method, 'REMOTE_ADDR' => self::IP_ADDRESS]);

            $this->assertSame([$httpStatus, false], [$reply->httpStatus, self::decode($reply)['shouldPoll']]);
        }

        $this->assertSame(0, $this->countQueued());
    }

    public function testOnlyPlayersWhomTheVisitorHasAddedCanBeFollowed(): void
    {
        $this->fixture->execute("INSERT INTO player_queue (online_id, ip_address) VALUES ('Another', '')");
        (void) $this->add('Hunter');

        foreach (['Another', '', ['Hunter']] as $name) {
            $reply = $this->controller->follow(['q' => $name], ['REMOTE_ADDR' => self::IP_ADDRESS]);

            $this->assertSame(403, $reply->httpStatus);
            $this->assertReply('Your session has expired. Please reload the page and try again.', $reply, false);
        }
    }

    public function testAnAddressCannotAskTooOften(): void
    {
        for ($number = 1; $number <= 10; $number++) {
            $this->assertSame(200, $this->add('Hunter')->httpStatus);
        }

        $reply = $this->add('Hunter');
        $this->assertSame(429, $reply->httpStatus);
        $this->assertReply('Too many queue submissions. Please wait a moment and try again.', $reply, false);

        for ($number = 1; $number <= 120; $number++) {
            $this->assertSame(200, $this->follow('Hunter')->httpStatus);
        }

        $reply = $this->follow('Hunter');
        $this->assertSame(429, $reply->httpStatus);
        $this->assertReply('Too many queue status requests. Please wait a moment and try again.', $reply, false);
    }

    private function add(mixed $name, string $ipAddress = self::IP_ADDRESS): QueueReply
    {
        return $this->controller->add(
            ['q' => $name, '_csrf_token' => CsrfTokenManager::getToken('public')],
            ['REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => $ipAddress]
        );
    }

    private function follow(string $name): QueueReply
    {
        return $this->controller->follow(['q' => $name], ['REMOTE_ADDR' => self::IP_ADDRESS]);
    }

    private function assertReply(string $text, QueueReply $reply, bool $shouldPoll): void
    {
        $this->assertSame([$text, $shouldPoll], [self::read($reply), self::decode($reply)['shouldPoll']]);
    }

    /**
     * The message as the visitor reads it.
     */
    private static function read(QueueReply $reply): string
    {
        return implode('', array_map(
            static fn (array $part): string => $part['value'] ?? $part['label'] ?? '',
            self::decode($reply)['messageParts']
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(QueueReply $reply): array
    {
        return json_decode(json_encode($reply, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, int|string> $progress
     */
    private function showProgress(array $progress): void
    {
        $this->fixture->execute('UPDATE setting SET scan_progress = ?', [json_encode($progress, JSON_THROW_ON_ERROR)]);
    }

    private function addPlayer(string $onlineId, int $status): void
    {
        $accountId = (string) random_int(1, 999_999);
        $this->fixture->addPlayer($accountId);
        $this->fixture->execute(
            'UPDATE player SET online_id = ?, status = ? WHERE account_id = ?',
            [$onlineId, $status, $accountId]
        );
    }

    private function countQueued(): int
    {
        return (int) $this->fixture->fetchValue('SELECT COUNT(*) FROM player_queue');
    }
}
