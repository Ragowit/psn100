<?php

declare(strict_types=1);

use PSN100\Cron\ScanWorkerStatus;
use PSN100\PlayStation\PsnPayload;
use PSN100\PlayStation\UserTrophyTitle;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PsnTitleFixture.php';

final class ScanWorkerStatusTest extends MysqlTestCase
{
    private ScanWorkerStatus $status;

    /** @var list<array{int, mixed}> how long the worker has waited, and what was shown meanwhile */
    private array $waits = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->exec(
            "INSERT INTO setting (id, refresh_token, npsso, scanning) VALUES (1, '', '', '1'), (2, '', '', 'Busy')"
        );
        $this->waits = [];
        $this->status = new ScanWorkerStatus($this->database, 1, function (int $seconds): void {
            $this->waits[] = [$seconds, $this->row(1)[1]];
        });
    }

    public function testAPlayerCanOnlyBeWithOneWorker(): void
    {
        $this->status->showMessage('Something old.');

        $this->assertTrue($this->status->reservePlayer('Hunter'));
        $this->assertSame(['Hunter', null], $this->row(1));

        // Also in another case, because it is the same name to Sony.
        foreach (['Busy', 'BUSY'] as $name) {
            $this->assertFalse($this->status->reservePlayer($name));
            $this->assertSame([['Hunter', null], ['Busy', null]], [$this->row(1), $this->row(2)]);
        }

        $this->assertTrue($this->status->reservePlayer('Hunter'));
    }

    public function testAWorkerWithoutAPlayerHasItsNumberInstead(): void
    {
        $this->assertTrue($this->status->reservePlayer('Hunter'));
        $this->status->showMessage('Something old.');

        $this->status->releasePlayer();

        $this->assertSame(['1', null], $this->row(1));
    }

    public function testTheReasonIsShownWhileTheWorkerWaits(): void
    {
        $this->status->waitBeforeRetrying('Something is wrong.', 60);
        $this->status->waitBeforeRetrying('Something is wrong.', 5);

        $this->assertSame(
            [
                [60, ['title' => 'Something is wrong. Waiting 1 minute before retrying.']],
                [5, ['title' => 'Something is wrong. Waiting 5 seconds before retrying.']],
            ],
            $this->waits
        );
        $this->assertSame(['Busy', null], $this->row(2));
    }

    public function testTheTitleIsShownWithHowFarTheScanHasCome(): void
    {
        $title = UserTrophyTitle::fromPayload(PsnTitleFixture::client(), '7', new PsnPayload([
            'npCommunicationId' => 'NPWR10000_00',
            'npServiceName' => 'trophy',
            // Sony sometimes sends broken characters.
            'trophyTitleName' => "Pokémon \xB1",
        ], 'the list'));

        $this->status->showTitle($title, 2, 10);

        $this->assertSame(
            ['title' => 'Pokémon �', 'total' => 10, 'current' => 2, 'npCommunicationId' => 'NPWR10000_00'],
            $this->row(1)[1]
        );
    }

    /**
     * @return array{string, mixed} whom the worker is scanning, and what is shown about it
     */
    private function row(int $workerId): array
    {
        [$scanning, $progress] = $this->database
            ->query("SELECT scanning, scan_progress FROM setting WHERE id = {$workerId}")
            ->fetch(PDO::FETCH_NUM);

        return [$scanning, $progress === null ? null : json_decode($progress, true)];
    }
}
