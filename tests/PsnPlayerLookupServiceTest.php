<?php

declare(strict_types=1);

use PSN100\Admin\PsnPlayerLookupRequestHandler;
use PSN100\Admin\PsnPlayerLookupRequestResult;
use PSN100\Admin\PsnPlayerLookupService;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnHttpResponse;

require_once __DIR__ . '/FakePsnHttpTransport.php';
require_once __DIR__ . '/TestCase.php';

final class PsnPlayerLookupServiceTest extends TestCase
{
    private FakePsnHttpTransport $transport;

    public function testShowsTheProfileAndTheTrophySummary(): void
    {
        $profile = ['profile' => [
            'accountId' => '1234567890',
            'onlineId' => 'Example',
            'npId' => base64_encode('example@a6.us'),
        ]];
        $summary = ['trophyLevel' => 315, 'earnedTrophies' => ['bronze' => 1, 'platinum' => 4]];

        $handled = $this->handle(' Example ', [
            FakePsnHttpTransport::json($profile),
            FakePsnHttpTransport::json($summary),
        ]);

        $this->assertSame([...$profile, 'trophySummary' => $summary], $handled->getResult());
        $this->assertSame(
            ['Example', null, 'example@a6.us', 'US'],
            [
                $handled->getNormalizedOnlineId(),
                $handled->getErrorMessage(),
                $handled->getDecodedNpId(),
                $handled->getNpCountry(),
            ]
        );
        $this->assertStringContainsString('/userProfile/v1/users/Example/profile2?', $this->transport->urls[0]);
        $this->assertSame(
            'https://m.np.playstation.com/api/trophy/v1/users/1234567890/trophySummary',
            $this->transport->urls[1]
        );
    }

    public function testAPlayerWhoHidesTheTrophiesStillHasAProfile(): void
    {
        $profile = ['profile' => ['accountId' => '42', 'onlineId' => 'Example']];

        $handled = $this->handle('Example', [
            FakePsnHttpTransport::json($profile),
            new PsnHttpResponse(403, [], '{}'),
        ]);

        $this->assertSame($profile, $handled->getResult());
        $this->assertSame([null, null], [$handled->getErrorMessage(), $handled->getDecodedNpId()]);
    }

    public function testTellsWhyThereIsNothingToShow(): void
    {
        $this->assertSame(
            'Player "Nobody" was not found.',
            $this->handle('Nobody', [new PsnHttpResponse(404, [], '{}')])->getErrorMessage()
        );
        $this->assertSame(
            'PlayStation API answered HTTP 400 for /userProfile/v1/users/%3F/profile2',
            $this->handle('?', [new PsnHttpResponse(400, [], '{}')])->getErrorMessage()
        );

        $handled = PsnPlayerLookupRequestHandler::handle(
            new PsnPlayerLookupService(static fn (): PsnClient => throw new RuntimeException()),
            'Example'
        );
        $this->assertSame(
            'An unexpected error occurred while looking up the player. Please try again later.',
            $handled->getErrorMessage()
        );
    }

    public function testNothingIsLookedUpWithoutAnOnlineId(): void
    {
        $handled = $this->handle('   ', []);

        $this->assertSame(
            ['', null, null],
            [$handled->getNormalizedOnlineId(), $handled->getResult(), $handled->getErrorMessage()]
        );
    }

    /**
     * @param list<PsnHttpResponse> $answers
     */
    private function handle(string $onlineId, array $answers): PsnPlayerLookupRequestResult
    {
        $this->transport = new FakePsnHttpTransport($answers);

        return PsnPlayerLookupRequestHandler::handle(
            new PsnPlayerLookupService(fn (): PsnClient => new PsnClient('token', $this->transport)),
            $onlineId
        );
    }
}
