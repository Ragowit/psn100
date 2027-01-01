<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\DeletePlayerRequestHandler;
use PSN100\Admin\DeletePlayerRequestResult;
use PSN100\Admin\DeletePlayerService;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';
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
        $result = $this->handle([], 'GET');

        $this->assertSame(null, $result->getSuccessMessage());
        $this->assertSame(null, $result->getErrorMessage());
        $this->assertSame(null, $result->getConfirmation());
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
            $result = $this->handle([...$fields, 'confirm_delete' => '1']);

            $this->assertSame("<p>{$message}</p>", $result->getErrorMessage());
            $this->assertSame(null, $result->getConfirmation());
        }

        $this->assertSame(1, $this->countPlayers());
    }

    public function testAsksBeforeItDeletesThePlayer(): void
    {
        foreach ([['account_id' => '5005'], ['online_id' => 'example<user>']] as $fields) {
            $result = $this->handle($fields);

            $this->assertSame('5005', $result->getConfirmation()?->getAccountId());
            $this->assertSame('Example<User>', $result->getConfirmation()->getOnlineId());
            $this->assertSame(null, $result->getErrorMessage());
            $this->assertSame(null, $result->getSuccessMessage());
        }

        $this->assertSame(1, $this->countPlayers());

        $result = $this->handle(
            ['account_id' => '5005', 'online_id' => 'Example<User>', 'confirm_delete' => '1']
        );

        $this->assertSame(null, $result->getErrorMessage());
        $this->assertSame(null, $result->getConfirmation());
        $success = (string) $result->getSuccessMessage();
        $this->assertStringContainsString('<p>Deleted data for account ID 5005.</p><ul><li>player: 1 rows deleted</li>', $success);
        $this->assertStringContainsString('<li>player_report: 2 rows deleted</li>', $success);
        $this->assertSame(0, $this->countPlayers());
        $this->assertSame(0, $this->fixture->fetchValue('SELECT COUNT(*) FROM player_opt_out'));
    }

    public function testThePageLinksToThePlayerAndSendsTheAnswer(): void
    {
        $this->fixture->execute("INSERT INTO admin_user (username, password_hash) VALUES ('admin', '')");

        $html = PageProcess::send('admin/delete-player.php', ['online_id' => 'example<user>']);

        $this->assertStringContainsString('<a href="/player/Example%3CUser%3E" target="_blank"', $html);
        $this->assertStringContainsString('>Example&lt;User&gt;</a>?', $html);
        $fields = ['account_id' => '5005', 'online_id' => 'Example&lt;User&gt;', 'confirm_delete' => '1'];
        foreach ($fields as $name => $value) {
            $this->assertStringContainsString("<input type=\"hidden\" name=\"{$name}\" value=\"{$value}\">", $html);
        }
    }

    public function testCanOptThePlayerOut(): void
    {
        $result = $this->handle(['account_id' => '5005', 'confirm_delete' => '1', 'opt_out' => '1']);

        $this->assertStringContainsString("The player is opted out and won't be added again.", (string) $result->getSuccessMessage());
        $this->assertSame(0, $this->countPlayers());
        $this->assertSame(5005, $this->fixture->fetchValue('SELECT account_id FROM player_opt_out'));
    }

    public function testSaysSoWhenThePlayerCouldNotBeDeleted(): void
    {
        $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $connection->interruptBefore('DELETE FROM player', static fn () => throw new PDOException('A secret'));

        $result = $this->handle(['account_id' => '5005', 'confirm_delete' => '1'], database: $connection);

        $this->assertSame('<p>Failed to delete player data. Please try again.</p>', $result->getErrorMessage());
        $this->assertSame(1, $this->countPlayers());
    }

    /**
     * @param array<string, string> $fields
     */
    private function handle(array $fields, string $method = 'POST', ?PDO $database = null): DeletePlayerRequestResult
    {
        return new DeletePlayerRequestHandler(new DeletePlayerService($database ?? $this->database))
            ->handleRequest(new AdminRequest($method, $fields));
    }

    private function countPlayers(): int
    {
        return (int) $this->fixture->fetchValue('SELECT COUNT(*) FROM player');
    }
}
