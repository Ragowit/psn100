<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\History\HistoryRenderer;
use PSN100\History\HistoryValue;
use PSN100\Image\PsnImageType;

final class HistoryRendererTest extends TestCase
{
    private const string NOTHING = '<span class="history-diff__empty">&mdash;</span>';

    private HistoryRenderer $renderer;

    #[\Override]
    protected function setUp(): void
    {
        $this->renderer = new HistoryRenderer(new GameDetails(1, 'Race', 'NPWR00001_00', platform: 'PS5'));
    }

    public function testWhatIsNewOrTheSameInATableIsShownAsItIs(): void
    {
        $texts = [
            '&lt;b&gt;Win&lt;/b&gt;' => [
                new HistoryValue('<b>Win</b>', isNew: true),
                new HistoryValue('<b>Win</b>', '<b>Win</b>'),
            ],
            "Win<br />\na race" => [new HistoryValue("Win\na race", isNew: true)],
            '10' => [new HistoryValue(10, isNew: true), new HistoryValue(10, 10)],
            '0' => [new HistoryValue('0', isNew: true), new HistoryValue(0, 0)],
            self::NOTHING => [
                new HistoryValue(null, isNew: true),
                new HistoryValue(null),
                new HistoryValue(null, 'It is gone'),
            ],
        ];

        foreach ($texts as $html => $values) {
            foreach ($values as $value) {
                $this->assertSame((string) $html, $this->renderer->renderText($value));
            }
        }
    }

    public function testAChangedTextIsShownBelowThePreviousOne(): void
    {
        $this->assertSame(
            self::boxes(
                'Win <mark class="history-highlight history-highlight--removed">a</mark><br />' . "\nrace",
                'Win <mark class="history-highlight history-highlight--added">every</mark><br />' . "\nrace"
            ),
            $this->renderer->renderText(new HistoryValue("Win every\nrace", "Win a\nrace"))
        );
    }

    public function testANumberAndATextThatWasMissingHaveNoMarks(): void
    {
        $this->assertSame(self::boxes('10', '20'), $this->renderer->renderText(new HistoryValue(20, 10)));
        $this->assertSame(
            self::boxes(self::NOTHING, 'Win &amp; lose<br />' . "\nagain"),
            $this->renderer->renderText(new HistoryValue("Win & lose\nagain"))
        );
        $this->assertSame(self::boxes(self::NOTHING, '20'), $this->renderer->renderText(new HistoryValue(20)));
    }

    public function testTheTextOfTheFirstVersionStandsAlone(): void
    {
        $this->assertSame(
            self::boxes(null, 'Win a race'),
            $this->renderer->renderTextChange(new HistoryValue('Win a race', isNew: true))
        );
    }

    public function testAPictureHasItsNameAndSize(): void
    {
        $icon = new HistoryValue('a.png', isNew: true);

        $this->assertSame(
            '<img class="rounded" style="height: 3.5rem;" src="/thumbnail/group/a.png" loading="lazy" alt="&quot;Gold&quot;">',
            $this->renderer->renderIcon($icon, PsnImageType::Group, '"Gold"')
        );
        $this->assertSame(
            '<img class="rounded" style="height: 3.5rem;" src="/thumbnail/trophy/a.png" loading="lazy" alt="Win">',
            $this->renderer->renderIcon($icon, PsnImageType::Trophy, 'Win')
        );
        $this->assertSame(
            self::boxes(
                null,
                '<img class="rounded" style="height: 5.5rem;" src="/thumbnail/title/a.png" loading="lazy" alt="Race">'
            ),
            $this->renderer->renderIconChange($icon, PsnImageType::Title, 'Race')
        );
        $this->assertSame(
            self::NOTHING,
            $this->renderer->renderIcon(new HistoryValue(null, isNew: true), PsnImageType::Trophy, 'Win')
        );
    }

    public function testAChangedPictureIsShownBelowThePreviousOne(): void
    {
        $image = '<img class="rounded" style="height: 3.5rem;" src="/%s" loading="lazy" alt="Win">';

        $this->assertSame(
            self::boxes(sprintf($image, 'img/missing-ps5-game-and-trophy.png'), sprintf($image, 'thumbnail/trophy/b.png')),
            $this->renderer->renderIcon(new HistoryValue('b.png', '.png'), PsnImageType::Trophy, 'Win')
        );
        $this->assertSame(
            self::boxes(self::NOTHING, sprintf($image, 'thumbnail/trophy/b.png')),
            $this->renderer->renderIcon(new HistoryValue('b.png'), PsnImageType::Trophy, 'Win')
        );
        $this->assertSame(
            sprintf($image, 'thumbnail/trophy/b.png'),
            $this->renderer->renderIcon(new HistoryValue('b.png', 'b.png'), PsnImageType::Trophy, 'Win')
        );
    }

    private static function boxes(?string $previous, string $current): string
    {
        $html = $previous === null ? '' : '<div class="history-diff__previous">'
            . "<span class=\"visually-hidden\">Previous value:</span>{$previous}</div>";

        return "<div class=\"history-diff\">{$html}<div class=\"history-diff__current\">"
            . "<span class=\"visually-hidden\">New value:</span>{$current}</div></div>";
    }
}
