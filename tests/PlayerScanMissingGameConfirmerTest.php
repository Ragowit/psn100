<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanMissingGameConfirmer;

require_once __DIR__ . '/TestCase.php';

final class PlayerScanMissingGameConfirmerTest extends TestCase
{
    /** @var list<int> */
    private array $sleepCalls = [];

    protected function setUp(): void
    {
        $this->sleepCalls = [];
    }

    public function testConfirmsGameMissingFromEveryAnswerWithinOneMinute(): void
    {
        $user = new PlayerScanMissingGameConfirmerTestUser([['NPWR1'], ['NPWR1']]);
        $otherUser = new PlayerScanMissingGameConfirmerTestUser([['NPWR1']]);

        $this->assertSame(['NPWR2'], $this->confirm($user, $otherUser, ['NPWR2']));
        $this->assertSame([15, 15, 15], $this->sleepCalls);
        $this->assertTrue(array_sum($this->sleepCalls) <= 60);
        $this->assertSame(2, $user->calls);
        $this->assertSame(1, $otherUser->calls);
    }

    public function testKeepsGameThatAnyAnswerLists(): void
    {
        $user = new PlayerScanMissingGameConfirmerTestUser([['NPWR1', 'NPWR2'], ['NPWR1']]);
        $otherUser = new PlayerScanMissingGameConfirmerTestUser([['NPWR1', 'NPWR3']]);

        $this->assertSame(['NPWR4'], $this->confirm($user, $otherUser, ['NPWR2', 'NPWR3', 'NPWR4']));
    }

    public function testStopsAskingOnceEveryGameIsBack(): void
    {
        $user = new PlayerScanMissingGameConfirmerTestUser([['NPWR1', 'NPWR2']]);
        $otherUser = new PlayerScanMissingGameConfirmerTestUser([]);

        $this->assertSame([], $this->confirm($user, $otherUser, ['NPWR2']));
        $this->assertSame([15], $this->sleepCalls);
        $this->assertSame(0, $otherUser->calls);
    }

    public function testEmptyAnswerConfirmsNothing(): void
    {
        $user = new PlayerScanMissingGameConfirmerTestUser([['NPWR1'], []]);
        $otherUser = new PlayerScanMissingGameConfirmerTestUser([['NPWR1']]);

        $this->assertSame([], $this->confirm($user, $otherUser, ['NPWR2']));
    }

    public function testScanningWorkerAnswersWhenOtherWorkerCannot(): void
    {
        $user = new PlayerScanMissingGameConfirmerTestUser([['NPWR1'], ['NPWR1'], ['NPWR1']]);
        $otherUser = new PlayerScanMissingGameConfirmerTestUser([new RuntimeException('403')]);

        $this->assertSame(['NPWR2'], $this->confirm($user, $otherUser, ['NPWR2']));
        $this->assertSame(3, $user->calls);
    }

    public function testFailureOfScanningWorkerIsNotTreatedAsConfirmation(): void
    {
        $user = new PlayerScanMissingGameConfirmerTestUser([['NPWR1'], new RuntimeException('timeout')]);
        $otherUser = new PlayerScanMissingGameConfirmerTestUser([['NPWR1']]);

        try {
            $this->confirm($user, $otherUser, ['NPWR2']);
        } catch (RuntimeException $exception) {
            $this->assertSame('timeout', $exception->getMessage());

            return;
        }

        $this->fail('Expected the failed request to be reported.');
    }

    /**
     * @param list<string> $missingGames
     * @return list<string>
     */
    private function confirm(object $user, object $otherUser, array $missingGames): array
    {
        $confirmer = new PlayerScanMissingGameConfirmer(function (int $seconds): void {
            $this->sleepCalls[] = $seconds;
        });

        return $confirmer->confirm(
            $user,
            static fn (): object => new PlayerScanMissingGameConfirmerTestClient($otherUser),
            $missingGames
        );
    }
}

final readonly class PlayerScanMissingGameConfirmerTestClient
{
    public function __construct(private object $user)
    {
    }

    public function user(string $accountId, string $onlineId): object
    {
        return $this->user;
    }
}

final class PlayerScanMissingGameConfirmerTestUser
{
    public int $calls = 0;

    /** @param list<list<string>|Throwable> $answers */
    public function __construct(private readonly array $answers)
    {
    }

    public function accountId(): string
    {
        return '1';
    }

    public function onlineId(): string
    {
        return 'ExampleUser';
    }

    /** @return Generator<int, object> */
    public function trophyTitles(): Generator
    {
        $answer = $this->answers[$this->calls++];
        if ($answer instanceof Throwable) {
            throw $answer;
        }

        foreach ($answer as $game) {
            yield new class ($game) {
                public function __construct(private readonly string $game)
                {
                }

                public function npCommunicationId(): string
                {
                    return $this->game;
                }
            };
        }
    }
}
