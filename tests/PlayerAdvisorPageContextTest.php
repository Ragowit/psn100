<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\Paginator;
use PSN100\PlayerAdvisorFilter;
use PSN100\PlayerAdvisorPage;
use PSN100\PlayerAdvisorPageContext;
use PSN100\PlayerPlatformFilterOption;
use PSN100\PlayerStatus;
use PSN100\PlayerStatusNotice;
use PSN100\PlayerSummary;
use PSN100\PlayerTrophy;
use PSN100\Trophy;
use PSN100\TrophyType;

final class PlayerAdvisorPageContextTest extends TestCase
{
    public function testContextAggregatesDependencies(): void
    {
        $filter = PlayerAdvisorFilter::fromArray(['ps5' => 'true']);
        $playerSummary = new PlayerSummary(10, 3, 75.0, 25);
        $trophies = [new PlayerTrophy(new Trophy(new Game(7, 'Sample Game'), 42, TrophyType::Gold, 'Trophy'))];
        $page = $this->createPageStub($trophies);

        $context = PlayerAdvisorPageContext::fromComponents(
            $page,
            $playerSummary,
            $filter,
            'ExampleUser',
            PlayerStatus::NORMAL,
            '456789'
        );

        $this->assertSame($page, $context->getPlayerAdvisorPage());
        $this->assertSame($playerSummary, $context->getPlayerSummary());
        $this->assertSame($filter, $context->getFilter());
        $this->assertSame("ExampleUser's Trophy Advisor ~ PSN 100%", $context->getTitle());
        $this->assertSame('ExampleUser', $context->getPlayerOnlineId());
        $this->assertTrue($context->getPlayerStatusNotice() === null);

        $navigation = $context->getPlayerNavigation();
        $links = $navigation->getLinks();
        $this->assertSame('/player/ExampleUser/advisor', $links[3]->getUrl());
        $this->assertTrue($links[3]->isActive());

        $platformOptions = $context->getPlatformFilterOptions()->getOptions();
        $ps5Option = null;

        foreach ($platformOptions as $option) {
            if ($option->getInputName() === 'ps5') {
                $ps5Option = $option;
                break;
            }
        }

        $this->assertTrue($ps5Option instanceof PlayerPlatformFilterOption);
        $this->assertTrue($ps5Option->isSelected());
    }

    public function testContextCreatesStatusNoticeForFlaggedPlayers(): void
    {
        $filter = PlayerAdvisorFilter::fromArray([]);
        $playerSummary = new PlayerSummary(0, 0, null, 0);
        $page = $this->createPageStub([]);

        $context = PlayerAdvisorPageContext::fromComponents(
            $page,
            $playerSummary,
            $filter,
            'FlaggedUser',
            PlayerStatus::FLAGGED,
            '123456'
        );

        $notice = $context->getPlayerStatusNotice();
        $this->assertTrue($notice instanceof PlayerStatusNotice);
        $this->assertStringContainsString('funny looking trophy data', $notice->getMessage());
    }

    public function testContextCreatesStatusNoticeForPrivatePlayers(): void
    {
        $filter = PlayerAdvisorFilter::fromArray([]);
        $playerSummary = new PlayerSummary(0, 0, null, 0);
        $page = $this->createPageStub([]);

        $context = PlayerAdvisorPageContext::fromComponents(
            $page,
            $playerSummary,
            $filter,
            'PrivateUser',
            PlayerStatus::PRIVATE_PROFILE,
            null
        );

        $notice = $context->getPlayerStatusNotice();
        $this->assertTrue($notice instanceof PlayerStatusNotice);
        $this->assertStringContainsString('private</a> profile', $notice->getMessage());
    }

    /**
     * @param list<PlayerTrophy> $trophies
     */
    private function createPageStub(array $trophies): PlayerAdvisorPage
    {
        return new readonly class ($trophies) extends PlayerAdvisorPage {
            /**
             * @param list<PlayerTrophy> $trophies
             */
            public function __construct(private array $trophies)
            {
            }

            public function getAdvisableTrophies(): array
            {
                return $this->trophies;
            }

            public function getPaginator(): Paginator
            {
                return new Paginator(1, count($this->trophies), 50);
            }
        };
    }
}
