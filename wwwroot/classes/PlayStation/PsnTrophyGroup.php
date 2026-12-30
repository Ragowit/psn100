<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

/**
 * A group of trophies: the game itself, or one of its expansions.
 */
final readonly class PsnTrophyGroup
{
    /**
     * @param string $id "default", or the number of an expansion, e.g. "001"
     * @param list<PsnTrophy> $trophies
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $detail,
        public string $iconUrl,
        public array $trophies,
    ) {
    }

    /**
     * @param list<PsnTrophy> $trophies
     */
    #[\NoDiscard]
    public static function fromPayload(PsnPayload $group, array $trophies): self
    {
        return new self(
            $group->requiredString('trophyGroupId'),
            $group->string('trophyGroupName'),
            $group->string('trophyGroupDetail'),
            $group->string('trophyGroupIconUrl'),
            $trophies,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $trophies = [];
        foreach ($this->trophies as $trophy) {
            $trophies[$trophy->id] = $trophy->toArray();
        }
        ksort($trophies);

        return [...get_object_vars($this), 'trophies' => $trophies];
    }
}
