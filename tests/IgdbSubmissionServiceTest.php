<?php

declare(strict_types=1);

use PSN100\CsrfTokenManager;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbLookupStatus;
use PSN100\Igdb\IgdbRejectionRepository;
use PSN100\Igdb\IgdbSubmissionRepository;
use PSN100\Igdb\IgdbSubmissionRequest;
use PSN100\Igdb\IgdbSubmissionService;
use PSN100\IpRateLimitService;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';
require_once __DIR__ . '/TestSession.php';

final class IgdbSubmissionServiceTest extends MysqlTestCase
{
    private IgdbLinkRepository $links;

    private IgdbSubmissionService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        TestSession::start();
        $fixture = new MysqlTrophyFixture($this->database);

        foreach (['MERGE_000001', 'MERGE_000002'] as $npCommunicationId) {
            $fixture->addTitle($npCommunicationId, []);
        }

        for ($number = 1; $number <= 6; $number++) {
            $fixture->addTitle("NPWR0000{$number}_00", []);
        }

        $this->links = new IgdbLinkRepository($this->database);
        $this->service = new IgdbSubmissionService(
            $this->links,
            new IgdbRejectionRepository($this->database),
            new IgdbSubmissionRepository($this->database),
            new IpRateLimitService($this->database),
        );
    }

    #[\Override]
    protected function tearDown(): void
    {
        TestSession::end();
    }

    public function testNothingHappensWithoutSubmission(): void
    {
        $target = $this->service->resolveTarget('NPWR00001_00', null);

        $this->assertSame(null, $this->service->handle($target, IgdbSubmissionRequest::fromArrays([], [])));
    }

    public function testStoresSuggestionByUrlForListWithoutLink(): void
    {
        $result = $this->submit('NPWR00001_00', 'https://www.igdb.com/games/bloodborne');

        $this->assertTrue($result?->success === true);
        $row = $this->database->query('SELECT * FROM igdb_submission')->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('NPWR00001_00', $row['np_communication_id']);
        $this->assertSame('1', (string) $row['kind']);
        $this->assertSame('slug:bloodborne', $row['igdb_reference']);
        $this->assertSame((string) IgdbLookupStatus::Pending->value, (string) $row['lookup_status']);
    }

    public function testSuggestionNeedsAnIgdbGame(): void
    {
        $this->assertStringContainsString('Enter an IGDB ID', (string) $this->submit('NPWR00001_00', '')?->message);
        $this->assertStringContainsString('Enter an IGDB ID', (string) $this->submit('NPWR00001_00', 'blood')?->message);
        $this->assertSame('0', (string) $this->database->query('SELECT COUNT(*) FROM igdb_submission')->fetchColumn());
    }

    public function testOneOpenSubmissionPerIpAndList(): void
    {
        $this->submit('NPWR00001_00', '7334');
        $second = $this->submit('NPWR00001_00', '7335');
        $other = $this->submit('NPWR00001_00', '7335', '192.0.2.2');

        $this->assertFalse($second?->success ?? true);
        $this->assertStringContainsString('already sent', (string) $second?->message);
        $this->assertTrue($other?->success === true);
    }

    public function testWrongLinkReportMayLeaveGameEmpty(): void
    {
        $this->links->save('NPWR00001_00', 7334, IgdbLinkSource::Admin);

        $result = $this->submit('NPWR00001_00', '');

        $this->assertTrue($result?->success === true);
        $row = $this->database->query('SELECT * FROM igdb_submission')->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('2', (string) $row['kind']);
        $this->assertSame('7334', (string) $row['reported_igdb_id']);
        $this->assertSame((string) IgdbLookupStatus::NotNeeded->value, (string) $row['lookup_status']);
    }

    public function testReportCannotNameTheCurrentGame(): void
    {
        $this->links->save('NPWR00001_00', 7334, IgdbLinkSource::Admin);

        $this->assertStringContainsString('already linked', (string) $this->submit('NPWR00001_00', '7334')?->message);
    }

    public function testRejectedGameIsTurnedAway(): void
    {
        new IgdbRejectionRepository($this->database)->add('NPWR00001_00', 99);

        $result = $this->submit('NPWR00001_00', '99');

        $this->assertStringContainsString('already been reviewed', (string) $result?->message);
    }

    public function testMergedChildWithoutLinkUsesParent(): void
    {
        $this->links->save('MERGE_000001', 7334, IgdbLinkSource::Admin);

        $target = $this->service->resolveTarget('NPWR00001_00', 'MERGE_000001');
        $this->assertSame('MERGE_000001', $target->npCommunicationId);
        $this->assertSame(7334, $target->link?->igdbGameId);

        $unlinkedParent = $this->service->resolveTarget('NPWR00002_00', 'MERGE_000002');
        $this->assertSame('MERGE_000002', $unlinkedParent->npCommunicationId);
        $this->assertSame(null, $unlinkedParent->link);

        $this->links->save('NPWR00003_00', 5, IgdbLinkSource::Admin);
        $this->assertSame('NPWR00003_00', $this->service->resolveTarget('NPWR00003_00', 'MERGE_000001')->npCommunicationId);
    }

    public function testAnAddressCannotSendTooManySubmissions(): void
    {
        for ($number = 1; $number <= 5; $number++) {
            $this->assertTrue($this->submit("NPWR0000{$number}_00", '7334')?->success === true);
        }

        $this->assertStringContainsString('Too many submissions', (string) $this->submit('NPWR00006_00', '7334')?->message);
        $this->assertTrue($this->submit('NPWR00006_00', '7334', '192.0.2.2')?->success === true);
    }

    public function testInvalidCsrfTokenIsRejected(): void
    {
        $target = $this->service->resolveTarget('NPWR00001_00', null);
        $request = IgdbSubmissionRequest::fromArrays(
            ['igdb_reference' => '7334', '_csrf_token' => 'nope'],
            ['REMOTE_ADDR' => '192.0.2.1']
        );

        $this->assertStringContainsString('session has expired', (string) $this->service->handle($target, $request)?->message);
    }

    private function submit(
        string $npCommunicationId,
        string $reference,
        string $ip = '192.0.2.1'
    ): ?\PSN100\Igdb\IgdbSubmissionResult {
        $request = IgdbSubmissionRequest::fromArrays(
            ['igdb_reference' => $reference, '_csrf_token' => CsrfTokenManager::getToken('public')],
            ['REMOTE_ADDR' => $ip]
        );

        return $this->service->handle($this->service->resolveTarget($npCommunicationId, null), $request);
    }
}
