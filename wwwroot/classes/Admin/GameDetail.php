<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\CommaSeparatedValues;
use PSN100\GameAvailabilityStatus;
use PSN100\Platform;
use PSN100\TrophyTitleNameFormatter;

/**
 * A game on its details page, where the admin can change all of it but the IDs. The texts are what the form says, and
 * GameDetailService tells what is wrong with them.
 */
final readonly class GameDetail
{
    /**
     * @param ?int $mergedGameId the merged game that it is a version of
     */
    public function __construct(
        public int $id,
        public string $npCommunicationId,
        public ?int $mergedGameId,
        public string $name,
        public string $iconUrl,
        public string $platform,
        public string $setVersion,
        public string $region,
        public string $psnprofilesId,
        public string $obsoleteIds,
        public string $message,
        public GameAvailabilityStatus $status,
    ) {
    }

    /**
     * The same game with what the admin has changed in the form.
     */
    #[\NoDiscard]
    public function withForm(AdminRequest $form): self
    {
        $platforms = $form->getPostValue('platform');

        return clone($this, [
            'name' => TrophyTitleNameFormatter::toSingleLine($form->getPostString('name')),
            'iconUrl' => $form->getPostString('icon_url'),
            'platform' => implode(',', array_intersect(
                Platform::labelOrder(),
                is_array($platforms) ? $platforms : []
            )),
            'setVersion' => $form->getPostString('set_version'),
            'region' => strtoupper($form->getPostString('region')),
            'psnprofilesId' => $form->getPostString('psnprofiles_id'),
            'obsoleteIds' => implode(',', array_unique(
                CommaSeparatedValues::parseTrimmed($form->getPostString('obsolete_ids'))
            )),
            'message' => $form->getPostString('message'),
            'status' => GameAvailabilityStatus::tryFrom($form->getPostInt('status') ?? -1) ?? $this->status,
        ]);
    }

    /**
     * Tells whether the admin can choose a status. A version of a merged game is merged, and no other game is:
     * otherwise its players would have its trophies twice, or nobody would find it.
     */
    public function canHave(GameAvailabilityStatus $status): bool
    {
        return $status === $this->status
            || ($status === GameAvailabilityStatus::MERGED) === ($this->mergedGameId !== null);
    }
}
