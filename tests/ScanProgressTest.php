<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnPayload;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\ScanProgress;

require_once __DIR__ . '/PsnTitleFixture.php';
require_once __DIR__ . '/TestCase.php';

final class ScanProgressTest extends TestCase
{
    public function testAGameIsTheSameWhenItIsReadBack(): void
    {
        $title = UserTrophyTitle::fromPayload(PsnTitleFixture::client(), '7', new PsnPayload([
            'npCommunicationId' => 'NPWR10000_00',
            'npServiceName' => 'trophy',
            // Sony sometimes sends broken characters.
            'trophyTitleName' => "Pokémon \xB1",
        ], 'the list'));

        $progress = ScanProgress::fromJson(ScanProgress::game($title, 3, 8)->toJson());

        $this->assertSame(
            ['Pokémon �', 'NPWR10000_00', 3, 8, 37.5, true],
            [
                $progress->text,
                $progress->npCommunicationId,
                $progress->current,
                $progress->total,
                $progress->getPercentage(),
                $progress->isGame(),
            ]
        );
    }

    public function testSomethingElseThanAGameHasOnlyAText(): void
    {
        $message = ScanProgress::message('Reading the profile.');

        $this->assertSame('{"title":"Reading the profile."}', $message->toJson());

        foreach ([$message, ScanProgress::fromJson($message->toJson())] as $progress) {
            $this->assertSame(
                ['Reading the profile.', false, 0.0],
                [$progress->text, $progress->isGame(), $progress->getPercentage()]
            );
        }
    }

    public function testAWorkerThatHasNotToldAnythingYetHasNoText(): void
    {
        $progress = ScanProgress::fromJson(null);

        $this->assertSame(['', false], [$progress->text, $progress->isGame()]);
    }
}
