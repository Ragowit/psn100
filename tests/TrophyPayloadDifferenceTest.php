<?php

declare(strict_types=1);

use PSN100\Cron\TrophyPayloadDifference;

require_once __DIR__ . '/TestCase.php';

final class TrophyPayloadDifferenceTest extends TestCase
{
    public function testIconAddressesOfTheSameTitleAreShownWhole(): void
    {
        // Longer than any other value that is compared often: a folder and a file name of 40 digits each.
        $address = 'https://image.api.playstation.com/trophy/np/NPWR14616_00_00' . str_repeat('9', 40) . '/%s.PNG';
        $icon = sprintf($address, str_repeat('A', 40));
        $otherIcon = sprintf($address, str_repeat('B', 40));

        $this->assertSame(
            [sprintf('icon: "%s" vs "%s"', $icon, $otherIcon)],
            TrophyPayloadDifference::describe(['icon' => $icon], ['icon' => $otherIcon]),
        );
    }

    public function testLongValuesShowThePartThatDiffers(): void
    {
        $shared = str_repeat('å', 300);

        $this->assertSame(
            [sprintf(
                'detail: …%1$sExpected end" vs …%1$sWrong end"',
                str_repeat('å', 20),
            )],
            TrophyPayloadDifference::describe(
                ['detail' => $shared . 'Expected end'],
                ['detail' => $shared . 'Wrong end'],
            ),
        );
    }

    public function testShortValuesAreShownFromTheStart(): void
    {
        $this->assertSame(
            ['name: "The same beginning, one" vs "The same beginning, two"', 'version: "01.00" vs (missing)'],
            TrophyPayloadDifference::describe(
                ['name' => 'The same beginning, one', 'version' => '01.00'],
                ['name' => 'The same beginning, two'],
            ),
        );
    }
}
