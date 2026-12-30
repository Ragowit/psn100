<?php

declare(strict_types=1);

namespace PSN100;

/**
 * Which of a player's games to list, and in which order.
 */
final readonly class PlayerGamesFilter
{
    /**
     * @param bool $baseCompleted whether to only list the games with every trophy of the base game
     */
    public function __construct(
        public string $search = '',
        public PlayerGamesSort $sort = PlayerGamesSort::Date,
        public bool $completed = false,
        public bool $uncompleted = false,
        public bool $baseCompleted = false,
        public PlatformFilter $platforms = new PlatformFilter(),
    ) {
    }

    /**
     * @param array<string, mixed> $query
     */
    #[\NoDiscard]
    public static function fromQuery(array $query): self
    {
        $search = RequestParameter::toText($query['search'] ?? null);
        $sort = RequestParameter::toSort(PlayerGamesSort::class, $query['sort'] ?? null);
        $completed = RequestParameter::toBool($query['completed'] ?? null);
        $uncompleted = RequestParameter::toBool($query['uncompleted'] ?? null);

        return new self(
            $search,
            match (true) {
                $sort === null, $sort === PlayerGamesSort::Search && $search === '' => self::getDefaultSort($search),
                default => $sort,
            },
            // Every game is one or the other, so both of them together are the same as none.
            $completed && !$uncompleted,
            $uncompleted && !$completed,
            RequestParameter::toBool($query['base'] ?? null),
            PlatformFilter::fromQuery($query)
        );
    }

    /**
     * What a link needs to show the same list.
     *
     * @return array<string, string>
     */
    #[\NoDiscard]
    public function getQuery(): array
    {
        return array_filter([
            'search' => $this->search,
            'sort' => $this->sort === self::getDefaultSort($this->search) ? '' : $this->sort->value,
            'completed' => $this->completed ? 'true' : '',
            'uncompleted' => $this->uncompleted ? 'true' : '',
            'base' => $this->baseCompleted ? 'true' : '',
            ...$this->platforms->getQuery(),
        ], static fn (string $value): bool => $value !== '');
    }

    /**
     * @return list<FilterCheckbox>
     */
    #[\NoDiscard]
    public function getCheckboxes(): array
    {
        return [
            new FilterCheckbox('completed', '100% (All)', $this->completed),
            new FilterCheckbox('base', '100% (Base)', $this->baseCompleted),
            ...$this->platforms->getCheckboxes(),
            new FilterCheckbox('uncompleted', 'Uncompleted Games', $this->uncompleted),
        ];
    }

    /**
     * The orders to choose between. Without a search no game is a better match than another.
     *
     * @return list<PlayerGamesSort>
     */
    #[\NoDiscard]
    public function getSorts(): array
    {
        return array_values(array_filter(
            PlayerGamesSort::cases(),
            fn (PlayerGamesSort $sort): bool => $sort !== PlayerGamesSort::Search || $this->search !== ''
        ));
    }

    private static function getDefaultSort(string $search): PlayerGamesSort
    {
        return $search === '' ? PlayerGamesSort::Date : PlayerGamesSort::Search;
    }
}
