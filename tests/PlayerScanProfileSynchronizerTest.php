<?php

declare(strict_types=1);

use PSN100\PlayerStatus;
use PSN100\PlayStation\PsnHttpResponse;

require_once __DIR__ . '/ScanTestCase.php';

final class PlayerScanProfileSynchronizerTest extends ScanTestCase
{
    public function testTheProfileIsUpdatedOnEveryScan(): void
    {
        $player = $this->addPlayerWithGame();
        $this->scanAndForget();
        $player->aboutMe = 'I trade.';
        $player->hasPlus = true;
        $avatar = $this->player('avatar_url');
        $player->avatarUrl = 'https://image.example/another.png';

        $this->scan();

        $this->assertSame(['I trade.', 1], $this->player('about_me, plus'));
        $this->assertFalse($avatar === $this->player('avatar_url'));
        $this->assertSame([$player->avatarUrl], $this->pictureServer->takeUrls());
    }

    public function testAPlayerWithANewNameKeepsTheirRow(): void
    {
        $player = $this->addPlayerWithGame();
        $this->scanAndForget();
        $player->onlineId = 'Collector';
        $duringTheScan = [];
        $this->sony->answer('1 list 7', function () use (&$duringTheScan): null {
            $duringTheScan = [$this->queue(), $this->worker()];

            return null;
        });

        $this->scan();

        // Those who wait for the scan look for the new name in both places.
        $this->assertSame([['Collector'], ['Collector', 'Fetching game list for Collector.']], $duringTheScan);
        $this->assertSame([[], [['Collector']]], [$this->queue(), $this->rows('SELECT online_id FROM player')]);
    }

    public function testAPlayerWhoIsQueuedUnderBothNamesIsScannedOnce(): void
    {
        $player = $this->addPlayerWithGame();
        $this->scanAndForget();
        $player->onlineId = 'Zoe';
        $this->enqueue('Zoe');

        $this->scan();

        $this->assertSame([[], [], []], [$this->queue(), $this->takeWaits(), $this->log()]);
        $this->assertSame(['Zoe'], $this->player('online_id'));
    }

    public function testTheNewNameCanBeWithAnotherWorker(): void
    {
        $player = $this->addPlayerWithGame();
        $this->scanAndForget();
        $player->onlineId = 'Collector';
        $this->database->exec("UPDATE setting SET scanning = 'Collector' WHERE id = 2");

        $this->scan();

        $this->assertSame([5], $this->takeWaits());
        $this->assertSame(
            ['Hunter', 'Another worker is already scanning Collector. Waiting 5 seconds before retrying.'],
            $this->worker()
        );
        $this->assertSame([['Collector'], ['Hunter']], [$this->queue(), $this->player('online_id')]);

        $this->database->exec("UPDATE setting SET scanning = '2' WHERE id = 2");
        $this->job->scanNextPlayer();

        $this->assertSame([[], ['Collector']], [$this->queue(), $this->player('online_id')]);
    }

    public function testTheNameCanBeQueuedInAnyCase(): void
    {
        $this->addPlayerWithGame();

        foreach (['HUNTER', 'hunter'] as $name) {
            $this->scan($name);

            $this->assertSame([[], ['Hunter']], [$this->queue(), $this->player('online_id')]);
        }
    }

    public function testTheCountryIsOnlyAskedForUntilItIsKnown(): void
    {
        $this->addPlayerWithGame();
        // The first request finds the account.
        $this->sony->answer('1 name Hunter', null, new PsnHttpResponse(403, [], '{}'));
        $this->scanAndForget();
        $this->assertSame(['zz'], $this->player('country'));

        $this->scanAndForget();
        $this->assertSame(['se'], $this->player('country'));

        $this->scan();
        $this->assertSame(['1 profile 7', '1 summary 7', '1 list 7'], $this->sony->takeRequests());
        $this->assertSame(['se'], $this->player('country'));
    }

    public function testAPlayerWhoWasFlaggedByAnAdminAndComesBackIsFlaggedAgain(): void
    {
        $this->addPlayerWithGame();
        $this->fixture->execute(
            'INSERT INTO player_cheat_manual_flag (account_id) VALUES (?)',
            [self::ACCOUNT_ID]
        );

        $this->scan();

        $this->assertSame([PlayerStatus::FLAGGED->value], $this->player('status'));
        $this->assertSame([], $this->queue());
    }
}
