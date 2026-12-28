<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Entries\Validation\LegacyPayrollGaps;

/** In-memory only. Values and raw evidence are deliberately absent from the issue ledger. */
final class Candidate
{
    public string $disposition = 'held';

    public string $manual = 'unverified';

    public string $ownership = 'excluded';

    public ?string $monthEvidence = null;

    public ?string $classification = null;

    public ?LegacyPayrollGaps $payrollGaps = null;

    public array $issues = [];

    public array $children = [];

    public array $reference = [];

    public ?array $preview = null;

    public function __construct(
        public readonly string $key,
        public readonly string $sourceDigest,
        public readonly ?int $sourceVersion,
        public readonly string $review,
        public readonly ?string $submittedAt,
    ) {}

    public function issue(string $field, string $reason, string $severity = 'review'): void
    {
        $this->issues[$field.'|'.$reason] = compact('field', 'reason', 'severity');
    }

    public function compare(string $basis, string $field, string $source, string $amount): void
    {
        $this->reference[$basis] = compact('field', 'source', 'amount');
    }

    public function digest(LegacyEnvironment $env): string
    {
        return $env->digest('business_row', [
            $this->key, $this->disposition, $this->submittedAt, $this->manual, $this->ownership, $this->review,
            $this->monthEvidence, $this->classification, $this->preview, $this->children, $this->issues,
        ]);
    }

    public function issueRows(string $runId, int $batch): array
    {
        $rows = [];
        foreach ($this->issues as $issue) {
            $rows[] = $issue + [
                'run_id' => $runId, 'batch' => $batch, 'source_table' => 'SalaryEntry',
                'source_key' => $this->key, 'disposition' => $this->disposition, 'rule_version' => LegacyPlan::VERSION,
            ];
        }
        foreach ($this->children as $child) {
            if ($child['reason'] !== null) {
                $rows[] = self::childIssue($runId, $batch, $child);
            }
        }

        return $rows;
    }

    public static function childIssue(string $runId, int $batch, array $child): array
    {
        return [
            'run_id' => $runId, 'batch' => $batch, 'source_table' => 'EntryBenefit',
            'source_key' => $child['source_key'], 'disposition' => $child['disposition'],
            'field' => 'benefitKey', 'reason' => $child['reason'], 'severity' => 'review',
            'rule_version' => LegacyPlan::VERSION,
        ];
    }
}
