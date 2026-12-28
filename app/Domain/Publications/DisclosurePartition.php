<?php

declare(strict_types=1);

namespace App\Domain\Publications;

use LogicException;

/**
 * Two series share a class iff all approved cuts so far treated them alike.
 * A proposal may only subdivide classes into groups of at least k. Class sizes
 * include erased members so a deletion cannot silently shrink a complement.
 */
final class DisclosurePartition
{
    private int $next;

    /**
     * @param  array<int,int>  $sizes  Historical class sizes, with zero reserved for unseen series
     * @param  array<string,int>  $groups  Series to class
     * @param  array<string,array<string,int>>  $versions  Irreversible revision fingerprints to order of first use
     */
    public function __construct(
        private array $sizes = [],
        private array $groups = [],
        private array $versions = [],
    ) {
        $this->next = $sizes === [] ? 1 : max(array_keys($sizes)) + 1;
    }

    /**
     * A known benefit's yes/no classes and the unknown residual are tested
     * atomically. A null revision represents a count-only contribution.
     *
     * @param  array<string,?string>  $members
     * @param  array<string,mixed>  $positive
     */
    public function admit(array $members, array $positive = []): bool
    {
        if (count($members) < ReleasePolicy::MINIMUM) {
            return false;
        }

        $parts = $owners = $selected = $assignment = [];
        foreach ($members as $id => $revision) {
            $group = $this->groups[$id] ?? 0;
            // A correction, raise or period change can alter pay without
            // changing membership. Check the changed subset as well.
            $version = $revision === null ? 0 : ($this->versions[$id][$revision] ?? -1);
            $part = $group.':'.$version.':'.(int) isset($positive[$id]);
            $assignment[$id] = $part;
            $owners[$part] = $group;
            $parts[$part] = 1 + ($parts[$part] ?? 0);
            $selected[$group] = 1 + ($selected[$group] ?? 0);
        }
        if (min($parts) < ReleasePolicy::MINIMUM) {
            return false;
        }

        $reuse = [];
        foreach ($selected as $group => $size) {
            if ($group === 0) {
                continue;
            }
            $left = $this->sizes[$group] - $size;
            if ($left < 0) {
                throw new LogicException('Invalid disclosure history.');
            }
            if ($left > 0 && $left < ReleasePolicy::MINIMUM) {
                return false;
            }
            if ($left === 0) {
                $reuse[$group] = $group;
            }
        }

        // Nothing above this line mutates the ledger. A failed candidate
        // cannot affect later coverage or leave behind a partial split.
        foreach ($selected as $group => $size) {
            if ($group !== 0) {
                $this->sizes[$group] -= $size;
            }
        }
        $destinations = [];
        foreach ($parts as $part => $size) {
            $old = $owners[$part];
            $new = $reuse[$old] ?? $this->next++;
            unset($reuse[$old]);
            $this->sizes[$new] = $size;
            $destinations[$part] = $new;
        }
        foreach ($members as $id => $revision) {
            $this->groups[$id] = $destinations[$assignment[$id]];
            if ($revision !== null && ! isset($this->versions[$id][$revision])) {
                $this->versions[$id][$revision] = 1 + count($this->versions[$id] ?? []);
            }
        }

        return true;
    }

    /**
     * Return whole eligible intersections only. This is a proposal, never
     * an admission. No amount is available to this decision. A small unseen
     * batch waits together. If retaining a group would isolate a small
     * complement, the entire group waits. The caller must still run admit().
     *
     * @param  array<string,string>  $members
     * @return array<string,string>
     */
    public function wholeGroups(array $members): array
    {
        $parts = $retained = [];
        foreach ($members as $id => $revision) {
            $group = $this->groups[$id] ?? 0;
            $version = $this->versions[$id][$revision] ?? -1;
            $parts[$group][$version][$id] = $revision;
        }
        foreach ($parts as $group => $classes) {
            $candidate = [];
            foreach ($classes as $membersInClass) {
                if (count($membersInClass) >= ReleasePolicy::MINIMUM) {
                    $candidate += $membersInClass;
                }
            }
            $left = $group === 0 ? 0 : $this->sizes[$group] - count($candidate);
            if ($left === 0 || $left >= ReleasePolicy::MINIMUM) {
                $retained += $candidate;
            }
        }

        return $retained;
    }

    public function classes(): array
    {
        // Unlink a class completely when its last live series disappears.
        return array_intersect_key($this->sizes, array_flip($this->groups));
    }

    public function memberships(): iterable
    {
        foreach ($this->groups as $series => $group) {
            yield [
                'series_id' => $series,
                'group_id' => $group,
                'versions' => json_encode((object) ($this->versions[$series] ?? []), JSON_THROW_ON_ERROR),
            ];
        }
    }
}
