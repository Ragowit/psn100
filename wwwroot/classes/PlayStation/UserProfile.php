<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

/**
 * A player's public profile.
 */
final readonly class UserProfile
{
    /**
     * @param array<string, string> $avatarUrls Addresses by size, see AvatarSize.
     */
    public function __construct(
        private string $accountId,
        private string $onlineId,
        private string $aboutMe = '',
        private bool $hasPlus = false,
        private array $avatarUrls = [],
    ) {
    }

    #[\NoDiscard]
    public static function fromPayload(string $accountId, PsnPayload $profile): self
    {
        $avatarUrls = [];
        foreach ($profile->objects('avatars') as $avatar) {
            $avatarUrls[$avatar->string('size')] = $avatar->string('url');
        }

        return new self(
            $accountId,
            $profile->requiredString('onlineId'),
            // An opt-out is written here, so a missing text must not be taken for an empty one.
            $profile->requiredText('aboutMe'),
            $profile->requiredBool('isPlus'),
            $avatarUrls,
        );
    }

    public function accountId(): string
    {
        return $this->accountId;
    }

    public function onlineId(): string
    {
        return $this->onlineId;
    }

    public function aboutMe(): string
    {
        return $this->aboutMe;
    }

    public function hasPlus(): bool
    {
        return $this->hasPlus;
    }

    /**
     * @return array<string, string>
     */
    public function avatarUrls(): array
    {
        return $this->avatarUrls;
    }
}
