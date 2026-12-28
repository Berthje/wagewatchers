<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Entries\Compensation\Compensation;
use App\Domain\Entries\Packs\LaunchPack;
use App\Domain\Entries\Packs\MarketPack;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Build a deterministic, private manifest from the very same map used at apply. */
final readonly class LegacyPlan
{
    public const string VERSION = 'manual_snapshot_2';

    public array $manifest;

    public string $id;

    private array $candidates;

    private array $orphans;

    public function __construct(
        LegacyEnvironment $env, Conventions $policy, SourceSnapshot $source, CarbonImmutable $cutoff,
    ) {
        LegacyFailure::unless($source->inventory['schema']['drift'] === [], 'schema_drift');
        $mapper = new LegacyMapper($env, $policy, $source, $cutoff);
        $suppressed = array_fill_keys(DB::table('legacy_suppressions')->pluck('source_key')->all(), true);
        $candidates = $hashes = $orphans = $issues = $reasons = [];
        $actions = array_fill_keys(['imported', 'held', 'quarantined', 'excluded', 'suppressed'], 0);
        $children = array_fill_keys(['mapped', 'merged', 'held', 'excluded'], 0);
        $owners = array_fill_keys(['missing', 'expired', 'unknown_expiry', 'unverified', 'excluded', 'exchangeable'], 0);
        $eligible = [
            'source' => count($source->parents), 'manual' => 0, 'classified' => 0,
            'unmatched_role' => 0, 'unknown_norm' => 0, 'comparable' => 0, 'complete_tc' => 0, 'published' => 0,
        ];
        $measures = [];
        $parity = new Parity;

        foreach ($source->parents as $id => $parent) {
            $candidate = $mapper->map($parent, isset($suppressed[$env->sourceKey('SalaryEntry', $id)]));
            $candidates[] = $candidate;
            $hashes[] = $candidate->digest($env);
            $actions[$candidate->disposition]++;
            $owners[$candidate->ownership]++;
            $eligible['manual'] += (int) ($candidate->manual === 'manual');
            if ($candidate->preview !== null) {
                $eligible['classified'] += (int) ($candidate->preview['input']['role'] !== 'other');
                $eligible['unmatched_role'] += (int) $candidate->payrollGaps?->missingRole();
                $eligible['unknown_norm'] += (int) $candidate->payrollGaps?->missingNorm();
                $eligible['comparable'] += (int) ($candidate->reference !== []);
                $eligible['complete_tc'] += (int) isset($candidate->preview['metrics']['tc_year']);
                $parity->add($candidate, Parity::canonicalPay($candidate->preview['input']));
                foreach ($candidate->reference as $basis => $sourceValue) {
                    $measures[$basis] = ($measures[$basis] ?? 0) + 1;
                }
            }
            foreach ($candidate->children as $child) {
                $children[$child['disposition']]++;
            }
            foreach ($candidate->issueRows('', 0) as $issue) {
                unset($issue['run_id'], $issue['batch']);
                $issues[] = $issue;
            }
        }

        $benefits = new BenefitMapper($env, $policy, $source, $cutoff);
        foreach (array_diff_key($source->children, $source->parents) as $group) {
            foreach ($group as $row) {
                $child = $benefits->child($row, 'held', 'orphan_child');
                $orphans[] = $child;
                $children['held']++;
                $issue = Candidate::childIssue('', 0, $child);
                unset($issue['run_id'], $issue['batch']);
                $issues[] = $issue;
            }
        }
        foreach ($issues as $issue) {
            $reasons[$issue['reason']] = ($reasons[$issue['reason']] ?? 0) + 1;
        }
        LegacyFailure::unless(array_sum($actions) === $source->inventory['counts']['SalaryEntry']
            && array_sum($children) === $source->inventory['counts']['EntryBenefit'], 'source_conservation_failed');

        $this->candidates = $candidates;
        $this->orphans = $orphans;
        $this->manifest = [
            'mode' => 'dry-run',
            'version' => self::VERSION,
            'namespace' => $env->namespace,
            'as_of' => $cutoff->format('Y-m-d\TH:i:s\Z'),
            'source_digest' => $source->digest,
            'policy_digest' => $env->digest('policy', [$policy->versions, $policy->rows, $policy->benefits]),
            'target_digest' => self::target($env),
            'business_digest' => $env->digest('business', [$hashes, $orphans]),
            'implementation' => self::implementation(),
            'valuation' => ['pack' => MarketPack::VERSION, 'calculation' => Compensation::VERSION,
                'currency' => 'EUR', 'fx' => 'identity_only', 'rounding' => 'half_up_cent'],
            'inventory' => $source->inventory,
            'parents' => $actions, 'children' => $children, 'ownership' => $owners, 'eligibility' => $eligible,
            'measures' => $measures, 'parity' => $parity->report(), 'reasons' => $reasons, 'issues' => $issues,
        ];
        $this->id = $env->digest('manifest', $this->manifest);
    }

    /** @return Generator<int,LegacyBatch> */
    public function batches(): Generator
    {
        $number = 0;
        foreach (array_chunk($this->candidates, 200) as $parents) {
            yield new LegacyBatch(++$number, $parents);
        }
        foreach (array_chunk($this->orphans, 200) as $orphans) {
            yield new LegacyBatch(++$number, [], $orphans);
        }
    }

    /** Compare against the current generation separately so a retry never changes its own signature. */
    public function compareExisting(LegacyEnvironment $env): array
    {
        $active = DB::table('legacy_origins')->get(['source_key', 'source_digest', 'output_digest'])->keyBy('source_key');
        $counts = ['added' => 0, 'unchanged' => 0, 'source_changed' => 0, 'mapping_changed' => 0, 'missing' => 0];
        foreach ($this->candidates as $candidate) {
            $known = $active->pull($candidate->key);
            $change = match (true) {
                $known === null => 'added',
                ! hash_equals($known->source_digest, $candidate->sourceDigest) => 'source_changed',
                ! hash_equals($known->output_digest, $candidate->digest($env)) => 'mapping_changed',
                default => 'unchanged',
            };
            $counts[$change]++;
        }
        $counts['missing'] = $active->count();

        return $counts;
    }

    public static function target(LegacyEnvironment $env): string
    {
        $identity = DB::selectOne('SELECT oid, current_schema() AS schema FROM pg_database WHERE datname = current_database()', [], false);
        $packs = DB::table('pack_versions')->where('version', MarketPack::VERSION)->whereIn('country', LaunchPack::COUNTRIES)->orderBy('country')->pluck('content_checksum', 'country')->all();
        foreach (LaunchPack::COUNTRIES as $iso) {
            $expected = hash('sha256', json_encode(MarketPack::definitions($iso), JSON_THROW_ON_ERROR));
            LegacyFailure::unless(($packs[$iso] ?? null) === $expected, 'target_pack_drift');
        }

        return $env->digest('shadow', [$env->target, $identity->oid, $identity->schema, $packs]);
    }

    private static function implementation(): string
    {
        $files = [];
        foreach (['Domain/Legacy', 'Domain/Entries'] as $folder) {
            foreach (File::allFiles(app_path($folder)) as $file) {
                if ($file->getExtension() === 'php') {
                    $files[$folder.'/'.$file->getRelativePathname()] = hash_file('sha256', $file->getPathname());
                }
            }
        }

        foreach (['occupations/esco.json', 'geography/locations.json', 'geography/europe.json'] as $file) {
            $files[$file] = hash_file('sha256', resource_path($file));
        }

        return hash('sha256', LegacyEnvironment::encode($files));
    }
}
