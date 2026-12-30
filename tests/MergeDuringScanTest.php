<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanStaleGameDeletionService;
use PSN100\Cron\PlayerScanTrophyProgressSynchronizer;
use PSN100\Merge\GameCopier;
use PSN100\Merge\GameMerger;
use PSN100\Merge\MergeMethod;
use PSN100\PlayStation\UserTrophy;
use PSN100\Psn100Logger;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MergeTestCase.php';

/**
 * Something happens to a merged game while a player of one of its versions is scanned. Every test tries that right before
 * each statement of the scan, and expects the same result as when one had waited for the other.
 */
final class MergeDuringScanTest extends MergeTestCase
{
    private const string PLAYER = '7';
    private const string OTHER_PLAYER = '8';

    private const array BOAT = ['name' => 'Boat', 'type' => 'bronze'];
    private const array CAR = ['name' => 'Car', 'type' => 'silver'];
    private const array SHIP = ['name' => 'Ship', 'type' => 'gold'];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->database->exec('SET SESSION innodb_lock_wait_timeout = 1');
    }

    public function testTheVersionIsMerged(): void
    {
        $this->assertResultAtEveryMoment(
            [[1], [0, 1, 0, 0, 66], [1, 0, 0, 0, 33]],
            function (string $version, string $merged): void {
                $this->addGame($version, ['default' => [self::BOAT, self::CAR]]);
                $this->addGame($merged, ['default' => [self::BOAT, self::CAR]]);
                $this->scan($this->database, $version, self::OTHER_PLAYER, [0]);
            },
            fn (PDO $database, string $version) => $this->scan($database, $version, self::PLAYER, [1]),
            fn (int $version, int $merged, Closure $sleeper): array
                => new GameMerger($this->database, $sleeper)->merge($version, $merged, MergeMethod::Order)
        );
    }

    public function testATrophyThatWasMergedWithTheWrongOneIsMoved(): void
    {
        $this->assertResultAtEveryMoment(
            [[1], [0, 1, 0, 0, 66], [1, 0, 0, 0, 33]],
            function (string $version, string $merged): void {
                $this->addGame($version, ['default' => [self::CAR, self::BOAT]]);
                $this->addGame($merged, ['default' => [self::BOAT, self::CAR]]);
                new GameMerger($this->database)->merge($this->gameId($version), $this->gameId($merged), MergeMethod::Order);
                $this->scan($this->database, $version, self::OTHER_PLAYER, [1]);
            },
            fn (PDO $database, string $version) => $this->scan($database, $version, self::PLAYER, [0]),
            fn (int $version, int $merged, Closure $sleeper): array
                => new GameMerger($this->database, $sleeper)->merge($version, $merged, MergeMethod::Name)
        );
    }

    public function testANewTrophyIsCopied(): void
    {
        $this->assertResultAtEveryMoment(
            [[1, 2], [0, 1, 1, 0, 88], [1, 0, 0, 0, 11]],
            function (string $version, string $merged): void {
                $this->addGame($version, ['default' => [self::BOAT, self::CAR, self::SHIP]]);
                $this->addGame($merged, ['default' => [self::BOAT, self::CAR]]);
                new GameMerger($this->database)->merge($this->gameId($version), $this->gameId($merged), MergeMethod::Order);
                $this->scan($this->database, $version, self::OTHER_PLAYER, [0]);
            },
            fn (PDO $database, string $version) => $this->scan($database, $version, self::PLAYER, [1, 2]),
            fn (int $version, int $merged, Closure $sleeper): object
                => new GameCopier($this->database, $sleeper)->copy($version, $merged)
        );
    }

    public function testATrophyIsMovedInAVersionThatThePlayerHasDeleted(): void
    {
        $this->assertResultAtEveryMoment(
            [[0], [1, 0, 0, 0, 33], [0, 1, 0, 0, 66]],
            function (string $version, string $merged): void {
                $otherVersion = str_replace('_00', '_01', $version);
                $this->addGame($version, ['default' => [self::CAR, self::BOAT]]);
                $this->addGame($otherVersion, ['default' => [self::BOAT, self::CAR]]);
                $this->addGame($merged, ['default' => [self::BOAT, self::CAR]]);

                foreach ([$version, $otherVersion] as $child) {
                    new GameMerger($this->database)->merge($this->gameId($child), $this->gameId($merged), MergeMethod::Order);
                }

                $this->scan($this->database, $version, self::PLAYER, [0, 1]);
                $this->scan($this->database, $otherVersion, self::PLAYER, [0]);
                $this->scan($this->database, $version, self::OTHER_PLAYER, [0]);
            },
            static fn (PDO $database, string $version)
                => new PlayerScanStaleGameDeletionService($database)->deleteGames(self::PLAYER, [$version]),
            fn (int $version, int $merged, Closure $sleeper): array
                => new GameMerger($this->database, $sleeper)->merge($version, $merged, MergeMethod::Name)
        );
    }

    /**
     * @param array{list<int>, list<int>, list<int>} $expected in the merged game: the trophies of the player who is
     *     scanned, their totals, and the totals of the other player
     * @param Closure(string, string): mixed $prepare receives the ids that the version and the merged game shall have
     * @param Closure(PDO, string): mixed $scan receives the id of the version
     * @param Closure(int, int, Closure(int): mixed): mixed $merge
     */
    private function assertResultAtEveryMoment(array $expected, Closure $prepare, Closure $scan, Closure $merge): void
    {
        $number = 0;
        $isHeldOff = false;

        do {
            $number++;
            $version = sprintf('NPWR%05d_00', $number);
            $merged = sprintf('MERGE_%06d', $number);
            $prepare($version, $merged);
            $isInterrupted = false;
            $isDone = false;
            $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
            $interruption = function () use (
                $version,
                $merged,
                $merge,
                $connection,
                &$isInterrupted,
                &$isDone,
                &$isHeldOff
            ): void {
                $isInterrupted = true;
                $isHeldOff = $isHeldOff && $connection->inTransaction();

                if ($isHeldOff) {
                    // It would only have to wait again, for the same transaction.
                    return;
                }

                try {
                    $merge(
                        $this->gameId($version),
                        $this->gameId($merged),
                        static function () use (&$isHeldOff): never {
                            $isHeldOff = true;

                            throw new RuntimeException('The scan is in the way.');
                        }
                    );
                    $isDone = true;
                } catch (RuntimeException $exception) {
                    if (!$isHeldOff) {
                        throw $exception;
                    }
                }
            };
            $connection->interruptBefore('', $interruption, $number);

            $scan($connection, $version);

            if (!$isDone) {
                $merge($this->gameId($version), $this->gameId($merged), sleep(...));
            }

            $this->assertSame(
                $expected,
                [
                    array_keys($this->fixture->fetchTrophies($merged, self::PLAYER)),
                    array_slice($this->fixture->fetchTitlePlayer($merged, self::PLAYER) ?? [], 0, 5),
                    array_slice($this->fixture->fetchTitlePlayer($merged, self::OTHER_PLAYER) ?? [], 0, 5),
                ],
                "Right before statement {$number} of the scan."
            );
        } while ($isInterrupted);

        // Nothing was left to interrupt in the last round.
        $this->assertTrue($number > 9, "The scan only had {$number} statements.");
    }

    /**
     * @param list<int> $earned order ids
     */
    private function scan(PDO $database, string $npCommunicationId, string $accountId, array $earned): void
    {
        $date = '2024-01-01 00:00:00';
        new PlayerScanTrophyProgressSynchronizer($database, new Psn100Logger($database), sleep(...))->saveTrophies(
            $npCommunicationId,
            $accountId,
            array_map(static fn (int $orderId): UserTrophy => new UserTrophy($orderId, true, '', $date), $earned),
            $date
        );
    }
}
