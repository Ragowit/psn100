<?php

declare(strict_types=1);

require_once __DIR__ . '/PsnTitleFixture.php';

/**
 * A player as Sony knows them. A test changes them the way a player does: they play, hide games, change name.
 */
final class FakeSonyPlayer
{
    public string $aboutMe = '';

    public bool $hasPlus = false;

    public string $avatarUrl;

    /** Whether the trophies are only shown to the player's friends. */
    public bool $isPrivate = false;

    /** The name the account was made with. */
    private readonly string $firstOnlineId;

    /** @var array<string, array{date: string, trophies: array<int, string|int>}> by title id, see play() */
    private array $games = [];

    /** @var array<string, true> by title id */
    private array $hiddenGames = [];

    public function __construct(public readonly string $accountId, public string $onlineId)
    {
        $this->firstOnlineId = $onlineId;
        $this->avatarUrl = "https://image.example/avatar-{$accountId}.png";
    }

    /**
     * @param string $date when the player's trophies in the title last changed
     * @param array<int, string|int> $trophies by trophy id: when it was earned, or how far the player has come
     */
    public function play(PsnTitleFixture $title, string $date, array $trophies): void
    {
        $npCommunicationId = $title->npCommunicationId;
        $this->games[$npCommunicationId] = [
            'date' => $date,
            'trophies' => $trophies + ($this->games[$npCommunicationId]['trophies'] ?? []),
        ];
    }

    /**
     * The trophies in a hidden game are still counted by Sony.
     */
    public function hide(string ...$npCommunicationIds): void
    {
        $this->hiddenGames += array_fill_keys($npCommunicationIds, true);
    }

    public function show(string ...$npCommunicationIds): void
    {
        $this->hiddenGames = array_diff_key($this->hiddenGames, array_flip($npCommunicationIds));
    }

    /**
     * @return array<string, mixed> found by the name, whether it is the first or the present one
     */
    public function describeByName(): array
    {
        return ['profile' => [
            'accountId' => $this->accountId,
            'onlineId' => $this->firstOnlineId,
            'currentOnlineId' => $this->onlineId,
            'npId' => base64_encode($this->firstOnlineId . '@a8.se'),
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        return [
            'onlineId' => $this->onlineId,
            'aboutMe' => $this->aboutMe,
            'isPlus' => $this->hasPlus,
            'avatars' => [['size' => 'xl', 'url' => $this->avatarUrl]],
        ];
    }

    public function hasName(string $onlineId): bool
    {
        return strcasecmp($onlineId, $this->onlineId) === 0 || strcasecmp($onlineId, $this->firstOnlineId) === 0;
    }

    /**
     * @param array<string, PsnTitleFixture> $titles by id
     * @return array<string, mixed>
     */
    public function summarize(array $titles): array
    {
        $earned = ['bronze' => 0, 'silver' => 0, 'gold' => 0, 'platinum' => 0];
        foreach ($this->games as $npCommunicationId => $game) {
            foreach (array_filter($game['trophies'], is_string(...)) as $trophyId => $date) {
                $earned[$titles[$npCommunicationId]->trophies['trophies'][$trophyId]['trophyType']]++;
            }
        }

        return ['trophyLevel' => $this->games === [] ? 0 : 1, 'earnedTrophies' => $earned];
    }

    /**
     * @param array<string, PsnTitleFixture> $titles by id
     * @return list<array<string, mixed>> the last played first
     */
    public function listTitles(array $titles): array
    {
        $entries = [];
        foreach (array_diff_key($this->games, $this->hiddenGames) as $npCommunicationId => $game) {
            $entries[] = [
                'npCommunicationId' => $npCommunicationId,
                'npServiceName' => 'trophy',
                'trophyTitleName' => $titles[$npCommunicationId]->groups['trophyTitleName'],
                'trophyTitleIconUrl' => $titles[$npCommunicationId]->groups['trophyTitleIconUrl'],
                'trophySetVersion' => $titles[$npCommunicationId]->groups['trophySetVersion'],
                'lastUpdatedDateTime' => $game['date'],
            ];
        }
        usort($entries, static fn (array $left, array $right): int
            => $right['lastUpdatedDateTime'] <=> $left['lastUpdatedDateTime']);

        return $entries;
    }

    /**
     * @return list<array<string, mixed>>|null the player's progress on every trophy, or null without the game
     */
    public function listTrophies(PsnTitleFixture $title): ?array
    {
        if (!isset($this->games[$title->npCommunicationId]) || isset($this->hiddenGames[$title->npCommunicationId])) {
            return null;
        }

        $progress = $this->games[$title->npCommunicationId]['trophies'];

        return array_map(static function (array $trophy) use ($progress): array {
            $own = $progress[$trophy['trophyId']] ?? null;

            return ['trophyId' => $trophy['trophyId'], 'earned' => is_string($own)]
                + (is_string($own) ? ['earnedDateTime' => $own] : [])
                + (is_int($own) ? ['progress' => (string) $own] : []);
        }, $title->trophies['trophies']);
    }
}
