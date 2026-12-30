<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanMissingGameConfirmer;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;

require_once __DIR__ . '/FakePsnHttpTransport.php';
require_once __DIR__ . '/TestCase.php';

final class PlayerScanMissingGameConfirmerTest extends TestCase
{
    /** @var list<int> */
    private array $waits = [];

    private FakePsnHttpTransport $sony;

    private FakePsnHttpTransport $sonyForOtherWorker;

    protected function setUp(): void
    {
        $this->waits = [];
    }

    public function testAGameThatIsMissingFromEveryAnswerWithinOneMinuteIsGone(): void
    {
        $this->assertSame(['NPWR2'], $this->confirm(['NPWR2'], [['NPWR1'], ['NPWR1']], [['NPWR1']]));

        $this->assertSame([15, 15, 15], $this->waits);
        $this->assertTrue(array_sum($this->waits) <= 60);
        $this->assertSame([2, 1], [count($this->sony->urls), count($this->sonyForOtherWorker->urls)]);
    }

    public function testAGameThatAnyAnswerHasIsKept(): void
    {
        $this->assertSame(['NPWR4'], $this->confirm(
            ['NPWR2', 'NPWR3', 'NPWR4'],
            [['NPWR1', 'NPWR2'], ['NPWR1']],
            [['NPWR1', 'NPWR3']]
        ));
    }

    public function testNobodyIsAskedOnceEveryGameIsBack(): void
    {
        $this->assertSame([], $this->confirm(['NPWR2'], [['NPWR1', 'NPWR2']], []));

        $this->assertSame([15], $this->waits);
        $this->assertSame([], $this->sonyForOtherWorker->urls);
    }

    public function testAnEmptyAnswerSaysNothing(): void
    {
        $this->assertSame(null, $this->confirm(['NPWR2'], [['NPWR1'], []], [['NPWR1']]));
    }

    public function testTheScanningWorkerAsksWhenTheOtherWorkerGetsNoAnswer(): void
    {
        $refusal = new PsnHttpResponse(403, [], '{}');

        $this->assertSame(
            ['NPWR2'],
            $this->confirm(['NPWR2'], [['NPWR1'], ['NPWR1'], ['NPWR1']], [$refusal])
        );
        $this->assertCount(3, $this->sony->urls);
    }

    public function testNothingIsGoneWhenTheScanningWorkerGetsNoAnswer(): void
    {
        try {
            $this->confirm(['NPWR2'], [['NPWR1'], new PsnConnectionException('Timed out', true)], [['NPWR1']]);
        } catch (PsnConnectionException) {
            return;
        }

        $this->fail('Expected the failed request to be reported.');
    }

    /**
     * @param list<string> $missingGames
     * @param list<list<string>|PsnHttpResponse|PsnConnectionException> $answers
     * @param list<list<string>|PsnHttpResponse> $answersToOtherWorker
     * @return list<string>|null
     */
    private function confirm(array $missingGames, array $answers, array $answersToOtherWorker): ?array
    {
        $this->sony = self::createSony($answers);
        $this->sonyForOtherWorker = self::createSony($answersToOtherWorker);
        $confirmer = new PlayerScanMissingGameConfirmer(
            fn (): PsnClient => new PsnClient('other token', $this->sonyForOtherWorker),
            function (int $seconds): void {
                $this->waits[] = $seconds;
            }
        );

        return $confirmer->confirm(new PsnClient('token', $this->sony)->user('7', 'Hunter'), $missingGames);
    }

    /**
     * @param list<list<string>|PsnHttpResponse|PsnConnectionException> $answers the games in each answer
     */
    private static function createSony(array $answers): FakePsnHttpTransport
    {
        return new FakePsnHttpTransport(array_map(
            static fn (array|object $answer): object => is_object($answer) ? $answer : FakePsnHttpTransport::json([
                'trophyTitles' => array_map(
                    static fn (string $game): array => ['npCommunicationId' => $game, 'npServiceName' => 'trophy'],
                    $answer
                ),
                'totalItemCount' => count($answer),
            ]),
            $answers
        ));
    }
}
