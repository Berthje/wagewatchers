<?php

declare(strict_types=1);

use App\Domain\Entries\Packs\MarketPack;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (MarketPack::countries() as $country) {
            $this->install($country);
        }
    }

    private function install(string $country): void
    {
        $pack = MarketPack::definitions($country);
        DB::table('pack_versions')->insert([
            'country' => $country,
            'version' => MarketPack::VERSION,
            'currency' => MarketPack::currency($country),
            'effective_from' => MarketPack::from($country),
            'reviewed_on' => MarketPack::REVIEWED,
            'policy_source' => 'docs/markets.md',
            'content_checksum' => hash('sha256', json_encode($pack, JSON_THROW_ON_ERROR)),
        ]);

        $definitions = $fields = $options = [];
        foreach ($pack as $code => [, $category, $operation, $parameters]) {
            $identity = ['country' => $country, 'pack_version' => MarketPack::VERSION, 'component' => $code];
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
        // Existing revisions keep their pack permanently. The foreign keys
        // reject a downgrade if any of the new definitions have been used.
        foreach (['field_options', 'component_fields', 'component_definitions', 'pack_versions'] as $table) {
            DB::statement("ALTER TABLE {$table} DISABLE TRIGGER entry_definition_frozen");
            DB::table($table)->where($table === 'pack_versions' ? 'version' : 'pack_version', MarketPack::VERSION)->delete();
            DB::statement("ALTER TABLE {$table} ENABLE TRIGGER entry_definition_frozen");
        }
    }
};
