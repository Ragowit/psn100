<?php

declare(strict_types=1);

/**
 * Lets something else happen right before a statement, as if it came from another connection.
 */
final class InterruptedPdo extends PDO
{
    private string $statement = '';

    private ?Closure $interruption = null;

    /**
     * @param Closure(): mixed $interruption
     */
    public function interruptBefore(string $statement, Closure $interruption): void
    {
        $this->statement = $statement;
        $this->interruption = $interruption;
    }

    /**
     * @param array<int, mixed> $options
     */
    #[\Override]
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $interruption = $this->interruption;

        if ($interruption !== null && str_contains($query, $this->statement)) {
            $this->interruption = null;
            $interruption();
        }

        return parent::prepare($query, $options);
    }
}
