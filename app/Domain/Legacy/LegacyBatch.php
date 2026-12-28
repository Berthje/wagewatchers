<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use Illuminate\Support\Arr;

/** Parent rows and every associated child share the same commit boundary. */
final readonly class LegacyBatch
{
    public function __construct(public int $number, public array $parents, public array $orphans = []) {}

    public function ledger(LegacyEnvironment $env, string $run): array
    {
        $children = $issues = $hashes = [];
        foreach ($this->parents as $candidate) {
            $hashes[] = $candidate->digest($env);
            array_push($issues, ...$candidate->issueRows($run, $this->number));
            foreach ($candidate->children as $child) {
                $children[] = Arr::except($child, 'reason') + ['run_id' => $run, 'batch' => $this->number];
            }
        }
        foreach ($this->orphans as $child) {
            $hashes[] = $child['source_digest'];
            $children[] = Arr::except($child, 'reason') + ['run_id' => $run, 'batch' => $this->number];
            $issues[] = Candidate::childIssue($run, $this->number, $child);
        }

        return [
            'legacy_children' => $children,
            'legacy_issues' => $issues,
            'legacy_checkpoints' => [[
                'run_id' => $run, 'batch' => $this->number,
                'parent_count' => count($this->parents), 'child_count' => count($children),
                'business_digest' => $env->digest('batch', $hashes),
            ]],
        ];
    }
}
