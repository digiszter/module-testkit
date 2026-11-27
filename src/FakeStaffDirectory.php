<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Directory\StaffDirectory;
use SchoolOs\ModuleApi\Directory\StaffMember;

/** The staff directory port on a fixed list of accounts (the inactive ones by id). */
final class FakeStaffDirectory implements StaffDirectory
{
    /** @var array<int,StaffMember> */
    private array $members = [];

    /**
     * @param list<StaffMember> $members
     * @param list<int> $inactive
     */
    public function __construct(array $members, private readonly array $inactive = [])
    {
        usort($members, static fn (StaffMember $a, StaffMember $b): int => [$a->name, $a->id] <=> [$b->name, $b->id]);
        foreach ($members as $member) {
            $this->members[$member->id] = $member;
        }
    }

    public function names(array $ids): array
    {
        $names = [];
        foreach ($this->members as $id => $member) {
            if (in_array($id, $ids, true)) {
                $names[$id] = $member->name;
            }
        }
        return $names;
    }

    public function active(): array
    {
        return array_values(array_filter($this->members, fn (StaffMember $member): bool => !in_array($member->id, $this->inactive, true)));
    }

    public function reachable(array $ids): array
    {
        $reachable = array_filter($this->active(), static fn (StaffMember $member): bool => in_array($member->id, $ids, true) && $member->email !== '');
        usort($reachable, static fn (StaffMember $a, StaffMember $b): int => $a->id <=> $b->id);
        return $reachable;
    }
}
