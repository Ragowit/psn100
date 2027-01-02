<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PDO;
use PDOStatement;

/**
 * SQL conditions for IgdbGameListFilter on igdb_link il, with named parameters for every id.
 */
final readonly class IgdbGameListCondition
{
    /**
     * @param list<string> $conditions
     * @param array<string, int> $parameters
     */
    private function __construct(
        public array $conditions,
        private array $parameters,
    ) {
    }

    #[\NoDiscard]
    public static function build(IgdbGameListFilter $filter): self
    {
        $conditions = [];
        $parameters = [];
        // Every placeholder is used once, so this also works with native prepared statements.
        $placeholder = static function (int $value) use (&$parameters): string {
            $name = ':igdb_' . count($parameters);
            $parameters[$name] = $value;

            return $name;
        };

        foreach ($filter->getIdsByRelation() as $relationValue => $ids) {
            $relation = IgdbRelation::from($relationValue);

            foreach ($ids as $id) {
                // The relation already tells the type of the value, but the index on the values starts with the type.
                $conditions[] = sprintf(
                    'EXISTS (SELECT 1 FROM igdb_game_entity ige WHERE ige.igdb_game_id = il.igdb_game_id'
                    . ' AND ige.entity_type = %s AND ige.entity_id = %s AND ige.relation = %s)',
                    $placeholder($relation->entityType()->value),
                    $placeholder($id),
                    $placeholder($relation->value)
                );
            }

            if ($filter->isExact($relation)) {
                // The game has all of the values, so it has no others if it has as many.
                $conditions[] = sprintf(
                    '(SELECT COUNT(*) FROM igdb_game_entity ige'
                    . ' WHERE ige.igdb_game_id = il.igdb_game_id AND ige.relation = %s) = %s',
                    $placeholder($relation->value),
                    $placeholder(count($ids))
                );
            }
        }

        return new self($conditions, $parameters);
    }

    public function bind(PDOStatement $statement): void
    {
        foreach ($this->parameters as $name => $value) {
            $statement->bindValue($name, $value, PDO::PARAM_INT);
        }
    }
}
