<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use Illuminate\Database\Connection;

/**
 * Extract only the evidence used by a transform. No SELECT * and no contact,
 * administrator, credential, discussion, report body or network values.
 */
final readonly class SourceReader
{
    private const array FIELDS = [
        'SalaryEntry' => [
            'id', 'createdAt', 'country', 'age', 'education', 'workExperience', 'sector', 'employeeCount',
            'jobTitle', 'officialHours', 'vacationDays', 'currency', 'grossSalary', 'netSalary',
            'netCompensation', 'thirteenthMonth', 'mealVouchers', 'ecoCheques', 'groupInsurance',
            'otherInsurances', 'workCity', 'commuteDistance', 'source', 'isManualEntry', 'editableUntil',
            'reviewStatus', 'reportCount', 'entryVersion', 'workerType', 'salaryBasis', 'fixedGrossSalary',
            'variableGrossSalary', 'hourlyRate', 'dayRate', 'agencyCutPercent', 'clientDayBudget',
            'bursaryAmount', 'virtualGrossSalary', 'contractType', 'hasCompanyCar', 'companyCarFuelType',
            'companyCarCardScope', 'hasEquity', 'locationGranularity', 'workProvince', 'commuteUnit',
            'degreeId', 'commuteTimeMinutes',
        ],
        'EntryBenefit' => ['id', 'salaryEntryId', 'benefitKey', 'valueNumeric', 'valueText', 'currency', 'createdAt'],
        'BenefitDefinition' => ['id', 'key', 'category', 'valueType', 'countries', 'workerTypes', 'createdAt'],
        'Degree' => ['id', 'level', 'countries', 'createdAt'],
    ];

    public function __construct(private Inventory $inventory = new Inventory) {}

    public function read(LegacyEnvironment $env): SourceSnapshot
    {
        $source = $env->source();
        LegacyFailure::unless($source->transactionLevel() === 0, 'source_transaction_already_open');

        return $source->transaction(function (Connection $source) use ($env): SourceSnapshot {
            $source->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            $source->statement("SET LOCAL TIME ZONE 'UTC'");
            $source->statement('SET LOCAL extra_float_digits = 3');
            $state = $source->selectOne("SELECT current_setting('transaction_read_only') AS ro,
                current_setting('transaction_isolation') AS isolation");
            LegacyFailure::unless($state->ro === 'on' && $state->isolation === 'repeatable read', 'unsafe_source_transaction');

            $report = ['schema' => $this->inventory->inspect($source, $env)];
            if ($report['schema']['drift'] !== []) {
                return new SourceSnapshot($report, $env->digest('drift', $report), [], [], [], []);
            }

            $records = $hashes = [];
            foreach ($this->inventory->columns as $name => $columns) {
                $table = '"'.$env->schema.'"."'.$name.'"';
                $stats = ['COUNT(*) AS total'];
                if (isset(self::FIELDS[$name])) {
                    foreach (array_keys($columns) as $column) {
                        $stats[] = "COUNT(*) FILTER (WHERE \"{$column}\" IS NULL) AS \"{$column}\"";
                    }
                }
                $counts = (array) $source->selectOne('SELECT '.implode(', ', $stats).' FROM '.$table);
                $report['counts'][$name] = $counts['total'];
                unset($counts['total']);
                if ($counts !== []) {
                    $report['nulls'][$name] = $counts;
                }

                foreach ($columns as $column => $declaration) {
                    $vocabulary = $declaration['declared_vocabulary'];
                    if ($vocabulary === '') {
                        continue;
                    }
                    $group = $name.'.'.$column;
                    $report['enums'][$group] = [];
                    foreach ($source->select("SELECT \"{$column}\" AS value, COUNT(*) AS n FROM {$table} GROUP BY 1") as $item) {
                        $key = $item->value ?? '(null)';
                        if ($item->value !== null && ! in_array($key, $this->inventory->vocabularies[$vocabulary], true)) {
                            $key = 'unknown:'.$env->digest('enum', [$group, $key]);
                        }
                        $report['enums'][$group][$key] = $item->n;
                    }
                }

                if (! isset(self::FIELDS[$name])) {
                    continue;
                }

                $records[$name] = [];
                $projection = $this->projection($name, $columns);
                foreach ($source->cursor("SELECT {$projection} FROM {$table} ORDER BY id") as $item) {
                    $row = (array) $item;
                    $id = $row['id'];
                    LegacyFailure::unless(is_int($id) && $id > 0 && ! isset($records[$name][$id]), 'invalid_or_duplicate_source_identity');
                    foreach (['countries', 'workerTypes'] as $field) {
                        if (isset($row[$field])) {
                            $row[$field] = json_decode($row[$field], true, flags: JSON_THROW_ON_ERROR);
                        }
                    }
                    $records[$name][$id] = $row;
                    $hashes[$name][] = $env->digest('row:'.$name, $row);
                }
                LegacyFailure::unless(count($records[$name]) === $report['counts'][$name], 'source_count_mismatch');
            }

            $parents = $records['SalaryEntry'];
            $children = $definitions = [];
            $report['orphan_children'] = 0;
            $report['benefit_keys'] = [];
            $report['versions'] = [];
            foreach ($parents as $id => $parent) {
                $version = $parent['entryVersion'] ?? 'unversioned';
                $report['versions'][$version] = ($report['versions'][$version] ?? 0) + 1;
            }
            foreach ($records['BenefitDefinition'] as $definition) {
                $definitions[$definition['key']][] = $definition;
                $report['benefit_keys'][$env->digest('benefit_key', $definition['key'])] ??= [];
            }
            foreach ($records['EntryBenefit'] as $child) {
                $id = $child['salaryEntryId'];
                if (! isset($parents[$id])) {
                    $report['orphan_children']++;
                }
                $children[$id][] = $child;
                $code = $env->digest('benefit_key', $child['benefitKey']);
                $country = LegacyAliases::country($parents[$id]['country'] ?? null) ?? 'unknown';
                $version = $parents[$id]['entryVersion'] ?? 'unversioned';
                $report['benefit_keys'][$code][$country][$version] = ($report['benefit_keys'][$code][$country][$version] ?? 0) + 1;
            }

            return new SourceSnapshot($report, $env->digest('snapshot', [$report, $hashes]),
                $parents, $children, $definitions, $records['Degree']);
        });
    }

    private function projection(string $table, array $columns): string
    {
        $expressions = [];
        foreach (self::FIELDS[$table] as $name) {
            $field = '"'.$name.'"';
            $expressions[] = match ($columns[$name]['type']) {
                'real' => "{$field}::text AS {$field}",
                'timestamptz' => "to_char({$field}, 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS {$field}",
                'text[]' => "array_to_json({$field})::text AS {$field}",
                default => $field,
            };
        }

        if ($table === 'SalaryEntry') {
            $expressions[] = "NULLIF(btrim(\"ownerToken\"), '') IS NOT NULL AS owner_present";
            $expressions[] = "NULLIF(btrim(\"sourceUrl\"), '') IS NOT NULL AS url_present";
            $expressions[] = '"lastCommentsFetch" IS NOT NULL AS external_activity';
        }

        return implode(', ', $expressions);
    }
}
