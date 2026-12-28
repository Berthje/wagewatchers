<?php

declare(strict_types=1);

use App\Domain\Entries\Packs\LaunchPack;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE component_definitions (
                country char(2) NOT NULL,
                pack_version text NOT NULL,
                component text NOT NULL,
                track text NOT NULL,
                category text NOT NULL,
                valuation text NOT NULL,
                position smallint NOT NULL,
                PRIMARY KEY (country, pack_version, component),
                UNIQUE (country, pack_version, component, track),
                FOREIGN KEY (country, pack_version) REFERENCES pack_versions (country, version)
            );

            CREATE TABLE component_fields (
                country char(2) NOT NULL,
                pack_version text NOT NULL,
                component text NOT NULL,
                field text NOT NULL,
                kind text NOT NULL CHECK (kind IN ('money', 'integer', 'decimal', 'boolean', 'choice')),
                PRIMARY KEY (country, pack_version, component, field),
                UNIQUE (country, pack_version, component, field, kind),
                FOREIGN KEY (country, pack_version, component) REFERENCES component_definitions
            );

            CREATE TABLE field_options (
                country char(2) NOT NULL,
                pack_version text NOT NULL,
                component text NOT NULL,
                field text NOT NULL,
                kind text NOT NULL DEFAULT 'choice' CHECK (kind = 'choice'),
                option_code text NOT NULL,
                PRIMARY KEY (country, pack_version, component, field, option_code),
                FOREIGN KEY (country, pack_version, component, field, kind)
                    REFERENCES component_fields (country, pack_version, component, field, kind)
            );

            CREATE TABLE components (
                revision_id uuid NOT NULL,
                country char(2) NOT NULL,
                pack_version text NOT NULL,
                component text NOT NULL,
                track text NOT NULL,
                present boolean NOT NULL,
                pricing text NOT NULL CHECK (pricing IN ('absent', 'priced', 'unknown', 'excluded')),
                annual_value numeric(28,6) CHECK (annual_value >= 0 AND annual_value <> 'NaN'),
                PRIMARY KEY (revision_id, component),
                UNIQUE (revision_id, country, pack_version, component, present),
                CHECK (present = (pricing <> 'absent')),
                CHECK ((annual_value IS NOT NULL) = (pricing = 'priced')),
                FOREIGN KEY (revision_id, country, pack_version, track)
                    REFERENCES revisions (id, country, pack_version, track) ON DELETE CASCADE,
                FOREIGN KEY (country, pack_version, component, track)
                    REFERENCES component_definitions (country, pack_version, component, track)
            );

            CREATE TABLE component_values (
                revision_id uuid NOT NULL,
                country char(2) NOT NULL,
                pack_version text NOT NULL,
                component text NOT NULL,
                present boolean NOT NULL DEFAULT true CHECK (present),
                field text NOT NULL,
                kind text NOT NULL,
                decimal_value numeric(14,2) CHECK (decimal_value >= 0 AND decimal_value <> 'NaN'),
                integer_value integer CHECK (integer_value >= 0),
                boolean_value boolean,
                option_code text,
                currency char(3),
                PRIMARY KEY (revision_id, component, field),
                CHECK (num_nonnulls(decimal_value, integer_value, boolean_value, option_code) = 1),
                CHECK ((kind IN ('money', 'decimal') AND decimal_value IS NOT NULL)
                    OR (kind = 'integer' AND integer_value IS NOT NULL)
                    OR (kind = 'boolean' AND boolean_value IS NOT NULL)
                    OR (kind = 'choice' AND option_code IS NOT NULL)),
                CHECK ((currency IS NOT NULL) = (kind = 'money')),
                FOREIGN KEY (revision_id, country, pack_version, component, present)
                    REFERENCES components (revision_id, country, pack_version, component, present) ON DELETE CASCADE,
                FOREIGN KEY (country, pack_version, component, field, kind)
                    REFERENCES component_fields (country, pack_version, component, field, kind),
                FOREIGN KEY (country, pack_version, component, field, option_code) REFERENCES field_options,
                FOREIGN KEY (country, pack_version, currency) REFERENCES pack_versions (country, version, currency)
            );
            CREATE INDEX component_values_lookup ON component_values (country, component, field, decimal_value);

            CREATE OR REPLACE FUNCTION entry_frozen_definition() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Create a new pack version to change a definition' USING ERRCODE = '23514';
            END $$;
            SQL);

        foreach (LaunchPack::COUNTRIES as $country) {
            $this->install($country);
        }

        foreach (['pack_versions', 'component_definitions', 'component_fields', 'field_options'] as $table) {
            DB::statement("CREATE TRIGGER entry_definition_frozen BEFORE UPDATE OR DELETE ON {$table}
                FOR EACH ROW EXECUTE FUNCTION entry_frozen_definition()");
        }
    }

    private function install(string $country): void
    {
        $pack = LaunchPack::definitions($country);
        DB::table('pack_versions')->insert([
            'country' => $country,
            'version' => LaunchPack::VERSION,
            'currency' => LaunchPack::CURRENCY,
            'effective_from' => LaunchPack::FROM,
            'reviewed_on' => LaunchPack::REVIEWED,
            'policy_source' => 'docs/packs.md',
            'content_checksum' => hash('sha256', json_encode($pack, JSON_THROW_ON_ERROR)),
        ]);

        $definitions = $fields = $options = [];
        foreach ($pack as $code => [, $category, $operation, $parameters]) {
            $identity = ['country' => $country, 'pack_version' => LaunchPack::VERSION, 'component' => $code];
            $definitions[] = $identity + [
                'track' => 'employee', 'category' => $category,
                'valuation' => $operation, 'position' => count($definitions),
            ];

            foreach ($parameters as $name => $field) {
                $fields[] = $identity + ['field' => $name, 'kind' => $field[0]];
                foreach (array_keys($field[2] ?? []) as $option) {
                    $options[] = $identity + ['field' => $name, 'option_code' => $option];
                }
            }
        }

        DB::table('component_definitions')->insert($definitions);
        DB::table('component_fields')->insert($fields);
        DB::table('field_options')->insert($options);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER entry_definition_frozen ON pack_versions;
            DROP TABLE component_values, components, field_options, component_fields, component_definitions;
            DROP FUNCTION entry_frozen_definition();
            SQL);
        DB::table('pack_versions')->where('version', LaunchPack::VERSION)->delete();
    }
};
