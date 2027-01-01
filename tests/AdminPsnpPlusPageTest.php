<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\PsnpPlusPage;
use PSN100\Admin\PsnpPlusPageResult;
use PSN100\PsnpPlus\PsnpPlusClient;
use PSN100\PsnpPlus\PsnpPlusGame;
use PSN100\PsnpPlus\PsnpPlusList;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageForm.php';
require_once __DIR__ . '/PageProcess.php';

final class AdminPsnpPlusPageTest extends MysqlTestCase
{
    private const string PAGE = 'admin/psnp-plus.php';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->execute("INSERT INTO admin_user (username, password_hash) VALUES ('admin', '')");
    }

    public function testListsWhatIsNotTheSameOnPsnpPlus(): void
    {
        $this->addGame(20, '<Online> Game', 101, [0, 1]);
        $this->addGame(30, 'Without an id', null, [1]);
        $this->addGame(40, 'Another Game', 104, []);
        new PsnpPlusList($this->database)->replace([
            new PsnpPlusGame(101, [2, 3, 7]),
            new PsnpPlusGame(104, [1, 2]),
            new PsnpPlusGame(900, [1]),
        ]);

        $html = PageProcess::open(self::PAGE, [], true);
        $text = self::readText($html);

        $this->assertSame(['_csrf_token' => 'token'], PageForm::read($html, 'button[name=refresh]'));

        $this->assertStringContainsString(
            'PSNProfiles ID <a href="https://psnprofiles.com/trophies/900" target="_blank" rel="noopener">900</a>'
                . ' not in our database. <button type="submit" name="hide" value="900"',
            $text
        );
        $this->assertStringContainsString(
            '<a href="../game/20" target="_blank" rel="noopener">&lt;Online&gt; Game</a> </strong><br>'
                . ' <a href="unobtainable.php?status=1&amp;trophy=202">Unobtainable</a>: 3<br>'
                . ' <a href="unobtainable.php?status=0&amp;trophy=200">Obtainable</a>: 1<br>'
                . ' Not in our database: 7. <a href="rescan.php?game=20">Rescan the game</a> or'
                . ' <a href="detail.php?game=20">check its PSNProfiles ID</a>.',
            $text
        );
        $this->assertStringContainsString(
            'Another Game</a> </strong><br>'
                . ' <a href="unobtainable.php?status=1&amp;trophy=400,401">Unobtainable</a>: 1, 2<br> </div>',
            $text
        );
        $this->assertStringContainsString(
            'Without an id</a> </strong><br> <a href="unobtainable.php?status=0&amp;trophy=301">Obtainable</a>: 2<br>'
                . ' It <a href="detail.php?game=30">has no PSNProfiles ID</a> here, so it may still be on the list.',
            $text
        );
        $this->assertFalse(str_contains($text, 'Hidden games'));
    }

    public function testAMissingGameCanBeHiddenAndShownAgain(): void
    {
        new PsnpPlusList($this->database)->replace([new PsnpPlusGame(900, [1]), new PsnpPlusGame(901, [1])]);

        $text = self::readText(PageProcess::send(self::PAGE, ['hide' => '900']));

        $this->assertStringContainsString('PSNProfiles ID 900 is hidden until we have the game.', $text);
        $this->assertFalse(str_contains($text, 'name="hide" value="900"'));
        $this->assertStringContainsString('name="hide" value="901"', $text);
        $this->assertStringContainsString("<summary>Hidden games that we don't have (1)</summary>", $text);
        $this->assertStringContainsString('name="show" value="900"', $text);

        $text = self::readText(PageProcess::send(self::PAGE, ['show' => '900']));

        $this->assertStringContainsString('PSNProfiles ID 900 is no longer hidden.', $text);
        $this->assertStringContainsString('name="hide" value="900"', $text);
        $this->assertFalse(str_contains($text, 'Hidden games'));
    }

    public function testSaysSoWhenTheListIsNotDownloaded(): void
    {
        $this->addGame(20, 'Online Game', 101, [0]);

        $text = self::readText(PageProcess::open(self::PAGE, [], true));

        $this->assertStringContainsString("Refresh PSNP+ list</button> It hasn't been downloaded yet.", $text);
        $this->assertFalse(str_contains($text, 'Online Game'));
    }

    public function testRefreshesTheListUnlessItCannotBeDownloaded(): void
    {
        $list = json_encode(['list' => array_fill(900, 1200, ['trophies' => [1]])], JSON_THROW_ON_ERROR);
        $result = $this->submit('data:application/json,' . $list, ['refresh' => '1']);

        $this->assertSame('The list is refreshed. It has 1,200 games.', $result->notice?->text);
        $this->assertFalse($result->notice->isError);
        $this->assertCount(1200, $result->report->missingGames ?? []);

        $result = $this->submit('data:application/json,{}', ['refresh' => '1']);

        $this->assertSame('PSNP+ sent a list without games.', $result->notice?->text);
        $this->assertTrue($result->notice->isError);
        $this->assertCount(1200, $result->report->missingGames ?? []);
    }

    public function testRefusesAnythingElse(): void
    {
        $messages = [
            'Invalid request.' => [[], ['action' => 'hide']],
            'Fill in PSNProfiles ID with a number.' => [['hide' => ''], ['hide' => '-1'], ['show' => '12a']],
        ];

        foreach ($messages as $message => $requests) {
            foreach ($requests as $fields) {
                $notice = $this->submit('/there/is/no/list.json', $fields)->notice;

                $this->assertSame([$message, true], [$notice?->text, $notice?->isError]);
            }
        }

        $this->assertSame(0, $this->fixture->fetchValue('SELECT COUNT(*) FROM psnp_plus_hidden_game'));
    }

    /**
     * @param array<string, string> $fields
     */
    private function submit(string $listUrl, array $fields): PsnpPlusPageResult
    {
        return new PsnpPlusPage(new PsnpPlusClient($listUrl), new PsnpPlusList($this->database))
            ->handle(new AdminRequest('POST', $fields));
    }

    /**
     * Adds a game with three trophies. The ids of them are that of the game and their order id.
     *
     * @param list<int> $unobtainable order ids
     */
    private function addGame(int $id, string $name, ?int $psnprofilesId, array $unobtainable): void
    {
        $np = sprintf('NPWR%05d_00', $id);
        $this->fixture->addGame($np, ['id' => $id, 'name' => $name], ['psnprofiles_id' => $psnprofilesId]);

        foreach (range(0, 2) as $orderId) {
            $this->fixture->addTrophy(
                $np,
                'default',
                $orderId,
                'bronze',
                ['id' => $id * 10 + $orderId],
                ['status' => (int) in_array($orderId, $unobtainable, true)]
            );
        }
    }

    /**
     * @return string the HTML without the line breaks between its parts
     */
    private static function readText(string $html): string
    {
        return (string) preg_replace('/\s+/', ' ', $html);
    }
}
