<?php

declare(strict_types=1);

use PSN100\Admin\PsnGameLookupRequestHandler;
use PSN100\Admin\PsnGameLookupRequestResult;
use PSN100\Admin\PsnGameLookupService;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnHttpResponse;

require_once __DIR__ . '/FakePsnHttpTransport.php';
require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';
require_once __DIR__ . '/PsnTitleFixture.php';

final class PsnGameLookupServiceTest extends MysqlTestCase
{
    private MysqlTrophyFixture $fixture;

    private FakePsnHttpTransport $transport;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = new MysqlTrophyFixture($this->database);
        $this->fixture->addTitle('NPWR10000_00', []);
        $this->fixture->addTitle('MERGE_000001', []);
        $this->transport = new FakePsnHttpTransport([]);
    }

    public function testShowsBothOfSonysAnswersAsTheyAre(): void
    {
        $sony = new PsnTitleFixture('NPWR10000_00');
        $sony->groups['somethingNew'] = ['from' => 'Sony'];
        $gameId = $this->gameId('NPWR10000_00');

        $handled = $this->handle(" {$gameId} ", $sony->responses());

        $this->assertSame([
            'game' => ['id' => $gameId, 'name' => 'NPWR10000_00', 'npCommunicationId' => 'NPWR10000_00'],
            'trophyGroups' => $sony->groups,
            'trophies' => $sony->trophies,
        ], $handled->getResult());
        $this->assertSame((string) $gameId, $handled->getNormalizedGameId());
        $this->assertSame(null, $handled->getErrorMessage());
        // The title is on PS5 in the fixture.
        $this->assertStringContainsString('npServiceName=trophy2', $this->transport->urls[0]);
    }

    public function testTellsWhyThereIsNothingToShow(): void
    {
        $expected = [
            'abc' => 'Game ID must be a numeric value.',
            '999999' => 'Game ID "999999" was not found.',
            (string) $this->gameId('MERGE_000001')
                => 'Sony does not know this game. It has been merged here from other games.',
        ];

        foreach ($expected as $gameId => $message) {
            $handled = $this->handle((string) $gameId, []);

            $this->assertSame([null, $message], [$handled->getResult(), $handled->getErrorMessage()]);
        }

        $this->assertSame([], $this->transport->urls);

        $notFound = new PsnHttpResponse(404, [], '');
        $this->assertSame(
            'PlayStation API answered HTTP 404 for /api/trophy/v1/npCommunicationIds/NPWR10000_00/trophyGroups',
            $this->handle((string) $this->gameId('NPWR10000_00'), [$notFound, $notFound])->getErrorMessage()
        );
    }

    public function testNothingIsLookedUpWithoutAnId(): void
    {
        $handled = $this->handle('  ', []);

        $this->assertSame(['', null, null], [
            $handled->getNormalizedGameId(),
            $handled->getResult(),
            $handled->getErrorMessage(),
        ]);
    }

    /**
     * @param list<PsnHttpResponse> $answers
     */
    private function handle(string $gameId, array $answers): PsnGameLookupRequestResult
    {
        $this->transport = new FakePsnHttpTransport($answers);

        return PsnGameLookupRequestHandler::handle(
            new PsnGameLookupService(
                $this->database,
                fn (): PsnClient => new PsnClient('token', $this->transport),
            ),
            $gameId
        );
    }

    private function gameId(string $npCommunicationId): int
    {
        return (int) $this->fixture->fetchValue(
            'SELECT id FROM trophy_title WHERE np_communication_id = ?',
            [$npCommunicationId]
        );
    }
}
