<?php

declare(strict_types=1);

use PSN100\AutomaticTrophyTitleMergeService;
use PSN100\Catalog\TitleFetcher;
use PSN100\Cron\PlayerScanTitleCatalogSynchronizer;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnPayload;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;
use PSN100\TrophyMergeService;

require_once __DIR__ . '/CatalogTestCase.php';

final class PlayerScanTitleCatalogSynchronizerTest extends CatalogTestCase
{
    private const string NP = 'NPWR10000_00';

    private PsnTitleFixture $sony;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->sony = new PsnTitleFixture(self::NP);
    }

    public function testOnlyTheIdsAreUsedFromThePlayersList(): void
    {
        // Sony has mixed the entry up with another game.
        $entry = [
            'trophySetVersion' => '99.99',
            'trophyTitleName' => 'Another Game',
            'trophyTitleDetail' => 'Not this one.',
            'trophyTitleIconUrl' => 'https://image.api.playstation.com/trophy/np/NPWR99999_00_00/title.PNG',
            'trophyTitlePlatform' => 'PSVITA',
        ];

        $this->assertTrue($this->synchronize([$this->sony], [$this->sony], $entry));

        $this->assertSame(
            [['Example Game', 'A game for the tests.', 'PS4', '01.00', $this->pictureOf('title')]],
            $this->rows('SELECT name, detail, platform, set_version, icon_url FROM trophy_title')
        );
    }

    public function testANewTitleIsMergedWithItsOtherVersions(): void
    {
        $this->assertTrue($this->synchronize([$this->sony], [$this->sony]));
        $this->assertSame([], $this->mergedGames());

        // The same game in another region. Both are merged into a copy.
        $other = new PsnTitleFixture('NPWR20000_00');
        $this->assertTrue($this->synchronize([$other], [$other]));

        $copy = sprintf('MERGE_%06d', $this->fixture->fetchValue('SELECT MAX(id) FROM trophy_title'));
        $merged = [['NPWR10000_00', 2, $copy], ['NPWR20000_00', 2, $copy]];
        $this->assertSame($merged, $this->mergedGames());

        // It is no longer new, so the next scan leaves it alone.
        $this->clearTraces();
        $this->assertTrue($this->synchronize([$other], [$other]));
        $this->assertSame([$merged, [], []], [$this->mergedGames(), $this->changelog(), $this->log()]);
    }

    public function testAMergeThatFailsDoesNotStopTheScan(): void
    {
        $this->assertTrue($this->synchronize([$this->sony], [$this->sony]));
        $this->clearTraces();
        $other = new PsnTitleFixture('NPWR20000_00');
        $mergeService = new class ($this->database) extends TrophyMergeService {
            #[\Override]
            public function cloneGameWithInfo(int $childGameId): array
            {
                throw new RuntimeException('No more ids.');
            }
        };

        $this->assertTrue($this->synchronize([$other], [$other], mergeService: $mergeService));

        $this->assertSame(2, $this->fixture->fetchValue('SELECT COUNT(*) FROM trophy_title'));
        $this->assertSame(
            'Unable to merge the new title NPWR20000_00 with other versions of the game: No more ids.',
            array_last($this->log())
        );
    }

    public function testDataThatCanNotBeTrustedIsNotSaved(): void
    {
        $different = clone $this->sony;
        $different->trophies['trophies'][0]['trophyName'] = 'From another game';
        $answers = array_fill(0, 3, $this->sony);

        $this->assertFalse($this->synchronize($answers, array_fill(0, 3, $different)));

        $this->assertCount(1, $this->log());
        $this->assertStringContainsString('Restarting a scan. ', $this->log()[0]);
        $this->assertStringContainsString('"Trophy 0" vs "From another game"', $this->log()[0]);
        $this->assertSame(0, $this->fixture->fetchValue('SELECT COUNT(*) FROM trophy_title'));
        $this->assertSame([], $this->pictureServer->urls);
    }

    public function testDataThatCanNotBeTrustedDoesNotStopAScanThatNeedsNothingNew(): void
    {
        $this->save($this->sony);
        $this->database->exec('UPDATE trophy_title SET verified_at = NULL');
        $different = clone $this->sony;
        $different->trophies['trophies'][0]['trophyName'] = 'From another game';
        $answers = array_fill(0, 3, $this->sony);

        $this->assertTrue($this->synchronize($answers, array_fill(0, 3, $different)));

        $this->assertCount(1, $this->log());
        $this->assertStringContainsString('Leaving a title as it is. Two workers got', $this->log()[0]);
        $this->assertSame([['Trophy 0']], $this->rows('SELECT name FROM trophy WHERE order_id = 0'));
    }

    public function testASonyThatDoesNotAnswerIsNotWorthALineInTheLog(): void
    {
        $failures = [
            new PsnConnectionException('Operation timed out'),
            new PsnHttpResponse(403, [], '{}'),
            new PsnHttpResponse(200, [], '<html>'),
        ];

        foreach ($failures as $failure) {
            $this->assertFalse($this->synchronize(array_fill(0, 3, $failure), [$this->sony]));
        }

        $this->assertSame([], $this->log());
        $this->assertSame(0, $this->fixture->fetchValue('SELECT COUNT(*) FROM trophy_title'));
    }

    /**
     * @param list<PsnTitleFixture|PsnConnectionException|PsnHttpResponse> $answers
     * @param non-empty-list<PsnTitleFixture> $verificationAnswers
     * @param array<string, string> $entry what the player's list says about the title
     */
    private function synchronize(
        array $answers,
        array $verificationAnswers,
        array $entry = [],
        ?TrophyMergeService $mergeService = null,
    ): bool {
        $client = PsnTitleFixture::client(...$answers);
        $entry += ['npCommunicationId' => $verificationAnswers[0]->npCommunicationId, 'npServiceName' => 'trophy'];

        return new PlayerScanTitleCatalogSynchronizer(
            $this->database,
            new TitleFetcher(static fn () => null),
            $this->createUpdater($this->database),
            new AutomaticTrophyTitleMergeService(
                $this->database,
                $mergeService ?? new TrophyMergeService($this->database)
            ),
            new Psn100Logger($this->database),
        )->synchronizeCatalog(
            UserTrophyTitle::fromPayload($client, '1', new PsnPayload($entry, 'the list')),
            [],
            $client,
            static fn (): PsnClient => PsnTitleFixture::client(...$verificationAnswers)
        );
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function mergedGames(): array
    {
        return $this->rows(
            'SELECT np_communication_id, status, parent_np_communication_id
            FROM trophy_title_meta
            WHERE parent_np_communication_id IS NOT NULL
            ORDER BY np_communication_id'
        );
    }

    private function pictureOf(string $icon): string
    {
        return FakePictureServer::filename($this->sony->iconUrl($icon));
    }
}
