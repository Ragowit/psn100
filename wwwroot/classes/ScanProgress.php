<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\PlayStation\UserTrophyTitle;

/**
 * What a worker is doing with the player that it scans: one game out of those that it goes through, or something else
 * that the text tells. The worker keeps it as JSON in its row.
 */
final readonly class ScanProgress
{
    private function __construct(
        public string $text,
        public ?string $npCommunicationId = null,
        public int $current = 0,
        public int $total = 0,
    ) {
    }

    #[\NoDiscard]
    public static function message(string $text): self
    {
        return new self($text);
    }

    #[\NoDiscard]
    public static function game(UserTrophyTitle $title, int $current, int $total): self
    {
        return new self($title->name(), $title->npCommunicationId(), $current, $total);
    }

    /**
     * @param string|null $json null when the worker has not told anything yet, which gives an empty text
     */
    #[\NoDiscard]
    public static function fromJson(?string $json): self
    {
        $values = $json === null ? [] : json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return new self(
            $values['title'] ?? '',
            $values['npCommunicationId'] ?? null,
            $values['current'] ?? 0,
            $values['total'] ?? 0,
        );
    }

    #[\NoDiscard]
    public function toJson(): string
    {
        $values = ['title' => $this->text];

        if ($this->isGame()) {
            $values += [
                'npCommunicationId' => $this->npCommunicationId,
                'current' => $this->current,
                'total' => $this->total,
            ];
        }

        return json_encode($values, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    public function isGame(): bool
    {
        return $this->npCommunicationId !== null;
    }

    /**
     * How large a part of the games the worker has come to, this one included.
     */
    public function getPercentage(): float
    {
        return $this->total === 0 ? 0.0 : $this->current / $this->total * 100;
    }
}
