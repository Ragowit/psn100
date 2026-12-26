<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\DeletePlayerRequestHandler;
use PSN100\Admin\DeletePlayerService;

final class DeletePlayerRequestHandlerTest extends TestCase
{
    private PDO $database;

    private DeletePlayerRequestHandler $handler;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->createTables();

        $service = new DeletePlayerService($this->database);
        $this->handler = new DeletePlayerRequestHandler($service);
    }

    public function testHandleRequestReturnsEmptyResultForGet(): void
    {
        $request = new AdminRequest('GET', []);

        $result = $this->handler->handleRequest($request);

        $this->assertSame(null, $result->getSuccessMessage());
        $this->assertSame(null, $result->getErrorMessage());
        $this->assertSame(null, $result->getConfirmation());
    }

    public function testHandleRequestReturnsErrorWhenNoIdentifiersProvided(): void
    {
        $request = new AdminRequest('POST', [
            'account_id' => '',
            'online_id' => '',
        ]);

        $result = $this->handler->handleRequest($request);

        $this->assertSame('<p>Please provide an account ID or an online ID.</p>', $result->getErrorMessage());
        $this->assertSame(null, $result->getConfirmation());
    }

    public function testHandleRequestReturnsErrorForInvalidAccountId(): void
    {
        $request = new AdminRequest('POST', [
            'account_id' => '12ab',
        ]);

        $result = $this->handler->handleRequest($request);

        $this->assertSame('<p>Please provide a numeric account ID.</p>', $result->getErrorMessage());
        $this->assertSame(null, $result->getConfirmation());
    }

    public function testHandleRequestReturnsErrorWhenOnlineIdNotFound(): void
    {
        $request = new AdminRequest('POST', [
            'account_id' => '',
            'online_id' => 'MissingUser',
        ]);

        $result = $this->handler->handleRequest($request);

        $this->assertSame('<p>No player was found with that online ID.</p>', $result->getErrorMessage());
        $this->assertSame(null, $result->getConfirmation());
    }

    public function testHandleRequestReturnsErrorWhenAccountIdNotFound(): void
    {
        $request = new AdminRequest('POST', [
            'account_id' => '1234',
            'online_id' => '',
        ]);

        $result = $this->handler->handleRequest($request);

        $this->assertSame('<p>No player was found with that account ID.</p>', $result->getErrorMessage());
        $this->assertSame(null, $result->getConfirmation());
    }

    public function testHandleRequestDeletesPlayerByAccountId(): void
    {
        $this->insertPlayerData('5005', 'DeleteById');

        $confirmationRequest = new AdminRequest('POST', [
            'account_id' => '5005',
            'online_id' => '',
        ]);

        $confirmationResult = $this->handler->handleRequest($confirmationRequest);

        $this->assertSame(null, $confirmationResult->getErrorMessage());
        $this->assertSame(null, $confirmationResult->getSuccessMessage());

        $confirmation = $confirmationResult->getConfirmation();
        $this->assertTrue($confirmation !== null);
        $this->assertSame('5005', $confirmation->getAccountId());
        $this->assertSame('DeleteById', $confirmation->getOnlineId());

        $request = new AdminRequest('POST', [
            'account_id' => '5005',
            'online_id' => 'DeleteById',
            'confirm_delete' => '1',
        ]);

        $result = $this->handler->handleRequest($request);

        $this->assertSame(null, $result->getErrorMessage());

        $success = $result->getSuccessMessage();
        $this->assertTrue($success !== null);
        $this->assertStringContainsString('Deleted data for account ID 5005.', $success);
        $this->assertStringContainsString('trophy_earned: 2 rows deleted', $success);
        $this->assertSame(0, (int) $this->database->query("SELECT COUNT(*) FROM player WHERE account_id = '5005'")->fetchColumn());
    }

    public function testHandleRequestDeletesPlayerByOnlineId(): void
    {
        $this->insertPlayerData('6006', 'DeleteByOnline');

        $confirmationRequest = new AdminRequest('POST', [
            'account_id' => '',
            'online_id' => 'DeleteByOnline',
        ]);

        $confirmationResult = $this->handler->handleRequest($confirmationRequest);

        $this->assertSame(null, $confirmationResult->getErrorMessage());
        $this->assertSame(null, $confirmationResult->getSuccessMessage());

        $confirmation = $confirmationResult->getConfirmation();
        $this->assertTrue($confirmation !== null);
        $this->assertSame('6006', $confirmation->getAccountId());
        $this->assertSame('DeleteByOnline', $confirmation->getOnlineId());

        $request = new AdminRequest('POST', [
            'account_id' => '6006',
            'online_id' => 'DeleteByOnline',
            'confirm_delete' => '1',
        ]);

        $result = $this->handler->handleRequest($request);

        $this->assertSame(null, $result->getErrorMessage());

        $success = $result->getSuccessMessage();
        $this->assertTrue($success !== null);
        $this->assertStringContainsString('Deleted data for account ID 6006.', $success);
        $this->assertSame(0, (int) $this->database->query("SELECT COUNT(*) FROM player WHERE account_id = '6006'")->fetchColumn());
    }

    public function testHandleRequestCanOptThePlayerOut(): void
    {
        $this->insertPlayerData('7007', 'OptOutPlayer');

        $result = $this->handler->handleRequest(new AdminRequest('POST', [
            'account_id' => '7007',
            'online_id' => 'OptOutPlayer',
            'confirm_delete' => '1',
            'opt_out' => '1',
        ]));

        $this->assertStringContainsString('opted out', (string) $result->getSuccessMessage());
        $this->assertSame(0, (int) $this->database->query('SELECT COUNT(*) FROM player')->fetchColumn());
        $this->assertSame(
            '7007',
            (string) $this->database->query('SELECT account_id FROM player_opt_out')->fetchColumn()
        );
    }

    private function createTables(): void
    {
        $this->database->exec('CREATE TABLE cheat_rule (id INTEGER PRIMARY KEY, mode TEXT, is_active INTEGER)');
        $this->database->exec('CREATE TABLE player_opt_out (account_id TEXT PRIMARY KEY)');
        $this->database->exec('CREATE TABLE trophy_earned (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_id TEXT NOT NULL
        )');
        $this->database->exec('CREATE TABLE trophy_group_player (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_id TEXT NOT NULL
        )');
        $this->database->exec('CREATE TABLE trophy_title_player (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_id TEXT NOT NULL,
            np_communication_id TEXT,
            rarity_points INTEGER NOT NULL DEFAULT 0,
            in_game_rarity_points INTEGER NOT NULL DEFAULT 0,
            in_game_common INTEGER NOT NULL DEFAULT 0,
            in_game_uncommon INTEGER NOT NULL DEFAULT 0,
            in_game_rare INTEGER NOT NULL DEFAULT 0,
            in_game_epic INTEGER NOT NULL DEFAULT 0,
            in_game_legendary INTEGER NOT NULL DEFAULT 0
        )');
        $this->database->exec('CREATE TABLE player_ranking (
            account_id TEXT PRIMARY KEY,
            ranking INTEGER NOT NULL
        )');
        $this->database->exec('CREATE TABLE player_report (
            report_id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_id TEXT NOT NULL,
            ip_address TEXT NOT NULL,
            explanation TEXT NOT NULL
        )');
        $this->database->exec('CREATE TABLE player_cheat_finding (
            account_id TEXT NOT NULL,
            rule_id INTEGER NOT NULL
        )');
        $this->database->exec('CREATE TABLE player_cheat_manual_flag (
            account_id TEXT PRIMARY KEY
        )');
        $this->database->exec('CREATE TABLE player_queue (
            online_id TEXT PRIMARY KEY,
            ip_address TEXT NOT NULL
        )');
        $this->database->exec('CREATE TABLE player (
            account_id TEXT PRIMARY KEY,
            online_id TEXT
        )');
        $this->database->exec('CREATE TABLE log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            message TEXT
        )');
    }

    private function insertPlayerData(string $accountId, string $onlineId): void
    {
        $this->database->exec(sprintf(
            "INSERT INTO player (account_id, online_id) VALUES ('%s', '%s')",
            $accountId,
            $onlineId
        ));
        $this->database->exec(sprintf(
            "INSERT INTO trophy_group_player (account_id) VALUES ('%s')",
            $accountId
        ));
        $this->database->exec(sprintf(
            "INSERT INTO trophy_title_player (account_id) VALUES ('%s')",
            $accountId
        ));
        $this->database->exec(sprintf(
            "INSERT INTO player_ranking (account_id, ranking) VALUES ('%s', 1)",
            $accountId
        ));
        $this->database->exec(sprintf(
            "INSERT INTO player_report (account_id, ip_address, explanation) VALUES ('%s', '127.0.0.1', 'test')",
            $accountId
        ));
        $this->database->exec(sprintf(
            "INSERT INTO player_cheat_finding (account_id, rule_id) VALUES ('%s', 1)",
            $accountId
        ));
        $this->database->exec(sprintf(
            "INSERT INTO player_cheat_manual_flag (account_id) VALUES ('%s')",
            $accountId
        ));
        $this->database->exec(sprintf(
            "INSERT INTO player_queue (online_id, ip_address) VALUES ('%s', '127.0.0.1')",
            $onlineId
        ));
        $this->database->exec(sprintf(
            "INSERT INTO log (message) VALUES ('Player (%s) deleted')",
            $accountId
        ));
        $this->database->exec(sprintf(
            "INSERT INTO trophy_earned (account_id) VALUES ('%s')",
            $accountId
        ));
        $this->database->exec(sprintf(
            "INSERT INTO trophy_earned (account_id) VALUES ('%s')",
            $accountId
        ));
    }
}
