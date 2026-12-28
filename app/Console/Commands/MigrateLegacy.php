<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Legacy\LegacyEnvironment;
use App\Domain\Legacy\LegacyFailure;
use App\Domain\Legacy\LegacyPlan;
use App\Domain\Legacy\ManifestFiles;
use App\Domain\Legacy\ShadowWriter;
use App\Domain\Legacy\SourceReader;
use App\Domain\Legacy\TargetAudit;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

final class MigrateLegacy extends Command
{
    protected $signature = 'wagewatchers:migrate-legacy
        {--inventory : Inspect the read-only snapshot and record schema differences}
        {--dry-run : Produce a protected deterministic plan without target mutations}
        {--apply : Load the approved plan into the isolated shadow}
        {--reconcile : Independently verify the loaded generation}
        {--rollback : Erase an untouched shadow generation before user writes}
        {--manifest= : Private JSON filename, required for apply}
        {--run= : Approved run identifier, required for reconcile or rollback}
        {--as-of= : Dry-run UTC cutoff in YYYY-MM-DDTHH:MM:SSZ format}';

    protected $description = 'Inventory and reconcile verified manual legacy submissions in a fenced shadow';

    public function handle(): int
    {
        try {
            $result = $this->executeMigration();
            $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        } catch (LegacyFailure $problem) {
            $this->error('Migration stopped ('.$problem->getMessage().').');

            return self::FAILURE;
        } catch (Throwable) {
            // Database exception chains can contain DSNs, SQL bindings and pay data.
            $this->error('Migration stopped (protected_operation_failed).');

            return self::FAILURE;
        }
    }

    private function executeMigration(): array
    {
        $modes = array_filter(['inventory', 'dry-run', 'apply', 'reconcile', 'rollback'], fn (string $mode): bool => (bool) $this->option($mode));
        LegacyFailure::unless(count($modes) === 1, 'select_exactly_one_mode');
        $mode = reset($modes);
        $name = $this->option('manifest');
        $run = $this->option('run');
        $cutoff = $this->option('as-of');
        LegacyFailure::unless(($mode === 'dry-run' || $cutoff === null)
            && (in_array($mode, ['reconcile', 'rollback'], true) === ($run !== null))
            && ($run === null || $name === null) && ($mode !== 'apply' || $name !== null), 'invalid_options');

        $env = LegacyEnvironment::configured(in_array($mode, ['apply', 'rollback'], true));
        $files = new ManifestFiles($env);
        $shadow = new ShadowWriter($env);
        if ($mode === 'rollback') {
            return ['run' => $run, 'mode' => $mode, 'removed' => $shadow->rollback($run, $files)];
        }

        $reader = new SourceReader;
        if ($mode === 'inventory') {
            $inventory = $reader->read($env)->inventory;
            $result = $files->write(['mode' => $mode, 'inventory' => $inventory], $name);

            return $result + ['mode' => $mode, 'drift' => count($inventory['schema']['drift'])];
        }
        if ($mode === 'reconcile') {
            $name = $shadow->run($run)->manifest_file;
        }
        if ($mode !== 'dry-run') {
            $approved = $files->read($name);
            $cutoff = $approved['manifest']['as_of'];
            LegacyFailure::unless($run === null || hash_equals($run, $approved['run']), 'wrong_run');
        }

        $asOf = $this->cutoff($cutoff);
        $policy = $files->policy($asOf->toDateString());
        $snapshot = $reader->read($env);
        $plan = new LegacyPlan($env, $policy, $snapshot, $asOf);
        $report = [
            'mode' => $mode, 'run' => $plan->id, 'parents' => $plan->manifest['parents'],
            'children' => $plan->manifest['children'], 'published' => 0,
        ];

        if ($mode === 'dry-run') {
            (new TargetAudit($env))->clean();

            return $report + ['comparison' => $plan->compareExisting($env)] + $files->write($plan->manifest, $name);
        }
        foreach (['source_digest', 'policy_digest', 'target_digest', 'implementation', 'business_digest'] as $pin) {
            LegacyFailure::unless(hash_equals($approved['manifest'][$pin], $plan->manifest[$pin]), $pin.'_drift');
        }
        LegacyFailure::unless(hash_equals($approved['run'], $plan->id), 'manifest_drift');
        if ($mode === 'apply') {
            return $report + ['written_origins' => $shadow->apply($plan, $name, $reader)];
        }

        $shadow->reconcile($plan);
        $result = $files->write([
            'mode' => 'reconcile', 'approved_run' => $run, 'verified' => true,
            'parents' => $plan->manifest['parents'], 'children' => $plan->manifest['children'],
            'eligibility' => $plan->manifest['eligibility'], 'parity' => $plan->manifest['parity'],
            'ownership' => $plan->manifest['ownership'], 'business_digest' => $plan->manifest['business_digest'],
            'source_digest' => $plan->manifest['source_digest'],
        ]);

        return $report + ['verified' => true, 'file' => $result['file']];
    }

    private function cutoff(?string $value): CarbonImmutable
    {
        if ($value === null) {
            return CarbonImmutable::now('UTC')->startOfSecond();
        }
        LegacyFailure::unless((bool) preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/', $value), 'invalid_cutoff');
        $date = CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, 'UTC');
        LegacyFailure::unless($date !== null && $date->format('Y-m-d\TH:i:s\Z') === $value
            && $date->lte(CarbonImmutable::now('UTC')), 'invalid_cutoff');

        return $date;
    }
}
