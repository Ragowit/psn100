<?php

declare(strict_types=1);

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

/**
 * Games with versions to merge, clone and copy.
 */
abstract class MergeTestCase extends MysqlTestCase
{
    protected const string PS4 = 'NPWR00004_00';
    protected const string PS5 = 'NPWR00005_00';
    protected const string MERGED = 'MERGE_000001';
    protected const string OTHER_MERGED = 'MERGE_000002';

    protected MysqlTrophyFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = new MysqlTrophyFixture($this->database);
    }

    /**
     * @param array<string, list<string|array<string, int|string>>> $groups the trophies by group id: their names, or
     *     their columns
     * @param array<string, string> $columns of the title
     */
    protected function addGame(string $npCommunicationId, array $groups, array $columns = []): int
    {
        $this->fixture->addTitle($npCommunicationId, array_map(static fn (): array => [], $groups));
        $this->change('trophy_title', ['name' => 'Racer', ...$columns], ['np_communication_id' => $npCommunicationId]);
        $orderId = 0;

        foreach ($groups as $groupId => $trophies) {
            foreach ($trophies as $trophy) {
                $trophy = is_array($trophy) ? $trophy : ['name' => $trophy];
                $type = $trophy['type'] ?? ($trophy['name'] === 'Platinum' ? 'platinum' : 'bronze');
                $status = $trophy['status'] ?? 0;
                unset($trophy['status']);
                $this->fixture->addTrophy($npCommunicationId, (string) $groupId, $orderId, $type);
                $this->change('trophy', ['detail' => 'About ' . $trophy['name'], ...$trophy], [
                    'np_communication_id' => $npCommunicationId,
                    'order_id' => $orderId,
                ]);

                if ($status === 1) {
                    $this->fixture->setUnobtainable($npCommunicationId, $orderId);
                }

                $orderId++;
            }
        }

        new PSN100\TrophyCalculator($this->database)->recalculateTitle($npCommunicationId);

        return $this->gameId($npCommunicationId);
    }

    /**
     * Gives a player trophies in a version of a game, as after a scan.
     *
     * @param array<int, string|null> $earnedDates by order id
     */
    protected function play(string $npCommunicationId, string $accountId, array $earnedDates, string $lastPlayed): void
    {
        $this->fixture->earn($npCommunicationId, $accountId, $earnedDates);
        new PSN100\TrophyCalculator($this->database)->recalculateScannedTitle(
            $npCommunicationId,
            $accountId,
            $lastPlayed
        );
    }

    /**
     * @param array<string, int|string|null> $columns
     * @param array<string, int|string> $key
     */
    protected function change(string $table, array $columns, array $key): void
    {
        $assignments = static fn (array $row, string $separator): string => implode(
            $separator,
            array_map(static fn (string $column): string => "{$column} = ?", array_keys($row))
        );
        $this->fixture->execute(
            "UPDATE {$table} SET {$assignments($columns, ', ')} WHERE {$assignments($key, ' AND ')}",
            [...array_values($columns), ...array_values($key)]
        );
    }

    protected function gameId(string $npCommunicationId): int
    {
        return (int) $this->fixture->fetchValue(
            'SELECT id FROM trophy_title WHERE np_communication_id = ?',
            [$npCommunicationId]
        );
    }

    /**
     * @return array<int, int> the parent's order ids by the child's
     */
    protected function connections(string $child): array
    {
        return $this->fixture->execute(
            'SELECT child_order_id, parent_order_id FROM trophy_merge WHERE child_np_communication_id = ? ORDER BY 1',
            [$child]
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * @return array<int, string> group ids and names by order id
     */
    protected function trophies(string $npCommunicationId): array
    {
        return $this->fixture->execute(
            "SELECT order_id, CONCAT(group_id, ' ', name) FROM trophy WHERE np_communication_id = ? ORDER BY 1",
            [$npCommunicationId]
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * @return array{int, string|null} status and parent
     */
    protected function mergeStatus(string $npCommunicationId): array
    {
        return $this->fixture->execute(
            'SELECT status, parent_np_communication_id FROM trophy_title_meta WHERE np_communication_id = ?',
            [$npCommunicationId]
        )->fetch(PDO::FETCH_NUM);
    }

    /**
     * @return list<list<int|string|null>>
     */
    protected function changelog(): array
    {
        return $this->fixture->execute('SELECT change_type, param_1, param_2 FROM psn100_change ORDER BY id')
            ->fetchAll(PDO::FETCH_NUM);
    }

    /**
     * @param \Closure(): mixed $work
     */
    protected function assertRefused(string $message, \Closure $work): void
    {
        try {
            $work();
        } catch (PSN100\Merge\MergeException $exception) {
            $this->assertSame($message, $exception->getMessage());

            return;
        }

        $this->fail('Expected a refusal: ' . $message);
    }

    /**
     * What another connection does in the way of a merge, until the merge has given up for the first time.
     *
     * @param \Closure(PDO): mixed $work
     * @return \Closure(int): void what the merge calls when it waits
     */
    protected function standInTheWay(\Closure $work): \Closure
    {
        $this->database->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $other = MysqlTestDatabase::openSecondConnection();
        $other->beginTransaction();
        $work($other);

        return static function (int $seconds) use ($other): void {
            $other->rollBack();
        };
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->database->exec('SET SESSION innodb_lock_wait_timeout = DEFAULT');
    }
}
