<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\ExternalDirectory\DirectoryAccount;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryGroup;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryMember;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryProvider;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryRefusal;
use SchoolOs\ModuleApi\ExternalDirectory\NewAccount;

/**
 * The shared invariants of a `core.directory` adapter ({@see DirectoryProvider}), without a host: what a host relies on.
 * It works in the domain given (a test domain of the provider's own organisation, empty: with {@see DirectoryProvider::DELETE}
 * it deletes what it made, else it leaves the accounts suspended) and returns the rules broken, in sentences ([]: none):
 * - a read of an address outside the organisation finds nothing, and a create there is refused before any request;
 * - a created account is given back with an id, and found by its address and by its id, the same id;
 * - a create of a taken address is refused (`exists`), the existing account unchanged;
 * - suspend and reactivate are idempotent, and a write by an id no more there is `gone`;
 * - a capability not declared is `unsupported`;
 * - with groups: a member added is a direct member, an add again and a remove again are no fault (false);
 * - with delete: a deleted account is not found by its id, and a delete again is no fault.
 */
final class DirectoryConformance
{
    /**
     * @param list<string> $capabilities the capabilities the adapter declares
     * @param string $domain a test domain of the provider's own organisation
     * @param string $outside a domain outside it
     * @return list<string>
     */
    public static function problems(DirectoryProvider $provider, array $capabilities, string $domain, string $outside = 'outside.example.net'): array
    {
        $problems = [];
        $has = static fn (string $capability): bool => in_array($capability, $capabilities, true);
        $address = 'conformance.account@'.$domain;
        if ($provider->account('conformance.account@'.$outside) !== null) {
            $problems[] = 'an address outside the organisation finds nothing';
        }
        foreach (DirectoryProvider::CAPABILITIES as $capability) {
            if (!$has($capability) && !self::refused(static fn () => self::call($provider, $capability, $domain), DirectoryRefusal::UNSUPPORTED)) {
                $problems[] = "a call of the $capability capability it does not declare is unsupported";
            }
        }
        if (!$has(DirectoryProvider::ACCOUNTS)) {
            return $problems;
        }
        if (!self::refused(static fn () => $provider->create(new NewAccount('conformance.account@'.$outside, 'Teszt', 'Fiók'), 'Sample-Password-1'),
            DirectoryRefusal::FORBIDDEN)) {
            $problems[] = 'a create outside the organisation is forbidden';
        }
        $made = null;
        try {
            $made = $provider->create(new NewAccount($address, 'Teszt', 'Fiók'), 'Sample-Password-1');
            $byAddress = $provider->account($address);
            $byId = $provider->accountById($made->id);
            if ($byAddress?->id !== $made->id || $byId?->id !== $made->id || $byId->address !== $address) {
                $problems[] = 'a created account is found by its address and by its id, the same id';
            }
            if (!self::refused(static fn () => $provider->create(new NewAccount($address, 'Másik', 'Fiók'), 'Sample-Password-2'), DirectoryRefusal::EXISTS)
                || $provider->accountById($made->id)?->familyName !== 'Teszt') {
                $problems[] = 'a create of a taken address is refused (exists), the account unchanged';
            }
            $suspended = $provider->suspend($made);
            $again = $provider->suspend($made);
            if (!$suspended->suspended || !$again->suspended || $provider->accountById($made->id)?->suspended !== true) {
                $problems[] = 'a suspend is stored and a suspend again is no fault';
            }
            $reactivated = $provider->reactivate($made);
            $reactivatedAgain = $provider->reactivate($made);
            if ($reactivated->suspended || $reactivatedAgain->suspended) {
                $problems[] = 'a reactivate is stored and a reactivate again is no fault';
            }
            $stale = new DirectoryAccount('conformance-no-such-id', $address);
            if (!self::refused(static fn () => $provider->suspend($stale), DirectoryRefusal::GONE)) {
                $problems[] = 'a write by an id no more there is gone, not done on the address';
            }
            if ($has(DirectoryProvider::CREDENTIALS)) {
                $provider->resetPassword($made, 'Sample-Password-3');
            }
            if ($has(DirectoryProvider::GROUPS) && $has(DirectoryProvider::GROUP_WRITE)) {
                $problems = [...$problems, ...self::groupProblems($provider, $domain, $address)];
            }
        } catch (\Throwable $e) {
            $problems[] = 'an unexpected '.$e::class.': '.$e->getMessage();
        }
        if ($made !== null) {
            if ($has(DirectoryProvider::DELETE)) {
                $provider->delete($made);
                $provider->delete($made);
                if ($provider->accountById($made->id) !== null) {
                    $problems[] = 'a deleted account is not found by its id, and a delete again is no fault';
                }
            } else {
                $provider->suspend($made);
            }
        }
        return $problems;
    }

    /** @return list<string> */
    private static function groupProblems(DirectoryProvider $provider, string $domain, string $member): array
    {
        $problems = [];
        $address = 'conformance.group@'.$domain;
        $group = $provider->group($address) ?? $provider->createGroup(new DirectoryGroup($address, 'Conformance', 'A test group'));
        if ($group->id === null) {
            $problems[] = 'a created group has an id';
        }
        $added = $provider->addMember($group, $member);
        $addedAgain = $provider->addMember($group, $member);
        $direct = array_values(array_filter($provider->members($group), static fn (DirectoryMember $m): bool => $m->address === $member));
        if (!$added || $addedAgain || count($direct) !== 1 || $direct[0]->kind !== DirectoryMember::ACCOUNT || $direct[0]->id === null) {
            $problems[] = 'a member added is one direct account member with its id, and an add again is false';
        }
        $removed = $provider->removeMember($group, $member);
        $removedAgain = $provider->removeMember($group, $member);
        if (!$removed || $removedAgain) {
            $problems[] = 'a member removed is gone, and a remove again is false';
        }
        return $problems;
    }

    /** One call of the capability, with sample arguments. */
    private static function call(DirectoryProvider $provider, string $capability, string $domain): mixed
    {
        $account = new DirectoryAccount('conformance-capability', 'conformance.capability@'.$domain);
        $group = new DirectoryGroup('conformance.capability-group@'.$domain);
        return match ($capability) {
            DirectoryProvider::SEARCH => $provider->search('conformance', 1),
            DirectoryProvider::ACCOUNTS => $provider->suspend($account),
            DirectoryProvider::CREDENTIALS => $provider->resetPassword($account, 'Sample-Password-4'),
            DirectoryProvider::DELETE => $provider->delete($account),
            DirectoryProvider::GROUPS => $provider->group($group->address),
            default => $provider->addMember($group, $account->address),
        };
    }

    private static function refused(callable $call, string $reason): bool
    {
        try {
            $call();
        } catch (DirectoryRefusal $refusal) {
            return $refusal->reason === $reason;
        }
        return false;
    }
}
