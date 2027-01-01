<?php

declare(strict_types=1);

use PSN100\Admin\AdminNotice;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\DeletePlayerConfirmation;
use PSN100\Admin\DeletePlayerRequestHandler;
use PSN100\Admin\DeletePlayerService;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageForm.php';
require_once __DIR__ . '/PageProcess.php';

final class DeletePlayerRequestHandlerTest extends MysqlTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addPlayer('5005', ['online_id' => 'Example<User>']);
        $this->fixture->insert('player_report', ['account_id' => 5005]);
        $this->fixture->insert('player_report', ['account_id' => 5005, 'ip_address' => '127.0.0.2']);
    }

    public function testThePageItselfDeletesNothing(): void
    {
        $fields = ['account_id' => '5005', 'confirm_delete' => '1'];

        $this->assertSame(null, $this->handle($fields, 'GET'));
        $this->assertSame(1, $this->countPlayers());
    }

    public function testRefusesWhatNamesNoPlayer(): void
    {
        $refused = [
            'Please provide an account ID or an online ID.' => ['account_id' => '', 'online_id' => ''],
            'Please provide a numeric account ID.' => ['account_id' => '12ab'],
            'No player was found with that account ID.' => ['account_id' => '1234', 'online_id' => 'Example<User>'],
            'No player was found with that online ID.' => ['account_id' => '', 'online_id' => 'MissingUser'],
        ];

        foreach ($refused as $message => $fields) {
            $this->assertNotice(AdminNotice::error(new RuntimeException($message)), $fields);
            $this->assertNotice(AdminNotice::error(new RuntimeException($message)), $fields + ['confirm_delete' => '1']);
        }

        $this->assertSame(1, $this->countPlayers());
    }

    public function testAsksBeforeItDeletesThePlayer(): void
    {
        foreach ([['account_id' => '5005'], ['online_id' => 'example<user>']] as $fields) {
            $player = $this->handle($fields + ['opt_out' => '1']);

            $this->assertTrue($player instanceof DeletePlayerConfirmation);
            $this->assertSame(['5005', 'Example<User>'], [$player->accountId, $player->onlineId]);
        }

        $this->assertSame(1, $this->countPlayers());
    }

    public function testThePageLinksToThePlayerAndDeletesWhenTheAdminSaysYes(): void
    {
        $this->fixture->execute("INSERT INTO admin_user (username, password_hash) VALUES ('admin', '')");

        $html = PageProcess::send('admin/delete-player.php', ['online_id' => 'example<user>']);
        $this->assertStringContainsString('<a href="/player/Example%3CUser%3E" target="_blank"', $html);
        $this->assertStringContainsString('>Example&lt;User&gt;</a>?', $html);
        $this->assertSame(1, $this->countPlayers());

        $html = PageProcess::send('admin/delete-player.php', PageForm::read($html, '[name="confirm_delete"]'));
        $this->assertStringContainsString('role="alert">Deleted data for account ID 5005.<ul', $html);
        $this->assertStringContainsString('<li>player: 1 rows deleted</li>', $html);
        $this->assertStringContainsString('<li>player_report: 2 rows deleted</li>', $html);
        $this->assertFalse(str_contains($html, 'Are you sure'));
        $this->assertSame(0, $this->countPlayers());
        $this->assertSame(0, $this->fixture->fetchValue('SELECT COUNT(*) FROM player_opt_out'));
    }

    public function testCanOptThePlayerOut(): void
    {
        $notice = $this->handle(['account_id' => '5005', 'confirm_delete' => '1', 'opt_out' => '1']);

        $this->assertTrue($notice instanceof AdminNotice);
        $this->assertSame(
            "Deleted data for account ID 5005. The player is opted out and won't be added again.",
            $notice->text
        );
        $this->assertSame(0, $this->countPlayers());
        $this->assertSame(5005, $this->fixture->fetchValue('SELECT account_id FROM player_opt_out'));
    }

    public function testKeepsThePlayerWhenSomethingGoesWrong(): void
    {
        $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $connection->interruptBefore('DELETE FROM player', static fn () => throw new RuntimeException('Interrupted'));

        $this->assertNotice(
            AdminNotice::error(new RuntimeException('Interrupted')),
            ['account_id' => '5005', 'confirm_delete' => '1'],
            $connection
        );
        $this->assertSame(1, $this->countPlayers());
    }

    /**
     * @param array<string, string> $fields
     */
    private function assertNotice(AdminNotice $expected, array $fields, ?PDO $database = null): void
    {
        $notice = $this->handle($fields, database: $database);

        $this->assertTrue($notice instanceof AdminNotice);
        $this->assertSame([$expected->text, $expected->isError], [$notice->text, $notice->isError]);
    }

    /**
     * @param array<string, string> $fields
     */
    private function handle(
        array $fields,
        string $method = 'POST',
        ?PDO $database = null,
    ): DeletePlayerConfirmation|AdminNotice|null {
        return new DeletePlayerRequestHandler(new DeletePlayerService($database ?? $this->database))
            ->handle(new AdminRequest($method, $fields));
    }

    private function countPlayers(): int
    {
        return (int) $this->fixture->fetchValue('SELECT COUNT(*) FROM player');
    }
}
