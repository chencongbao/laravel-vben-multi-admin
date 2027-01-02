<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Shared by the two 2027_01_01 exact-identifier migrations. */
final class ExactIdentifiers
{
    private const COLLATION = 'utf8mb4_0900_bin';

    public static function apply(array $fields, array $links = []): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // Package migrations use SQLite's default BINARY text comparison.
            return;
        }
        if (DB::getDriverName() !== 'mysql' || ! DB::selectOne(
            "SELECT 1 AS supported FROM information_schema.collations WHERE collation_name = ? AND pad_attribute = 'NO PAD'",
            [self::COLLATION]
        )) {
            throw new RuntimeException('Exact identifiers require MySQL 8 with utf8mb4_0900_bin or SQLite.');
        }

        $grammar = DB::connection()->getQueryGrammar();
        $changes = [];
        foreach ($fields as $table => $names) {
            $columns = array_column(Schema::getColumns($table), null, 'name');
            foreach (explode(' ', $names) as $name) {
                $column = $columns[$name] ?? null;
                if (! $column || ! preg_match('/^(?:var)?char\((\d+)\)$/iD', $column['type'], $match)
                    || $column['default'] !== null || ! empty($column['generation']) || ! empty($column['comment'])) {
                    throw new RuntimeException("Review non-standard identifier column $table.$name before migration.");
                }
                if ($column['collation'] === self::COLLATION && $column['type_name'] === 'varchar') {
                    continue;
                }
                // CHAR strips trailing spaces on retrieval even with a NO PAD collation.
                $changes[$table][] = 'MODIFY COLUMN '.$grammar->wrap($name)." VARCHAR({$match[1]}) CHARACTER SET utf8mb4 COLLATE ".self::COLLATION
                    .($column['nullable'] ? ' NULL' : ' NOT NULL');
            }
        }

        // Verify every relationship byte-for-byte before the first implicit DDL commit.
        // A rerun after interrupted DDL also restores missing package constraints.
        $restore = $drop = [];
        foreach ($links as [$table, $keys, $parent, $references, $cascade]) {
            $join = [];
            foreach ($keys as $i => $key) {
                $join[] = "CAST(c.`$key` AS BINARY) = CAST(p.`{$references[$i]}` AS BINARY)";
            }
            $child = $grammar->wrapTable($table);
            $target = $grammar->wrapTable($parent);
            if (DB::selectOne("SELECT 1 AS mismatch FROM $child c WHERE NOT EXISTS (SELECT 1 FROM $target p WHERE ".implode(' AND ', $join).') LIMIT 1')) {
                throw new RuntimeException("Non-exact identity reference: $table to $parent. Resolve before migration.");
            }
            $existing = collect(Schema::getForeignKeys($table))->firstWhere('columns', $keys);
            $name = $table.'_'.implode('_', $keys).'_foreign';
            if ($existing) {
                if ($existing['foreign_table'] !== DB::getTablePrefix().$parent || $existing['foreign_columns'] !== $references
                    || ! in_array($existing['on_update'], ['restrict', 'no action'], true)
                    || ! in_array($existing['on_delete'], $cascade ? ['cascade'] : ['restrict', 'no action'], true)) {
                    throw new RuntimeException("Review custom foreign key $name before migration.");
                }
                if (! isset($changes[$table]) && ! isset($changes[$parent])) {
                    continue;
                }
                $name = $existing['name'];
                $drop[$table][] = 'DROP FOREIGN KEY '.$grammar->wrap($name);
            }
            $restore[$table][] = 'ADD CONSTRAINT '.$grammar->wrap($name).' FOREIGN KEY ('.$grammar->columnize($keys)
                .") REFERENCES $target (".$grammar->columnize($references).')'.($cascade ? ' ON DELETE CASCADE' : '');
        }

        foreach ([$drop, $changes, $restore] as $phase) {
            foreach ($phase as $table => $operations) {
                DB::statement('ALTER TABLE '.$grammar->wrapTable($table).' '.implode(', ', $operations));
            }
        }
    }

    public static function rollback(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            throw new RuntimeException('Restore the coordinated backup: reverting comparison rules may merge distinct identities.');
        }
    }
}
