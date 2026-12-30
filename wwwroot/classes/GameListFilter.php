<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Igdb\IgdbGameListFilter;

/**
 * Which games to list, in which order, and the player whose completed games the list marks.
 */
final readonly class GameListFilter
{
    /**
     * @param ?string $player online ID
     * @param bool $uncompleted whether to only list the games that the player hasn't completed
     */
    private function __construct(
        public ?string $player,
        public string $search,
        public GameListSort $sort,
        public bool $uncompleted,
        public PlatformFilter $platforms,
        public IgdbGameListFilter $igdb,
    ) {
    }

    /**
     * @param array<string, mixed> $query
     */
    #[\NoDiscard]
    public static function fromQuery(array $query): self
    {
        $player = RequestParameter::toText($query['player'] ?? null);
        $search = RequestParameter::toText($query['search'] ?? null);
        $sort = RequestParameter::toSort(GameListSort::class, $query['sort'] ?? null);

        return new self(
            $player === '' ? null : $player,
            $search,
            match (true) {
                $sort === null, $sort === GameListSort::Search && $search === '' => self::getDefaultSort($search),
                default => $sort,
            },
            RequestParameter::toBool($query['filter'] ?? null),
            PlatformFilter::fromQuery($query),
            IgdbGameListFilter::fromQuery($query)
        );
    }

    #[\NoDiscard]
    public function withPlayer(?string $player): self
    {
        return clone($this, ['player' => $player]);
    }

    /**
     * What a link needs to show the same list.
     *
     * @return array<string, string>
     */
    #[\NoDiscard]
    public function getQuery(): array
    {
        return [...$this->getQueryWithoutIgdb(), ...$this->igdb->getQuery()];
    }

    /**
     * What a link needs to show the same list without the filter on data from IGDB.
     *
     * @return array<string, string>
     */
    #[\NoDiscard]
    public function getQueryWithoutIgdb(): array
    {
        return array_filter([
            'player' => $this->player ?? '',
            'search' => $this->search,
            'sort' => $this->sort === self::getDefaultSort($this->search) ? '' : $this->sort->value,
            'filter' => $this->uncompleted ? 'true' : '',
            ...$this->platforms->getQuery(),
        ], static fn (string $value): bool => $value !== '');
    }

    /**
     * @return list<FilterCheckbox>
     */
    #[\NoDiscard]
    public function getCheckboxes(): array
    {
        $checkboxes = $this->platforms->getCheckboxes();

        if ($this->player !== null) {
            $checkboxes[] = new FilterCheckbox('filter', 'Uncompleted Games', $this->uncompleted);
        }

        return $checkboxes;
    }

    /**
     * The orders to choose between. Without a search no game is a better match than another.
     *
     * @return list<GameListSort>
     */
    #[\NoDiscard]
    public function getSorts(): array
    {
        return array_values(array_filter(
            GameListSort::cases(),
            fn (GameListSort $sort): bool => $sort !== GameListSort::Search || $this->search !== ''
        ));
    }

    private static function getDefaultSort(string $search): GameListSort
    {
        return $search === '' ? GameListSort::Added : GameListSort::Search;
    }
}
