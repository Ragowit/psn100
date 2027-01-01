<?php

declare(strict_types=1);

namespace PSN100\Queue;

use PSN100\Player;
use PSN100\PlayerNotices;
use PSN100\RouteName;
use PSN100\ScanProgress;

/**
 * What the front page tells a visitor who wants a player scanned. Its script puts the parts of the message after each
 * other, and asks again in a moment as long as there is more to come.
 */
final readonly class QueueReply implements \JsonSerializable
{
    /**
     * @param list<array<string, int|string>> $messageParts
     */
    private function __construct(
        private array $messageParts,
        private bool $shouldPoll = false,
        public int $httpStatus = 200,
    ) {
    }

    #[\NoDiscard]
    public static function message(string $text, int $httpStatus = 200): self
    {
        return new self([self::text($text)], httpStatus: $httpStatus);
    }

    #[\NoDiscard]
    public static function flagged(Player $player): self
    {
        $disputeUrl = PlayerNotices::getDisputeUrl($player->onlineId, (string) $player->accountId);

        return new self([
            self::text("Player '"),
            self::player($player->onlineId),
            self::text("' is tagged as a cheater and won't be scanned. "),
            self::link($disputeUrl, 'Dispute'),
            self::text('?'),
        ]);
    }

    #[\NoDiscard]
    public static function waiting(string $onlineId, int $position): self
    {
        return new self([
            self::player($onlineId),
            self::text(sprintf(' is in the update queue, currently in position %d.', $position)),
        ], shouldPoll: true);
    }

    #[\NoDiscard]
    public static function scanning(string $onlineId, ScanProgress $progress): self
    {
        $activity = $progress->isGame()
            ? [
                self::text(' is currently being scanned. Working on '),
                ['type' => 'emphasis', 'value' => $progress->text],
                self::text(sprintf(' (%d/%d).', $progress->current, $progress->total)),
                ['type' => 'progress', 'percentage' => (int) round($progress->getPercentage())],
            ]
            : [self::text(rtrim(' is currently being scanned. ' . $progress->text))];

        return new self([self::player($onlineId), ...$activity], shouldPoll: true);
    }

    #[\NoDiscard]
    public static function updated(Player $player): self
    {
        return new self([self::player($player->onlineId), self::text(' has been updated!')]);
    }

    #[\NoDiscard]
    public static function notFound(string $onlineId): self
    {
        return new self([
            self::player($onlineId),
            self::text(' was not found or has opted out. Please check the spelling and try again.'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return ['messageParts' => $this->messageParts, 'shouldPoll' => $this->shouldPoll];
    }

    /**
     * @return array<string, string>
     */
    private static function text(string $value): array
    {
        return ['type' => 'text', 'value' => $value];
    }

    /**
     * @return array<string, string>
     */
    private static function link(string $href, string $label): array
    {
        return ['type' => 'link', 'href' => $href, 'label' => $label];
    }

    /**
     * @return array<string, string>
     */
    private static function player(string $onlineId): array
    {
        return self::link(RouteName::Player->getPath($onlineId), $onlineId);
    }
}
