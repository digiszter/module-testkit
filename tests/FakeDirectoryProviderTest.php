<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit\Tests;

use PHPUnit\Framework\TestCase;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryAccount;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryGroup;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryMember;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryProvider;
use SchoolOs\ModuleApi\ExternalDirectory\DirectoryRefusal;
use SchoolOs\ModuleApi\ExternalDirectory\NewAccount;
use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\Integration\Outcome;
use SchoolOs\ModuleTestkit\DirectoryConformance;
use SchoolOs\ModuleTestkit\FakeDirectoryProvider;

/** The in-memory directory keeps the port's rules, and the conformance check sees an adapter that does not. */
final class FakeDirectoryProviderTest extends TestCase
{
    public function testTheFakeConformsWithEveryCapabilityAndWithNone(): void
    {
        foreach ([FakeDirectoryProvider::NUMERIC, FakeDirectoryProvider::UUID] as $ids) {
            $full = new FakeDirectoryProvider(ids: $ids);
            $this->assertSame([], DirectoryConformance::problems($full, $full->capabilities, 'example.org'), $ids);
            $this->assertSame([], $full->accounts, 'it deletes what it made');
            $this->assertCount(2, $full->passwordResets, 'the first password and one reset');
        }
        $readOnly = new FakeDirectoryProvider([]);
        $this->assertSame([], DirectoryConformance::problems($readOnly, [], 'example.org'));
        $noDelete = new FakeDirectoryProvider([DirectoryProvider::ACCOUNTS]);
        $this->assertSame([], DirectoryConformance::problems($noDelete, $noDelete->capabilities, 'example.org'));
        $this->assertTrue(array_values($noDelete->accounts)[0]->suspended, 'without delete it leaves the account suspended');
    }

    public function testTheTwoIdFormsDiffer(): void
    {
        $numeric = (new FakeDirectoryProvider())->seed('a@example.org');
        $uuid = (new FakeDirectoryProvider(ids: FakeDirectoryProvider::UUID))->seed('a@example.org');
        $this->assertMatchesRegularExpression('/^1\d{20}$/', $numeric->id);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-a[0-9a-f]{3}-[0-9a-f]{12}$/', $uuid->id);
    }

    public function testAnAddressGivenToANewAccountIsAnotherId(): void
    {
        $directory = new FakeDirectoryProvider();
        $old = $directory->seed('kollega@example.org');
        $new = $directory->recreate('kollega@example.org');
        $this->assertNotSame($old->id, $new->id);
        $this->assertNull($directory->accountById($old->id));
        $this->assertSame($new->id, $directory->account('kollega@example.org')?->id);
        $this->expectExceptionObject(new DirectoryRefusal(DirectoryRefusal::GONE, 'no account of that id'));
        $directory->suspend($old);
    }

    public function testProtectedGuestAndOutsideAccountsAreNeverWritten(): void
    {
        $directory = new FakeDirectoryProvider();
        $admin = $directory->seed('admin@example.org', admin: true);
        $guest = $directory->seed('vendeg@partner.example.net', guest: true);
        $outsider = new DirectoryAccount('x-1', 'someone@outside.example.net');
        $this->assertNull($directory->account('vendeg@partner.example.net'), 'an address outside the organisation is not read');
        $this->assertSame($guest->id, $directory->accountById($guest->id)?->id, 'by its id the guest is listed, marked');
        foreach ([[$admin, DirectoryRefusal::PROTECTED], [$guest, DirectoryRefusal::FORBIDDEN], [$outsider, DirectoryRefusal::GONE]] as [$account, $reason]) {
            foreach (['suspend', 'reactivate', 'delete'] as $method) {
                try {
                    $directory->{$method}($account);
                    $this->assertSame([DirectoryRefusal::GONE, 'delete'], [$reason, $method], "$method of {$account->address}");
                } catch (DirectoryRefusal $refusal) {
                    $this->assertSame($reason, $refusal->reason, "$method of {$account->address}");
                }
            }
        }
        $this->assertSame([], $directory->passwordResets);
    }

    public function testGroupsKeepDirectMembersAndOutsideAddressesOnlyWhereAllowed(): void
    {
        $directory = new FakeDirectoryProvider();
        $directory->seed('tanar@example.org');
        $nested = $directory->seedGroup('nested@example.org', ['tanar@example.org']);
        $teachers = $directory->seedGroup('tanarok@example.org', ['tanar@example.org', 'nested@example.org', 'kulso@elsewhere.example.net']);
        $this->assertSame([DirectoryMember::ACCOUNT, DirectoryMember::GROUP, DirectoryMember::EXTERNAL],
            array_map(static fn (DirectoryMember $m): string => $m->kind, $directory->members($teachers)));
        $this->assertSame($nested->id, $directory->members($teachers)[1]->id);
        $this->assertNull($directory->group('tanarok@elsewhere.example.net'));
        try {
            $directory->addMember($teachers, 'szulo@elsewhere.example.net');
            $this->fail('an outside member needs a group allowing them');
        } catch (DirectoryRefusal $refusal) {
            $this->assertSame(DirectoryRefusal::FORBIDDEN, $refusal->reason);
        }
        $parents = $directory->createGroup(new DirectoryGroup('9a-szulok@example.org', '9.A szülők', externalMembers: true));
        $this->assertTrue($directory->addMember($parents, 'szulo@elsewhere.example.net'));
        $renamed = $directory->updateGroup(new DirectoryGroup('9a-szulok@example.org', '9.A szülői lista', 'leírás', id: $parents->id));
        $this->assertSame(['9.A szülői lista', true], [$renamed->name, $renamed->externalMembers], 'a null setting keeps the stored one');
        try {
            $directory->createGroup(new DirectoryGroup('tanar@example.org'));
            $this->fail('an account\'s address is taken for a group too');
        } catch (DirectoryRefusal $refusal) {
            $this->assertSame(DirectoryRefusal::EXISTS, $refusal->reason);
        }
        try {
            $directory->members(new DirectoryGroup('nincs@example.org'));
            $this->fail('no such group');
        } catch (DirectoryRefusal $refusal) {
            $this->assertSame(DirectoryRefusal::GONE, $refusal->reason);
        }
    }

    public function testAFailureBeforeOrAfterTheWrite(): void
    {
        $directory = new FakeDirectoryProvider();
        $account = $directory->seed('diak@example.org');
        $lost = new OutboundFailure(Outcome::uncertain('no answer'));
        $directory->fail('delete', $lost, afterWrite: true);
        try {
            $directory->delete($account);
            $this->fail('the answer was lost');
        } catch (\Throwable $e) {
            $this->assertInstanceOf(OutboundFailure::class, $e);
            $this->assertSame(Outcome::UNCERTAIN, $e->outcome->kind);
        }
        $this->assertNull($directory->accountById($account->id), 'the delete happened');
        $other = $directory->seed('masik@example.org');
        $directory->fail('resetPassword', new OutboundFailure(Outcome::transient('busy', 5)));
        try {
            $directory->resetPassword($other, 'Sample-Password-1');
            $this->fail('busy');
        } catch (\Throwable $e) {
            $this->assertInstanceOf(OutboundFailure::class, $e);
            $this->assertSame(Outcome::TRANSIENT, $e->outcome->kind);
        }
        $this->assertSame([], $directory->passwordResets, 'nothing happened');
        $this->assertSame(['delete '.$account->id, 'accountById '.$account->id, 'resetPassword '.$other->id], $directory->calls);
        $this->assertSame([], $directory->search('', 5));
        $this->assertSame([$other->id], array_map(static fn (DirectoryAccount $a): string => $a->id, $directory->search('MASIK', 5)));
        $this->expectException(DirectoryRefusal::class);
        $directory->create(new NewAccount('masik@example.org', 'Minta', 'Másik'), 'Sample-Password-2');
    }

    public function testTheConformanceSeesABrokenAdapter(): void
    {
        $sloppy = new class (new FakeDirectoryProvider()) implements DirectoryProvider {
            public function __construct(private FakeDirectoryProvider $inner)
            {
            }

            public function account(string $address): ?DirectoryAccount
            {
                return $this->inner->account($address);
            }

            public function accountById(string $id): ?DirectoryAccount
            {
                return $this->inner->accountById($id);
            }

            public function search(string $text, int $limit): array
            {
                return $this->inner->search($text, $limit);
            }

            public function create(NewAccount $account, #[\SensitiveParameter] string $password): DirectoryAccount
            {
                // takes over a taken address instead of refusing it
                return $this->inner->account($account->address) ?? $this->inner->create($account, $password);
            }

            public function suspend(DirectoryAccount $account): DirectoryAccount
            {
                // by the address, not by the id
                $current = $this->inner->account($account->address);
                return $current === null ? $account : $this->inner->suspend($current);
            }

            public function reactivate(DirectoryAccount $account): DirectoryAccount
            {
                return $this->inner->reactivate($account);
            }

            public function resetPassword(DirectoryAccount $account, #[\SensitiveParameter] string $password, bool $changeAtNextLogin = true): void
            {
                $this->inner->resetPassword($account, $password, $changeAtNextLogin);
            }

            public function delete(DirectoryAccount $account): void
            {
                $this->inner->delete($account);
            }

            public function group(string $address): ?DirectoryGroup
            {
                return $this->inner->group($address);
            }

            public function members(DirectoryGroup $group): array
            {
                return $this->inner->members($group);
            }

            public function createGroup(DirectoryGroup $group): DirectoryGroup
            {
                return $this->inner->createGroup($group);
            }

            public function updateGroup(DirectoryGroup $group): DirectoryGroup
            {
                return $this->inner->updateGroup($group);
            }

            public function addMember(DirectoryGroup $group, string $address): bool
            {
                $this->inner->addMember($group, $address);
                return true;
            }

            public function removeMember(DirectoryGroup $group, string $address): bool
            {
                return $this->inner->removeMember($group, $address);
            }
        };
        $this->assertSame([
            'a create of a taken address is refused (exists), the account unchanged',
            'a write by an id no more there is gone, not done on the address',
            'a member added is one direct account member with its id, and an add again is false',
        ], DirectoryConformance::problems($sloppy, DirectoryProvider::CAPABILITIES, 'example.org'));
    }
}
