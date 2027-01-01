<?php

declare(strict_types=1);

use PSN100\Admin\AdminNotice;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\IgdbSubmissionAdminAction;
use PSN100\Admin\IgdbSubmissionAdminPage;
use PSN100\Igdb\IgdbClient;
use PSN100\Igdb\IgdbConfig;
use PSN100\Igdb\IgdbHttpResponse;
use PSN100\Igdb\IgdbHttpTransport;
use PSN100\Igdb\IgdbLinkManager;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbLookupStatus;
use PSN100\Igdb\IgdbReference;
use PSN100\Igdb\IgdbRejectionRepository;
use PSN100\Igdb\IgdbStateRepository;
use PSN100\Igdb\IgdbSubmissionKind;
use PSN100\Igdb\IgdbSubmissionQueue;
use PSN100\Igdb\IgdbSubmissionRepository;
use PSN100\Igdb\IgdbSubmissionResolver;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageForm.php';
require_once __DIR__ . '/PageProcess.php';

/**
 * Answers the resolver's games query with two known games.
 */
final class IgdbSubmissionQueueTestTransport implements IgdbHttpTransport
{
    public string $lastBody = '';

    public function post(string $url, array $headers, string $body): IgdbHttpResponse
    {
        if (str_contains($url, 'twitch.tv')) {
            return new IgdbHttpResponse(200, '{"access_token":"t","expires_in":5000000}');
        }

        $this->lastBody = $body;

        return new IgdbHttpResponse(200, json_encode([
            [
                'id' => 7334,
                'name' => 'Bloodborne',
                'slug' => 'bloodborne',
                'url' => 'https://www.igdb.com/games/bloodborne',
                'platforms' => [['id' => 48, 'abbreviation' => 'PS4']],
            ],
            [
                'id' => 1942,
                'name' => '1942',
                'slug' => '1942',
                'platforms' => [['id' => 99, 'name' => 'Family Computer'], ['id' => 52, 'abbreviation' => 'Arcade']],
            ],
        ], JSON_THROW_ON_ERROR));
    }
}

final class IgdbSubmissionQueueTest extends MysqlTestCase
{
    private IgdbSubmissionRepository $submissions;

    private IgdbLinkRepository $links;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addGame('NPWR00001_00', ['id' => 1, 'name' => 'Bloodborne', 'platform' => 'PS4']);
        $this->fixture->addGame('NPWR00002_00', ['id' => 2, 'name' => 'Some Game']);
        $this->submissions = new IgdbSubmissionRepository($this->database);
        $this->links = new IgdbLinkRepository($this->database);
    }

    public function testResolverFillsNamesAndFlagsUnknownGames(): void
    {
        $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(7334), null, 'a');
        $this->submissions->create(
            'NPWR00001_00',
            IgdbSubmissionKind::Suggestion,
            IgdbReference::tryParse('https://www.igdb.com/games/1942'),
            null,
            'b'
        );
        $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(5), null, 'c');

        $transport = new IgdbSubmissionQueueTestTransport();
        $this->assertSame(3, $this->createResolver($transport)->resolvePending());
        $this->assertStringContainsString('id = (7334,5) | slug = ("1942")', $transport->lastBody);

        $rows = $this->database->query(
            'SELECT proposed_igdb_id, igdb_name, igdb_url, igdb_platforms, lookup_status FROM igdb_submission ORDER BY id'
        )->fetchAll(PDO::FETCH_NUM);
        $this->assertSame(['7334', 'Bloodborne', 'https://www.igdb.com/games/bloodborne', 'PS4', '1'], array_map('strval', $rows[0]));
        $this->assertSame(['1942', '1942', 'https://www.igdb.com/games/1942', 'Arcade, Family Computer', '1'], array_map('strval', $rows[1]));
        $this->assertSame((string) IgdbLookupStatus::NotFound->value, (string) $rows[2][4]);

        $this->assertSame(0, $this->createResolver($transport)->resolvePending(), 'Nothing left to look up.');
    }

    public function testQueueGroupsVotesPerGame(): void
    {
        foreach (['a', 'b'] as $ip) {
            $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(7334), null, $ip);
        }
        $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(5), null, 'c');
        $this->createResolver(new IgdbSubmissionQueueTestTransport())->resolvePending();

        $this->links->save('NPWR00002_00', 42, IgdbLinkSource::Automatic);
        $this->submissions->create('NPWR00002_00', IgdbSubmissionKind::WrongLink, null, 42, 'a');

        $entries = new IgdbSubmissionQueue($this->database)->findOpen();

        $this->assertCount(2, $entries);
        $this->assertSame('Bloodborne', $entries[0]->gameName);
        $this->assertSame(2, $entries[0]->proposals[0]->count);
        $this->assertSame(7334, $entries[0]->proposals[0]->igdbGameId);
        $this->assertSame(IgdbLookupStatus::NotFound, $entries[0]->proposals[1]->lookupStatus);
        $this->assertSame(42, $entries[1]->linkedIgdbGameId);
        $this->assertSame(1, $entries[1]->noMatchReports);
    }

    public function testNewerPendingVoteKeepsResolvedGameDetails(): void
    {
        $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(7334), null, 'a');
        $this->createResolver(new IgdbSubmissionQueueTestTransport())->resolvePending();
        $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(7334), null, 'b');

        $proposal = new IgdbSubmissionQueue($this->database)->findOpen()[0]->proposals[0];

        $this->assertSame(2, $proposal->count);
        $this->assertSame(IgdbLookupStatus::Found, $proposal->lookupStatus);
        $this->assertSame('Bloodborne', $proposal->igdbName);
        $this->assertSame('https://www.igdb.com/games/bloodborne', $proposal->igdbUrl);
    }

    public function testResolverTurnsReportNamingTheLinkedGameIntoNoMatchReport(): void
    {
        $this->links->save('NPWR00001_00', 7334, IgdbLinkSource::Admin);
        $this->submissions->create(
            'NPWR00001_00',
            IgdbSubmissionKind::WrongLink,
            IgdbReference::tryParse('https://www.igdb.com/games/bloodborne'),
            7334,
            'a'
        );

        $this->createResolver(new IgdbSubmissionQueueTestTransport())->resolvePending();

        $entry = new IgdbSubmissionQueue($this->database)->findOpen()[0];
        $this->assertSame([], $entry->proposals);
        $this->assertSame(1, $entry->noMatchReports);
    }

    public function testRejectingTheLinkedGameDoesNothing(): void
    {
        $this->links->save('NPWR00001_00', 7334, IgdbLinkSource::Admin);

        IgdbLinkManager::create($this->database)->rejectProposal('NPWR00001_00', 7334);

        $this->assertFalse(new IgdbRejectionRepository($this->database)->isRejected('NPWR00001_00', 7334));
        $this->assertSame(7334, $this->links->find('NPWR00001_00')?->igdbGameId);
    }

    public function testAcceptLinksAndClearsSubmissions(): void
    {
        $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(7334), null, 'a');
        $this->createResolver(new IgdbSubmissionQueueTestTransport())->resolvePending();

        $notice = $this->post([
            'action' => IgdbSubmissionAdminAction::Accept->value,
            'np_communication_id' => 'NPWR00001_00',
            'igdb_game_id' => '7334',
        ]);

        $this->assertSame(
            'NPWR00001_00 is linked to IGDB ID 7334. The data appears after the next IGDB sync.',
            $notice->text
        );
        $this->assertFalse($notice->isError);
        $this->assertSame(IgdbLinkSource::Suggestion, $this->links->find('NPWR00001_00')?->source);
        $this->assertSame([], new IgdbSubmissionQueue($this->database)->findOpen());
    }

    public function testRejectRemembersGameAndClearsItsVotes(): void
    {
        $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(7334), null, 'a');
        $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(1942), null, 'b');
        $this->createResolver(new IgdbSubmissionQueueTestTransport())->resolvePending();

        $this->post([
            'action' => IgdbSubmissionAdminAction::Reject->value,
            'np_communication_id' => 'NPWR00001_00',
            'igdb_game_id' => '7334',
        ]);

        $this->assertTrue(new IgdbRejectionRepository($this->database)->isRejected('NPWR00001_00', 7334));
        $entries = new IgdbSubmissionQueue($this->database)->findOpen();
        $this->assertCount(1, $entries[0]->proposals);
        $this->assertSame(1942, $entries[0]->proposals[0]->igdbGameId);
    }

    public function testRejectAlsoClearsPendingVotesForTheSameId(): void
    {
        $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(7334), null, 'a');
        $this->createResolver(new IgdbSubmissionQueueTestTransport())->resolvePending();
        $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(7334), null, 'b');

        $this->post([
            'action' => IgdbSubmissionAdminAction::Reject->value,
            'np_communication_id' => 'NPWR00001_00',
            'igdb_game_id' => '7334',
        ]);

        $this->assertSame([], new IgdbSubmissionQueue($this->database)->findOpen());
    }

    public function testUnlinkRemovesLinkAndSubmissions(): void
    {
        $this->links->save('NPWR00002_00', 42, IgdbLinkSource::Automatic);
        $this->submissions->create('NPWR00002_00', IgdbSubmissionKind::WrongLink, null, 42, 'a');

        $this->post([
            'action' => IgdbSubmissionAdminAction::Unlink->value,
            'np_communication_id' => 'NPWR00002_00',
        ]);

        $this->assertSame(null, $this->links->find('NPWR00002_00'));
        $this->assertTrue(new IgdbRejectionRepository($this->database)->isRejected('NPWR00002_00', 42));
        $this->assertSame([], new IgdbSubmissionQueue($this->database)->findOpen());
    }

    public function testThePageHasAButtonForEachAnswer(): void
    {
        $this->database->exec("INSERT INTO admin_user (username, password_hash) VALUES ('admin', '')");
        $this->submissions->create('NPWR00001_00', IgdbSubmissionKind::Suggestion, IgdbReference::forId(7334), null, 'a');
        $this->createResolver(new IgdbSubmissionQueueTestTransport())->resolvePending();

        $html = PageProcess::open('admin/igdb.php', [], true);
        $html = PageProcess::send('admin/igdb.php', PageForm::read($html, 'form:has([value="accept"]) button'));

        $this->assertStringContainsString('role="alert">NPWR00001_00 is linked to IGDB ID 7334. The data', $html);
        $this->assertStringContainsString('No open suggestions or reports.', $html);
    }

    public function testRejectsMalformedPost(): void
    {
        $forms = [
            'Invalid request.' => [
                ['action' => 'accept'],
                ['action' => 'unlink', 'np_communication_id' => "NPWR'; DROP"],
                ['action' => 'delete', 'np_communication_id' => 'NPWR00001_00'],
            ],
            'Fill in IGDB ID with a number.' => [
                ['action' => 'accept', 'np_communication_id' => 'NPWR00001_00'],
                ['action' => 'reject', 'np_communication_id' => 'NPWR00001_00', 'igdb_game_id' => '4294967296'],
            ],
        ];

        foreach ($forms as $message => $fieldsOfForms) {
            foreach ($fieldsOfForms as $fields) {
                $notice = $this->post($fields);

                $this->assertSame([$message, true], [$notice->text, $notice->isError]);
            }
        }
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(array $fields): AdminNotice
    {
        return IgdbSubmissionAdminPage::fromDatabase($this->database)->handle(new AdminRequest('POST', $fields))
            ?? throw new RuntimeException('The form had no answer.');
    }

    private function createResolver(IgdbSubmissionQueueTestTransport $transport): IgdbSubmissionResolver
    {
        $client = new IgdbClient(
            new IgdbConfig('id', 'secret'),
            $transport,
            new IgdbStateRepository($this->database),
            static function (float $seconds): void {
            },
        );

        return new IgdbSubmissionResolver($client, $this->submissions);
    }
}
