<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use PSN100\CommaSeparatedValues;
use PSN100\Platform;

/**
 * A title with its groups and trophies, put together from Sony's two answers about it.
 */
final readonly class PsnTitle
{
    /** Sony's label for PC. */
    private const string PC_LABEL = 'PSPC';

    /**
     * @param non-empty-list<string> $platforms labels of Platform
     * @param non-empty-list<PsnTrophyGroup> $groups
     */
    public function __construct(
        public string $npCommunicationId,
        public string $name,
        /** Empty for PS5 titles, which have none. */
        public string $detail,
        public string $iconUrl,
        public string $setVersion,
        public array $platforms,
        public array $groups,
        /**
         * False when the answers are of different age. A group that has no trophies yet, and trophies whose
         * group is not there yet, have been left out.
         */
        public bool $isComplete = true,
    ) {
    }

    /**
     * @param array<array-key, mixed> $groupsAnswer from PsnClient::titleGroups()
     * @param array<array-key, mixed> $trophiesAnswer from PsnClient::titleTrophies()
     * @throws PsnInvalidResponseException When something is missing that every title has.
     */
    #[\NoDiscard]
    public static function fromAnswers(string $npCommunicationId, array $groupsAnswer, array $trophiesAnswer): self
    {
        $title = new PsnPayload($groupsAnswer);
        $trophiesByGroup = [];
        foreach (new PsnPayload($trophiesAnswer)->requiredObjects('trophies') as $trophy) {
            $trophiesByGroup[$trophy->requiredString('trophyGroupId')][] = PsnTrophy::fromPayload($trophy);
        }

        $groups = [];
        $isComplete = true;
        foreach ($title->requiredObjects('trophyGroups') as $group) {
            $groupId = $group->requiredString('trophyGroupId');

            if (isset($trophiesByGroup[$groupId])) {
                $groups[] = PsnTrophyGroup::fromPayload($group, $trophiesByGroup[$groupId]);
            } else {
                $isComplete = false;
            }

            unset($trophiesByGroup[$groupId]);
        }

        if ($groups === []) {
            throw new PsnInvalidResponseException('PlayStation API response has no trophies in any group.');
        }

        return new self(
            $npCommunicationId,
            $title->requiredString('trophyTitleName'),
            $title->string('trophyTitleDetail'),
            $title->requiredString('trophyTitleIconUrl'),
            trim($title->requiredString('trophySetVersion')),
            self::parsePlatforms($title->requiredString('trophyTitlePlatform')),
            $groups,
            $isComplete && $trophiesByGroup === [],
        );
    }

    /**
     * Everything about the title, with the groups and trophies by id. Two workers have got the same title when
     * these arrays are identical.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $groups = [];
        foreach ($this->groups as $group) {
            $groups[$group->id] = $group->toArray();
        }
        ksort($groups, SORT_STRING);

        return [...get_object_vars($this), 'groups' => $groups];
    }

    /**
     * @return non-empty-list<string>
     */
    private static function parsePlatforms(string $platforms): array
    {
        $labels = array_map(
            static fn (string $label): string => $label === self::PC_LABEL ? Platform::Pc->label() : $label,
            CommaSeparatedValues::parseUppercaseTrimmed($platforms),
        );

        if ($labels === []) {
            throw new PsnInvalidResponseException('PlayStation API response has a title without a platform.');
        }

        return $labels;
    }
}
