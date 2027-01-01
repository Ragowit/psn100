<?php

declare(strict_types=1);

use PSN100\PlayerStatus;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageForm.php';
require_once __DIR__ . '/PageProcess.php';

final class AdminCheaterPageTest extends MysqlTestCase
{
    public function testFlagsThePlayerWhoseNameIsSent(): void
    {
        $this->fixture->execute("INSERT INTO admin_user (username, password_hash) VALUES ('admin', '')");
        $this->fixture->addPlayer('1001', ['online_id' => 'Hunter']);
        $html = PageProcess::open('admin/cheater.php', ['player' => 'Hunter'], true);

        $this->assertFalse(str_contains($html, 'role="alert"'));
        $this->assertSame(PlayerStatus::NORMAL->value, $this->fetchStatus());

        $fields = PageForm::read($html, '[name=player]');
        $answers = [
            '<b>Nobody</b>' => '<div class="alert alert-danger" role="alert">Player not found.</div>',
            ' Hunter ' => '<div class="alert alert-success" role="alert">Player Hunter is now tagged as a cheater.</div>',
        ];

        foreach ($answers as $player => $answer) {
            $html = PageProcess::send('admin/cheater.php', ['player' => $player] + $fields);
            $this->assertStringContainsString($answer, $html);
        }

        $this->assertSame(PlayerStatus::FLAGGED->value, $this->fetchStatus());
    }

    private function fetchStatus(): int
    {
        return (int) $this->fixture->fetchValue('SELECT status FROM player WHERE account_id = 1001');
    }
}
