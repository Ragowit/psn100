<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PDO;
use PDOStatement;

/**
 * SQL conditions for IgdbGameListFilter, with named parameters for every id.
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

    /**
     * @param string $npColumn column holding the trophy list's np_communication_id, e.g. "tt.np_communication_id"
     */
    #[\NoDiscard]
    public static function build(IgdbGameListFilter $filter, string $npColumn): self
    {
        if (preg_match('/^[a-z_]+\.[a-z_]+$/', $npColumn) !== 1) {
            throw new \InvalidArgumentException('Invalid column name.');
        }

        $conditions = [];
        $parameters = [];
        // Every placeholder is used once, so this also works with native prepared statements.
        $placeholder = static function (int $value) use (&$parameters): string {
            $name = ':igdb_' . count($parameters);
            $parameters[$name] = $value;

            return $name;
        };

        foreach ($filter->getIdsByRelation() as $relationValue => $ids) {
            foreach ($ids as $id) {
                $conditions[] = sprintf(
                    'EXISTS (SELECT 1 FROM igdb_link il JOIN igdb_game_entity ige ON ige.igdb_game_id = il.igdb_game_id'
                    . ' WHERE il.np_communication_id = %s AND ige.relation = %s AND ige.entity_id = %s)',
                    $npColumn,
                    $placeholder($relationValue),
                    $placeholder($id)
                );
            }

            if ($filter->isExact(IgdbRelation::from($relationValue))) {
                $conditions[] = sprintf(
                    'NOT EXISTS (SELECT 1 FROM igdb_link il'
                    . ' JOIN igdb_game_entity ige ON ige.igdb_game_id = il.igdb_game_id'
                    . ' WHERE il.np_communication_id = %s AND ige.relation = %s AND ige.entity_id NOT IN (%s))',
                    $npColumn,
                    $placeholder($relationValue),
                    implode(', ', array_map($placeholder, $ids))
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
