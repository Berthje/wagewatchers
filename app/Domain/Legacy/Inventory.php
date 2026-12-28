<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use Illuminate\Database\Connection;

/** The checked-in inventories are the only declarations that drive source queries. */
final readonly class Inventory
{
    public array $columns;

    public array $vocabularies;

    public string $digest;

    public function __construct()
    {
        $columns = $this->csv('legacy-columns.csv');
        $map = $this->csv('legacy-field-map.csv');
        $enums = $this->csv('legacy-enums.csv');
        LegacyFailure::unless(count($columns) === 149 && count($map) === 149 && count($enums) === 14, 'inventory_mismatch');

        $tables = $vocabularies = [];
        foreach ($enums as $enum) {
            $vocabularies[$enum['vocabulary']] = explode(' / ', $enum['declared_values']);
        }
        foreach ($columns as $index => $column) {
            $table = $column['legacy_table'];
            $field = $column['legacy_column'];
            LegacyFailure::unless((bool) preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $table)
                && (bool) preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $field)
                && ! isset($tables[$table][$field])
                && array_intersect_key($map[$index], $column) === $column
                && $map[$index]['destination_or_disposition'] !== ''
                && $map[$index]['transformation_and_guard'] !== ''
                && ($column['declared_vocabulary'] === '' || isset($vocabularies[$column['declared_vocabulary']])), 'inventory_mismatch');
            $tables[$table][$field] = $column;
        }
        $this->columns = $tables;
        $this->vocabularies = $vocabularies;
        $this->digest = hash('sha256', LegacyEnvironment::encode([$map, $enums]));
    }

    private function csv(string $file): array
    {
        $handle = fopen(base_path('docs/legacy/'.$file), 'rb');
        LegacyFailure::unless($handle !== false, 'inventory_unavailable');
        $records = [];
        try {
            $headers = fgetcsv($handle, escape: '');
            while (($row = fgetcsv($handle, escape: '')) !== false) {
                LegacyFailure::unless(count($headers) === count($row), 'inventory_mismatch');
                $records[] = array_combine($headers, $row);
            }
        } finally {
            fclose($handle);
        }

        return $records;
    }

    /** Compare type, nullability and default as well as the entire field set. */
    public function inspect(Connection $source, LegacyEnvironment $env): array
    {
        $rows = $source->select(<<<'SQL'
            SELECT c.relname AS relation, a.attname AS field, t.typname AS type, a.attnotnull AS required,
                pg_get_expr(d.adbin, d.adrelid) AS default_sql, a.attidentity AS identity,
                row_security_active(c.oid) AS restricted,
                has_table_privilege(c.oid, 'INSERT, UPDATE, DELETE, TRUNCATE, TRIGGER') AS writable
            FROM pg_catalog.pg_class c
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
            JOIN pg_catalog.pg_attribute a ON a.attrelid = c.oid
            JOIN pg_catalog.pg_type t ON t.oid = a.atttypid
            LEFT JOIN pg_catalog.pg_attrdef d ON d.adrelid = c.oid AND d.adnum = a.attnum
            WHERE n.nspname = ? AND c.relkind IN ('r','p') AND a.attnum > 0 AND NOT a.attisdropped
            ORDER BY c.relname, a.attname
            SQL, [$env->schema]);

        $actual = [];
        $differences = [];
        $types = ['int4' => 'integer', 'float4' => 'real', 'bool' => 'boolean', '_text' => 'text[]'];
        foreach ($rows as $row) {
            $table = $row->relation;
            $name = $row->field;
            if (! isset($this->columns[$table][$name])) {
                $differences[] = 'extra:'.$env->digest('unexpected_column', [$table, $name]);

                continue;
            }

            $declared = $this->columns[$table][$name];
            $type = $types[$row->type] ?? $row->type;
            $default = $row->default_sql;
            if ($type === 'integer' && ($row->identity !== '' || str_starts_with($default ?? '', 'nextval('))) {
                $type = 'serial';
                $default = null;
            }
            $actual[$table][$name] = [$type, $row->required, $default];
            if ($type !== $declared['type'] || $row->required !== ($declared['nullable'] === 'no')
                || ! $this->sameDefault($declared['declared_default'], $default)) {
                $differences[] = "mismatch:{$table}.{$name}";
            }
            if ($row->restricted) {
                $differences[] = 'incomplete_visibility:'.$table;
            }
            if ($row->writable && ! (app()->runningUnitTests() && config('legacy.fixture_connection') === 'legacy_fixture')) {
                $differences[] = 'source_role_can_write:'.$table;
            }
        }
        foreach ($this->columns as $table => $fields) {
            foreach (array_diff_key($fields, $actual[$table] ?? []) as $name => $ignored) {
                $differences[] = "missing:{$table}.{$name}";
            }
        }

        return [
            'declarations' => $this->digest,
            'physical' => $env->digest('physical_schema', $actual),
            'tables' => count($actual),
            'columns' => array_sum(array_map('count', $actual)),
            'drift' => array_values(array_unique($differences)),
        ];
    }

    private function sameDefault(string $expected, ?string $actual): bool
    {
        if ($expected === 'now') {
            return in_array($actual, ['now()', 'CURRENT_TIMESTAMP'], true);
        }
        if ($expected === '') {
            return $actual === null;
        }
        if (str_starts_with($expected, '"')) {
            return $actual === "'".trim($expected, '"')."'::text";
        }

        return $actual === $expected;
    }
}
