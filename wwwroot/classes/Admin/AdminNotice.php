<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDOException;
use PSN100\Html;
use RuntimeException;
use Throwable;

/**
 * What an admin page says when it has done something, or why it couldn't.
 */
final readonly class AdminNotice
{
    /**
     * @param list<string> $details
     */
    private function __construct(public string $text, public array $details, public bool $isError)
    {
    }

    /**
     * @param list<string> $details a list below the text, such as the players that it was done for
     */
    #[\NoDiscard]
    public static function success(string $text, array $details = []): self
    {
        return new self($text, $details, false);
    }

    /**
     * Says why something couldn't be done. Only a RuntimeException is written for the admin. What the others say is in
     * the error log.
     */
    #[\NoDiscard]
    public static function error(Throwable $exception): self
    {
        // The errors of the database are RuntimeExceptions too.
        if ($exception instanceof RuntimeException && !$exception instanceof PDOException) {
            return new self($exception->getMessage(), [], true);
        }

        error_log((string) $exception);

        return new self('Something went wrong. The details are in the PHP error log.', [], true);
    }

    /**
     * @param \Closure(): self $task throws a RuntimeException with what the admin has to know when it can't be done
     */
    #[\NoDiscard]
    public static function of(\Closure $task): self
    {
        try {
            return $task();
        } catch (Throwable $exception) {
            return self::error($exception);
        }
    }

    #[\NoDiscard]
    public function render(): string
    {
        $items = array_map(
            static fn (string $detail): string => '<li>' . Html::escape($detail) . '</li>',
            $this->details
        );

        return sprintf(
            '<div class="alert alert-%s" role="alert">%s%s</div>',
            $this->isError ? 'danger' : 'success',
            Html::escape($this->text),
            $items === [] ? '' : '<ul class="mb-0">' . implode('', $items) . '</ul>'
        );
    }
}
