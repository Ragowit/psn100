<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;
use PSN100\GameAvailabilityStatus;
use PSN100\GameHeaderService;
use PSN100\PsnpPlusClient;

require_once __DIR__ . '/MysqlTestCase.php';

final class TestPsnpPlusClient extends PsnpPlusClient
{
    /**
     * @param array<int, string> $notes
     */
    public function __construct(private readonly array $notes)
    {
    }

    #[\Override]
    public function getNote(int $psnprofilesId): ?string
    {
        return $this->notes[$psnprofilesId] ?? null;
    }
}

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

    public function testShowsTheNoteFromPsnpPlusWithItsLinks(): void
    {
        $service = $this->createService([
            321 => 'Servers were shutdown.',
            555 => 'Server fix in progress. [More info](https://example.com/fix).',
        ]);
        $getNote = static fn (int $psnprofilesId): ?string => $service
            ->buildHeaderData(new GameDetails(1, 'Example Game', 'NPWR00001_00', psnprofilesId: $psnprofilesId))
            ->psnpPlusNote;

        $this->assertSame('Servers were shutdown.', $getNote(321));
        $this->assertSame(
            'Server fix in progress. <a href="https://example.com/fix" target="_blank" rel="noopener">More info</a>.',
            $getNote(555)
        );
        $this->assertSame(null, $getNote(1));
    }

    public function testAVersionWithoutANoteShowsThatOfTheMergedGame(): void
    {
        $this->addGame(999, 'Merged Game', meta: ['psnprofiles_id' => 654]);

        $headerData = $this->createService([654 => 'See parent entry for details.'])->buildHeaderData(
            new GameDetails(1, 'Example Game', 'NPWR00001_00', parentNpCommunicationId: 'NPWR00999_00')
        );

        $this->assertSame('See parent entry for details.', $headerData->psnpPlusNote);
    }

    public function testAMergedGameShowsTheNoteOfTheFirstVersionWithOneByRegion(): void
    {
        $versions = [601 => ['EU', 3001], 602 => ['NA', 3002], 603 => [null, 3003], 604 => ['HK', 3004], 605 => ['NA', null]];
        foreach ($versions as $id => [$region, $psnprofilesId]) {
            $this->addGame($id, 'Version', meta: [
                'region' => $region,
                'psnprofiles_id' => $psnprofilesId,
                'parent_np_communication_id' => self::MERGED,
            ]);
        }
        $notes = [3001 => 'EU note.', 3002 => 'NA note.', 3003 => 'No region note.', 3004 => 'HK note.'];
        $expected = [
            [$notes, 'NA note.'],
            [[3001 => 'EU note.', 3004 => 'HK note.'], 'EU note.'],
            [[3003 => 'No region note.'], 'No region note.'],
            [[], null],
        ];

        foreach ($expected as [$available, $note]) {
            $headerData = $this->createService($available)
                ->buildHeaderData(new GameDetails(1, 'Example Game', self::MERGED));

            $this->assertSame($note, $headerData->psnpPlusNote);
        }
    }

    /**
     * @param array<int, string> $notes by PSNProfiles id
     */
    private function createService(array $notes): GameHeaderService
    {
        return new GameHeaderService($this->database, new TestPsnpPlusClient($notes));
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
