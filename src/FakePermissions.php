<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Auth\Permissions;

/**
 * Made-up effective rights (D-26): who has which of the module's rights, in the institution (unit null) or in a unit.
 * Like the host, it answers only for the module's own rights (`$own`; empty: any): another right is never held.
 */
final class FakePermissions implements Permissions
{
    /** @var array<string,true> account|right|unit → held */
    private array $held = [];

    /** @param list<string> $own the module's own rights (RecordingRegistrar::ownRights()); empty: any right */
    public function __construct(private readonly array $own = [])
    {
    }

    /** The account has the right in the scope (null: the institution). */
    public function grant(int $accountId, string $right, ?int $unit = null): self
    {
        $this->held[$accountId.'|'.$right.'|'.($unit ?? '')] = true;
        return $this;
    }

    public function allows(int $accountId, string $right, ?int $unit = null): bool
    {
        return $this->owns($right) && isset($this->held[$accountId.'|'.$right.'|'.($unit ?? '')]);
    }

    public function holders(string $right, ?int $unit = null): array
    {
        $holders = [];
        foreach (array_keys($this->held) as $key) {
            [$account, $held, $scope] = explode('|', $key);
            if ($this->owns($right) && $held === $right && $scope === (string) ($unit ?? '')) {
                $holders[] = (int) $account;
            }
        }
        sort($holders);
        return array_values(array_unique($holders));
    }

    public function units(int $accountId, string $right): array
    {
        $units = [];
        foreach (array_keys($this->held) as $key) {
            [$account, $held, $scope] = explode('|', $key);
            if ($this->owns($right) && (int) $account === $accountId && $held === $right && $scope !== '') {
                $units[] = (int) $scope;
            }
        }
        sort($units);
        return array_values(array_unique($units));
    }

    private function owns(string $right): bool
    {
        return $this->own === [] || in_array($right, $this->own, true);
    }
}
