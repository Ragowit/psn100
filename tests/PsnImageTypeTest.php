<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\GameCardPicture;
use PSN100\Image\PsnImageType;

require_once __DIR__ . '/TestCase.php';

final class PsnImageTypeTest extends TestCase
{
    public function testEachTypeHasItsOwnDirectory(): void
    {
        $this->assertSame('/img/title/icon.png', PsnImageType::Title->getPath('icon.png', 'PS5'));
        $this->assertSame('/img/group/icon.png', PsnImageType::Group->getPath('icon.png', 'PS5'));
        $this->assertSame('/img/trophy/icon.png', PsnImageType::Trophy->getPath('icon.png', 'PS5'));
    }

    public function testAMissingPictureHasAPlaceholderForTheConsole(): void
    {
        foreach (['', PsnImageType::NO_FILE] as $noFile) {
            foreach (['PS5', 'PSVR2', 'PS4, PS5'] as $platforms) {
                foreach (PsnImageType::cases() as $type) {
                    $this->assertSame('/img/missing-ps5-game-and-trophy.png', $type->getPath($noFile, $platforms));
                }
            }

            $this->assertSame('/img/missing-ps4-game.png', PsnImageType::Title->getPath($noFile, 'PS4'));
            $this->assertSame('/img/missing-ps4-game.png', PsnImageType::Group->getPath($noFile, 'PS3, PSVITA'));
            $this->assertSame('/img/missing-ps4-trophy.png', PsnImageType::Trophy->getPath($noFile, 'PS4'));
        }
    }

    public function testTheFirstCardsLoadFirstAndTheRestWhenTheyAreNeeded(): void
    {
        $game = new Game(1, 'Tom & Jerry', 'icon.png', 'PS4');
        $render = static fn (?int $index): string
            => GameCardPicture::render($game, $game->getPath(), $game->getIconPath(), $game->name, $index);

        $this->assertStringContainsString('<a href="/game/1-tom-and-jerry">', $render(null));
        $this->assertStringContainsString('src="/img/title/icon.png" alt="Tom &amp; Jerry"', $render(null));
        $this->assertStringContainsString($game->renderPlatforms(), $render(null));
        $this->assertStringContainsString('<img fetchpriority="high"', $render(0));
        $this->assertStringContainsString('<img fetchpriority="high"', $render(3));
        $this->assertStringContainsString('<img loading="lazy"', $render(4));
        $this->assertStringContainsString('<img loading="lazy"', $render(null));
    }
}
