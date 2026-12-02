<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use DateTimeImmutable;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryAccount;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryAddress;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryGroup;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryMember;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryProvider;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryRefusal;
use SchoolOs\ModuleApi\ExternalDirectory\NewAccount;

/**
 * An in-memory directory ({@see DirectoryProvider}, `core.directory` 1.0) that keeps the port's rules: the reference an
 * adapter's behaviour is compared with ({@see DirectoryConformance}), and a host's tests' provider. Per axis switchable:
 * its capabilities, its ids (`numeric`, as one provider numbers its accounts, or `uuid`, as another one: the host must
 * assume neither), its own organisation's domains. It keeps every call (`$calls`: `<method> <id or address>`) and every
 * password change (`$passwordResets`: the ids, never the password); a test changes the directory from outside
 * ({@see seed()}, {@see seedGroup()}, {@see recreate()}) and makes the next call of a method fail ({@see fail()}; with
 * `$afterWrite` the write happens first: an answer lost on its way back).
 */
final class FakeDirectoryProvider implements DirectoryProvider
{
    public const NUMERIC = 'numeric';
    public const UUID = 'uuid';

    /** @var array<string,DirectoryAccount> id → account */
    public array $accounts = [];

    /** @var array<string,DirectoryGroup> address → group */
    public array $groups = [];

    /** @var array<string,list<DirectoryMember>> group address → its direct members */
    public array $members = [];

    /** @var list<string> */
    public array $calls = [];

    /** @var list<string> the ids whose password was set, in turn */
    public array $passwordResets = [];

    /** @var array<string,list<array{0:\Throwable,1:bool}>> method → the failures queued */
    private array $failures = [];

    private int $sequence = 0;

    /**
     * @param list<string> $capabilities
     * @param list<string> $domains its own organisation's domains: an address elsewhere is not its own
     */
    public function __construct(
        public readonly array $capabilities = self::CAPABILITIES,
        private readonly string $ids = self::NUMERIC,
        private readonly array $domains = ['example.org'],
    ) {
    }

    /** The next call of `$method` throws `$error`; with `$afterWrite` its write is done first (an answer lost). */
    public function fail(string $method, \Throwable $error, bool $afterWrite = false): void
    {
        $this->failures[$method][] = [$error, $afterWrite];
    }

    /**
     * An account made outside the host (in the directory's own console); its id is given or a new one.
     *
     * @param list<string> $aliases
     */
    public function seed(string $address, string $familyName = 'Minta', string $givenName = 'Tanár', bool $suspended = false, bool $admin = false,
        bool $guest = false, array $aliases = [], ?string $id = null, ?DateTimeImmutable $created = null): DirectoryAccount
    {
        $account = new DirectoryAccount($id ?? $this->newId(), $address, $givenName, $familyName, $familyName.' '.$givenName, $aliases,
            $suspended, $admin, $guest, $created ?? new DateTimeImmutable('2026-09-01T08:00:00+02:00'));
        return $this->accounts[$account->id] = $account;
    }

    /**
     * A group made outside the host, with its direct members (an address of its own organisation is an account member if
     * there is such an account, a group member if there is such a group; any other one is external).
     *
     * @param list<string> $members
     */
    public function seedGroup(string $address, array $members = [], string $name = '', ?bool $externalMembers = null): DirectoryGroup
    {
        $group = new DirectoryGroup($address, $name, '', [], $this->newId(), $externalMembers);
        $this->groups[$group->address] = $group;
        $this->members[$group->address] = [];
        foreach ($members as $member) {
            $this->members[$group->address][] = $this->member($member);
        }
        return $group;
    }

    /**
     * The address given to a new account: the old one is deleted, a new one with another id gets the address (a
     * colleague left, a newcomer of the same name came). What the host linked to the old id is not the new account.
     */
    public function recreate(string $address): DirectoryAccount
    {
        $old = $this->find($address);
        if ($old !== null) {
            unset($this->accounts[$old->id]);
        }
        return $this->seed($address, $old->familyName ?? 'Minta', $old->givenName ?? 'Tanár');
    }

    public function account(string $address): ?DirectoryAccount
    {
        $this->call('account', $address);
        return $this->own($address) ? $this->find($address) : null;
    }

    public function accountById(string $id): ?DirectoryAccount
    {
        $this->call('accountById', $id);
        return $this->accounts[$id] ?? null;
    }

    public function search(string $text, int $limit): array
    {
        $this->supports(self::SEARCH);
        $this->call('search', $text);
        $text = strtolower(trim($text));
        $found = [];
        foreach ($this->accounts as $account) {
            $haystack = strtolower($account->name().' '.implode(' ', $account->addresses()));
            if ($text !== '' && str_contains($haystack, $text) && count($found) < max(0, $limit)) {
                $found[] = $account;
            }
        }
        return $found;
    }

    public function create(NewAccount $account, #[\SensitiveParameter] string $password): DirectoryAccount
    {
        $this->supports(self::ACCOUNTS);
        $this->ownForWrite($account->address);
        $this->call('create', $account->address);
        if ($this->find($account->address) !== null || isset($this->groups[$account->address])) {
            throw new DirectoryRefusal(DirectoryRefusal::EXISTS, 'the address is taken');
        }
        $created = $this->seed($account->address, $account->familyName, $account->givenName, created: new DateTimeImmutable());
        $this->passwordResets[] = $created->id;
        return $this->after('create', $created);
    }

    public function suspend(DirectoryAccount $account): DirectoryAccount
    {
        return $this->setSuspended('suspend', $account, true);
    }

    public function reactivate(DirectoryAccount $account): DirectoryAccount
    {
        return $this->setSuspended('reactivate', $account, false);
    }

    public function resetPassword(DirectoryAccount $account, #[\SensitiveParameter] string $password, bool $changeAtNextLogin = true): void
    {
        $this->supports(self::CREDENTIALS);
        $stored = $this->writableAccount('resetPassword', $account);
        $this->passwordResets[] = $stored->id;
        $this->after('resetPassword', $stored);
    }

    public function delete(DirectoryAccount $account): void
    {
        $this->supports(self::DELETE);
        if (!isset($this->accounts[$account->id])) {
            $this->call('delete', $account->id);
            return;
        }
        $stored = $this->writableAccount('delete', $account);
        unset($this->accounts[$stored->id]);
        $this->after('delete', $stored);
    }

    public function group(string $address): ?DirectoryGroup
    {
        $this->supports(self::GROUPS);
        $this->call('group', $address);
        $address = DirectoryAddress::normalise($address);
        if (!$this->own($address)) {
            return null;
        }
        foreach ($this->groups as $group) {
            if ($group->address === $address || in_array($address, $group->aliases, true)) {
                return $group;
            }
        }
        return null;
    }

    public function members(DirectoryGroup $group): array
    {
        $this->supports(self::GROUPS);
        $this->call('members', $group->address);
        if (!isset($this->groups[$group->address])) {
            throw new DirectoryRefusal(DirectoryRefusal::GONE, 'no such group');
        }
        return $this->members[$group->address];
    }

    public function createGroup(DirectoryGroup $group): DirectoryGroup
    {
        $this->supports(self::GROUP_WRITE);
        $this->ownForWrite($group->address);
        $this->call('createGroup', $group->address);
        if (isset($this->groups[$group->address]) || $this->find($group->address) !== null) {
            throw new DirectoryRefusal(DirectoryRefusal::EXISTS, 'the address is taken');
        }
        $created = new DirectoryGroup($group->address, $group->name, $group->description, [], $this->newId(), $group->externalMembers);
        $this->groups[$created->address] = $created;
        $this->members[$created->address] = [];
        return $this->after('createGroup', $created);
    }

    public function updateGroup(DirectoryGroup $group): DirectoryGroup
    {
        $this->supports(self::GROUP_WRITE);
        $stored = $this->writableGroup('updateGroup', $group);
        $updated = new DirectoryGroup($stored->address, $group->name, $group->description, $stored->aliases, $stored->id,
            $group->externalMembers ?? $stored->externalMembers);
        $this->groups[$updated->address] = $updated;
        return $this->after('updateGroup', $updated);
    }

    public function addMember(DirectoryGroup $group, string $address): bool
    {
        $this->supports(self::GROUP_WRITE);
        $stored = $this->writableGroup('addMember', $group);
        $member = $this->member($address);
        if ($member->kind === DirectoryMember::EXTERNAL && $stored->externalMembers !== true) {
            throw new DirectoryRefusal(DirectoryRefusal::FORBIDDEN, 'the group allows no outside members');
        }
        foreach ($this->members[$stored->address] as $existing) {
            if ($existing->address === $member->address) {
                return $this->after('addMember', false);
            }
        }
        $this->members[$stored->address][] = $member;
        return $this->after('addMember', true);
    }

    public function removeMember(DirectoryGroup $group, string $address): bool
    {
        $this->supports(self::GROUP_WRITE);
        $stored = $this->writableGroup('removeMember', $group);
        $address = DirectoryAddress::normalise($address);
        $before = count($this->members[$stored->address]);
        $this->members[$stored->address] = array_values(array_filter($this->members[$stored->address],
            static fn (DirectoryMember $member): bool => $member->address !== $address));
        return $this->after('removeMember', count($this->members[$stored->address]) < $before);
    }

    private function setSuspended(string $method, DirectoryAccount $account, bool $suspended): DirectoryAccount
    {
        $this->supports(self::ACCOUNTS);
        $stored = $this->writableAccount($method, $account);
        $changed = new DirectoryAccount($stored->id, $stored->address, $stored->givenName, $stored->familyName, $stored->displayName,
            $stored->aliases, $suspended, $stored->admin, $stored->guest, $stored->created);
        $this->accounts[$changed->id] = $changed;
        return $this->after($method, $changed);
    }

    /** The stored account a write may change: by its id, its own organisation's, not protected. */
    private function writableAccount(string $method, DirectoryAccount $account): DirectoryAccount
    {
        $this->call($method, $account->id);
        $stored = $this->accounts[$account->id] ?? null;
        if ($stored === null) {
            throw new DirectoryRefusal(DirectoryRefusal::GONE, 'no account of that id');
        }
        if ($stored->guest || !$this->own($stored->address)) {
            throw new DirectoryRefusal(DirectoryRefusal::FORBIDDEN, 'not an account of the organisation');
        }
        if ($stored->admin) {
            throw new DirectoryRefusal(DirectoryRefusal::PROTECTED, 'an administrator of the directory');
        }
        return $stored;
    }

    private function writableGroup(string $method, DirectoryGroup $group): DirectoryGroup
    {
        $this->call($method, $group->address);
        $stored = $this->groups[$group->address] ?? null;
        if ($stored === null || ($group->id !== null && $stored->id !== $group->id)) {
            throw new DirectoryRefusal(DirectoryRefusal::GONE, 'no such group');
        }
        return $stored;
    }

    private function member(string $address): DirectoryMember
    {
        $address = DirectoryAddress::normalise($address);
        $account = $this->own($address) ? $this->find($address) : null;
        if ($account !== null) {
            return new DirectoryMember($account->address, DirectoryMember::ACCOUNT, $account->id, $account->guest);
        }
        if (isset($this->groups[$address])) {
            return new DirectoryMember($address, DirectoryMember::GROUP, $this->groups[$address]->id);
        }
        return new DirectoryMember($address, DirectoryMember::EXTERNAL);
    }

    private function find(string $address): ?DirectoryAccount
    {
        $address = DirectoryAddress::normalise($address);
        foreach ($this->accounts as $account) {
            if (in_array($address, $account->addresses(), true)) {
                return $account;
            }
        }
        return null;
    }

    private function own(string $address): bool
    {
        return in_array(DirectoryAddress::domain(DirectoryAddress::normalise($address)), $this->domains, true);
    }

    private function ownForWrite(string $address): void
    {
        if (!$this->own($address)) {
            throw new DirectoryRefusal(DirectoryRefusal::FORBIDDEN, 'an address outside the organisation');
        }
    }

    private function newId(): string
    {
        $this->sequence++;
        if ($this->ids === self::UUID) {
            $hex = sha1('fake-directory|'.$this->sequence);
            return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-4'.substr($hex, 13, 3).'-a'.substr($hex, 17, 3).'-'.substr($hex, 20, 12);
        }
        return '1'.str_pad((string) $this->sequence, 20, '0', STR_PAD_LEFT);
    }

    private function supports(string $capability): void
    {
        if (!in_array($capability, $this->capabilities, true)) {
            throw new DirectoryRefusal(DirectoryRefusal::UNSUPPORTED, "no $capability capability");
        }
    }

    private function call(string $method, string $subject): void
    {
        $this->calls[] = $method.' '.$subject;
        $queued = $this->failures[$method][0] ?? null;
        if ($queued !== null && !$queued[1]) {
            array_shift($this->failures[$method]);
            throw $queued[0];
        }
    }

    /**
     * The result, or the failure queued to come after the write.
     *
     * @template T
     * @param T $result
     * @return T
     */
    private function after(string $method, mixed $result): mixed
    {
        $queued = $this->failures[$method][0] ?? null;
        if ($queued !== null) {
            array_shift($this->failures[$method]);
            throw $queued[0];
        }
        return $result;
    }
}
