<?php

declare(strict_types=1);

use PSN100\PlayStation\TrophyIconUrl;

require_once __DIR__ . '/TestCase.php';

final class TrophyIconUrlTest extends TestCase
{
    public function testFindsTheTitleAnIconBelongsTo(): void
    {
        $ps4 = 'https://image.api.playstation.com/trophy/np/NPWR13822_00_00E63FD8AB71E354/ABC.PNG';
        $ps5 = 'https://psnobj.prod.dl.playstation.net/psnobj/NPWR20004_00/8e91aa28-5a9d.png';

        $this->assertSame(null, TrophyIconUrl::findOtherOwner($ps4, 'NPWR13822_00'));
        $this->assertSame('NPWR13822_00', TrophyIconUrl::findOtherOwner($ps4, 'NPWR40855_00'));
        $this->assertSame(null, TrophyIconUrl::findOtherOwner($ps5, 'NPWR20004_00'));
        $this->assertSame('NPWR20004_00', TrophyIconUrl::findOtherOwner($ps5, 'NPWR40855_00'));
        $this->assertSame(null, TrophyIconUrl::findOtherOwner('https://example.test/icon.png', 'NPWR40855_00'));
        $this->assertSame(null, TrophyIconUrl::findOtherOwner('', 'NPWR40855_00'));

        // It is only certain for PS3, PS4 and PS Vita titles that an icon is not shared.
        $this->assertSame('NPWR13822_00', TrophyIconUrl::findOtherTrophySet($ps4, 'NPWR40855_00'));
        $this->assertSame(null, TrophyIconUrl::findOtherTrophySet($ps4, 'npwr13822_00'));
        $this->assertSame(null, TrophyIconUrl::findOtherTrophySet($ps5, 'NPWR40855_00'));
    }
}
