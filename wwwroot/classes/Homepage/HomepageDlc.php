<?php

declare(strict_types=1);

namespace PSN100\Homepage;

use HistoryIconType;
use Uri;
use Utility;

require_once __DIR__ . '/../HistoryIconType.php';

final readonly class HomepageDlc extends HomepageTitle
{
    private function __construct(
        int $id,
        string $gameName,
        private string $groupId,
        private string $groupName,
        string $iconUrl,
        string $platform,
        private int $gold,
        private int $silver,
        private int $bronze,
    ) {
        parent::__construct($id, $gameName, $iconUrl, $platform, HistoryIconType::Group);
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromArray(array $row): self
    {
        return new self(
            (int) ($row['id'] ?? 0),
            (string) ($row['game_name'] ?? ''),
            (string) ($row['group_id'] ?? ''),
            (string) ($row['group_name'] ?? ''),
            (string) ($row['icon_url'] ?? ''),
            (string) ($row['platform'] ?? ''),
            (int) ($row['gold'] ?? 0),
            (int) ($row['silver'] ?? 0),
            (int) ($row['bronze'] ?? 0)
        );
    }

    public function getGroupName(): string
    {
        return $this->groupName;
    }

    public function getGroupId(): string
    {
        return $this->groupId;
    }

    public function getGold(): int
    {
        return $this->gold;
    }

    public function getSilver(): int
    {
        return $this->silver;
    }

    public function getBronze(): int
    {
        return $this->bronze;
    }

    #[\Override]
    public function getRelativeUrl(Utility $utility): string
    {
        $path = parent::getRelativeUrl($utility);

        return Uri\Rfc3986\Uri::parse($path)
            ?->withFragment($this->groupId)
            ->toRawString()
            ?? $path . '#' . $this->groupId;
    }
}
