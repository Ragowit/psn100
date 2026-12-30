<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnTitle;

require_once __DIR__ . '/FakePsnHttpTransport.php';

/**
 * A title the way Sony describes it. A test can change the answers before they are read.
 */
final class PsnTitleFixture
{
    /** @var array<string, mixed> Sony's answer about the title and its groups */
    public array $groups;

    /** @var array<string, mixed> Sony's answer about the trophies */
    public array $trophies;

    /**
     * @param array<array-key, list<string>> $types trophy types by group id; the trophy ids run through all groups
     */
    public function __construct(
        public readonly string $npCommunicationId = 'NPWR10000_00',
        array $types = ['default' => ['platinum', 'bronze']],
    ) {
        $this->groups = [
            'trophySetVersion' => '01.00',
            'trophyTitleName' => 'Example Game',
            'trophyTitleDetail' => 'A game for the tests.',
            'trophyTitleIconUrl' => $this->iconUrl('title'),
            'trophyTitlePlatform' => 'PS4',
            'trophyGroups' => [],
        ];
        $this->trophies = ['trophySetVersion' => '01.00', 'hasTrophyGroups' => count($types) > 1, 'trophies' => []];

        foreach ($types as $groupId => $groupTypes) {
            $this->addGroup((string) $groupId, $groupTypes);
        }
    }

    /**
     * @param list<string> $types
     */
    public function addGroup(string $id, array $types): void
    {
        $this->groups['trophyGroups'][] = [
            'trophyGroupId' => $id,
            'trophyGroupName' => 'Group ' . $id,
            'trophyGroupIconUrl' => $this->iconUrl('group-' . $id),
        ];

        foreach ($types as $type) {
            $trophyId = count($this->trophies['trophies']);
            $this->trophies['trophies'][] = [
                'trophyId' => $trophyId,
                'trophyHidden' => false,
                'trophyType' => $type,
                'trophyName' => 'Trophy ' . $trophyId,
                'trophyDetail' => 'Do number ' . $trophyId . '.',
                'trophyIconUrl' => $this->iconUrl('trophy-' . $trophyId),
                'trophyGroupId' => $id,
            ];
        }
    }

    public function setVersion(string $version): void
    {
        $this->groups['trophySetVersion'] = $version;
        $this->trophies['trophySetVersion'] = $version;
    }

    public function iconUrl(string $name): string
    {
        return "https://image.api.playstation.com/trophy/np/{$this->npCommunicationId}_00A1B2C3/{$name}.PNG";
    }

    public function read(): PsnTitle
    {
        return PsnTitle::fromAnswers($this->npCommunicationId, $this->groups, $this->trophies);
    }

    /**
     * @return list<PsnHttpResponse>
     */
    public function responses(): array
    {
        return [FakePsnHttpTransport::json($this->groups), FakePsnHttpTransport::json($this->trophies)];
    }

    /**
     * A client that gets one title after the other, or whatever else is given, in order.
     */
    public static function client(self|\PSN100\PlayStation\PsnConnectionException|PsnHttpResponse ...$answers): PsnClient
    {
        $queue = [];
        foreach ($answers as $answer) {
            array_push($queue, ...($answer instanceof self ? $answer->responses() : [$answer]));
        }

        return new PsnClient('token', new FakePsnHttpTransport($queue), static function (int $seconds): void {
        });
    }
}
