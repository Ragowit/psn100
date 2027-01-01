<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;
use PSN100\GameAvailabilityStatus;
use PSN100\GameHeaderService;
use PSN100\PsnpPlus\PsnpPlusGame;
use PSN100\PsnpPlus\PsnpPlusList;
use PSN100\PsnpPlus\PsnpPlusNote;

require_once __DIR__ . '/MysqlTestCase.php';

final class GameHeaderServiceTest extends MysqlTestCase
{
    private const string MERGED = 'MERGE_000001';

    public function testAMergedGameListsItsVersionsAndReplacements(): void
    {
        $this->fixture->addTitle(self::MERGED, ['default' => ['bronze', 'bronze', 'bronze']]);
        $this->fixture->setUnobtainable(self::MERGED, 0, 2);
        $this->addGame(101, 'Version B', ['platform' => 'PS5'], ['region' => 'NA', 'parent_np_communication_id' => self::MERGED]);
        $this->addGame(102, 'Version A', ['platform' => 'PS4'], ['parent_np_communication_id' => self::MERGED]);
        $this->addGame(103, 'Version B', ['platform' => 'PS5'], ['region' => 'EU', 'parent_np_communication_id' => self::MERGED]);
        $this->addGame(201, 'Replacement One', ['platform' => 'PS5']);
        $this->addGame(202, 'Replacement Two', ['platform' => 'PS4']);
        $this->addGame(301, 'Older Game', ['platform' => 'PS4'], ['region' => 'EU', 'obsolete_ids' => '999,1']);
        $this->addGame(302, 'Replaced by game 11', meta: ['obsolete_ids' => '11']);

        $headerData = new GameHeaderService($this->database)->buildHeaderData(new GameDetails(
            1,
            'Example Game',
            self::MERGED,
            obsoleteGameIds: [202, 201],
        ));

        $this->assertSame(null, $headerData->parentGame);
        $this->assertSame(
            [[102, 'Version A', 'PS4', null], [103, 'Version B', 'PS5', 'EU'], [101, 'Version B', 'PS5', 'NA']],
            self::summarize($headerData->stacks)
        );
        $this->assertSame(2, $headerData->unobtainableTrophyCount);
        $this->assertSame(
            [[202, 'Replacement Two', 'PS4', null], [201, 'Replacement One', 'PS5', null]],
            self::summarize($headerData->replacements),
            'In the order of the ids.'
        );
        $this->assertSame([[301, 'Older Game', 'PS4', 'EU']], self::summarize($headerData->replacedGames));
    }

    public function testAVersionLinksToTheMergedGame(): void
    {
        $this->fixture->addGame(self::MERGED, ['id' => 100, 'name' => 'Merged Game']);
        $version = static fn (GameAvailabilityStatus $status): GameDetails => new GameDetails(
            1,
            'Example Game',
            'NPWR00001_00',
            status: $status,
            parentNpCommunicationId: self::MERGED,
        );
        $service = new GameHeaderService($this->database);

        $this->assertSame(
            'Merged Game',
            $service->buildHeaderData($version(GameAvailabilityStatus::MERGED))->parentGame?->name
        );
        $this->assertSame(
            (array) new GameHeaderData(),
            (array) $service->buildHeaderData($version(GameAvailabilityStatus::DELISTED))
        );
    }

    public function testAMergedGameHasTheDifferentNotesOfItsVersions(): void
    {
        $this->addGame(101, 'Version', ['platform' => 'PS5'], ['psnprofiles_id' => 1, 'parent_np_communication_id' => self::MERGED]);
        $this->addGame(102, 'Version', ['platform' => 'PS4'], ['psnprofiles_id' => 2, 'parent_np_communication_id' => self::MERGED]);
        new PsnpPlusList($this->database)->replace([
            new PsnpPlusGame(1, [0], 'Closed in June.'),
            new PsnpPlusGame(2, [0], 'Closed in May.'),
        ]);
        $notes = new GameHeaderService($this->database)
            ->buildHeaderData(new GameDetails(1, 'Example Game', self::MERGED))
            ->psnpPlusNotes;

        $this->assertSame(
            [['PS4', 'Closed in May.'], ['PS5', 'Closed in June.']],
            array_map(
                static fn (PsnpPlusNote $note): array => [$note->versions[0]->getVersionLabel(), $note->render()],
                $notes
            )
        );
    }

    /**
     * @param array<string, int|string|null> $columns of trophy_title
     * @param array<string, int|string|null> $meta columns of trophy_title_meta
     */
    private function addGame(int $id, string $name, array $columns = [], array $meta = []): void
    {
        $this->fixture->addGame(sprintf('NPWR%05d_00', $id), ['id' => $id, 'name' => $name, ...$columns], $meta);
    }

    /**
     * @param list<Game> $games
     * @return list<array{int, string, string, ?string}>
     */
    private static function summarize(array $games): array
    {
        return array_map(
            static fn (Game $game): array => [$game->id, $game->name, $game->platform, $game->region],
            $games
        );
    }
}
