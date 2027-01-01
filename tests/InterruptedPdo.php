<?php

declare(strict_types=1);

/**
 * Lets something else happen right before a statement, as if it came from another connection.
 */
final class InterruptedPdo extends PDO
{
    private string $statement = '';

    private int $number = 0;

    private ?Closure $interruption = null;

    /**
     * @param string $statement a part of its text
     * @param Closure(): mixed $interruption
     * @param int $number which one of the statements with that text, counted from 1
     */
    public function interruptBefore(string $statement, Closure $interruption, int $number = 1): void
    {
        $this->statement = $statement;
        $this->interruption = $interruption;
        $this->number = $number;
    }

    /**
     * @param array<int, mixed> $options
     */
    #[\Override]
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->interruptIfNext($query);

        return parent::prepare($query, $options);
    }

    #[\Override]
    public function exec(string $statement): int|false
    {
        $this->interruptIfNext($statement);

        return parent::exec($statement);
    }

    private function interruptIfNext(string $statement): void
    {
        $interruption = $this->interruption;

        if ($interruption !== null && str_contains($statement, $this->statement) && --$this->number === 0) {
            $this->interruption = null;
            $interruption();
        }
    }
}
