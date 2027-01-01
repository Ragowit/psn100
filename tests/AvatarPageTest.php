<?php

declare(strict_types=1);

use PSN100\AvatarPage;
use PSN100\AvatarService;

require_once __DIR__ . '/MysqlTestCase.php';

final class AvatarPageTest extends MysqlTestCase
{
    private AvatarService $avatarService;

    private int $lastAccountId = 0;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->avatarService = new AvatarService($this->database);
        $this->lastAccountId = 0;
    }

    public function testGetAvatarsReturnsCountsForCurrentPage(): void
    {
        $this->insertPlayer('alpha.png');
        $this->insertPlayer('alpha.png');
        $this->insertPlayer('bravo.png');
        $this->insertPlayer('charlie.png', 1); // Flagged player should be ignored.

        $page = AvatarPage::fromQueryParameters($this->avatarService, ['page' => '1'], 2);
        $avatars = $page->getAvatars();

        $this->assertCount(2, $avatars);
        $this->assertSame('alpha.png', $avatars[0]->getUrl());
        $this->assertSame(2, $avatars[0]->getCount());
        $this->assertSame('bravo.png', $avatars[1]->getUrl());
        $this->assertSame(1, $avatars[1]->getCount());
        $this->assertSame(1, $page->getPaginator()->getLastPage());
    }

    public function testEveryPageKnowsTheNumberOfPages(): void
    {
        foreach (['alpha.png', 'bravo.png', 'bravo.png', 'charlie.png', 'delta.png', 'echo.png'] as $avatarUrl) {
            $this->insertPlayer($avatarUrl);
        }

        $listed = [];

        foreach ([1, 2, 3] as $number) {
            $page = AvatarPage::fromQueryParameters($this->avatarService, ['page' => (string) $number], 2);
            $paginator = $page->getPaginator();
            $this->assertSame([$number, 3], [$paginator->getCurrentPage(), $paginator->getLastPage()]);

            foreach ($page->getAvatars() as $avatar) {
                $listed[] = $avatar->getUrl();
            }
        }

        $this->assertSame(['bravo.png', 'alpha.png', 'charlie.png', 'delta.png', 'echo.png'], $listed);
    }

    public function testCurrentPageIsClampedWhenRequestedPageExceedsTotalPages(): void
    {
        $this->insertPlayer('alpha.png');
        $this->insertPlayer('bravo.png');
        $this->insertPlayer('charlie.png');

        $page = AvatarPage::fromQueryParameters($this->avatarService, ['page' => '5'], 2);

        $paginator = $page->getPaginator();
        $this->assertSame([2, 2], [$paginator->getCurrentPage(), $paginator->getLastPage()]);

        $avatars = $page->getAvatars();
        $this->assertCount(1, $avatars);
        $this->assertSame('charlie.png', $avatars[0]->getUrl());
    }

    public function testCurrentPageDefaultsToOneWhenNoAvatarsExist(): void
    {
        $page = AvatarPage::fromQueryParameters($this->avatarService, ['page' => '10'], 5);

        $paginator = $page->getPaginator();
        $this->assertSame([1, 1], [$paginator->getCurrentPage(), $paginator->getLastPage()]);
        $this->assertCount(0, $page->getAvatars());
    }

    private function insertPlayer(string $avatarUrl, int $status = 0): void
    {
        $this->fixture->addPlayer((string) ++$this->lastAccountId, ['avatar_url' => $avatarUrl, 'status' => $status]);
    }
}
