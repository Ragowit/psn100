<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

/**
 * A player found by a search. Only the search tells which country a player belongs to.
 */
final readonly class PlayerSearchResult
{
    public function __construct(
        public string $accountId,
        public string $onlineId,
        public string $country,
    ) {
    }

    #[\NoDiscard]
    public static function fromPayload(PsnPayload $result): self
    {
        $player = $result->requiredObject('socialMetadata');

        return new self(
            $player->requiredString('accountId'),
            $player->requiredString('onlineId'),
            $player->string('country'),
        );
    }
}
