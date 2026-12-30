<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use PSN100\TrophyType;

/**
 * A trophy of a title, as everybody sees it. UserTrophy has a player's progress on it.
 */
final readonly class PsnTrophy
{
    public function __construct(
        /** Unique within the title. */
        public int $id,
        public bool $hidden,
        public TrophyType $type,
        public string $name,
        public string $detail,
        public string $iconUrl,
        /** What the progress has to reach. Null for a trophy without a counter. */
        public ?int $progressTarget = null,
        public ?string $rewardName = null,
        public ?string $rewardImageUrl = null,
    ) {
    }

    #[\NoDiscard]
    public static function fromPayload(PsnPayload $trophy): self
    {
        $type = $trophy->requiredString('trophyType');

        return new self(
            $trophy->requiredInt('trophyId'),
            $trophy->bool('trophyHidden'),
            TrophyType::tryFrom($type) ?? throw new PsnInvalidResponseException(sprintf(
                'PlayStation API response has a trophy of the unknown type "%s".',
                $type,
            )),
            $trophy->string('trophyName'),
            $trophy->string('trophyDetail'),
            $trophy->string('trophyIconUrl'),
            $trophy->nullableInt('trophyProgressTargetValue'),
            $trophy->nullableString('trophyRewardName'),
            $trophy->nullableString('trophyRewardImageUrl'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
