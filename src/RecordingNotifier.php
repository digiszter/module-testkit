<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Notification\Letter;
use SchoolOs\ModuleApi\Notification\StaffNotifier;

/** The staff notifier port that only records what it was asked to send. */
final class RecordingNotifier implements StaffNotifier
{
    /** @var list<array{code:string,event:string,account:int,letter:Letter}> */
    public array $sent = [];

    /** @var list<array{code:string,event:string,letter:Letter}> the samples sent to the test address */
    public array $samples = [];

    /** The test address the samples go to ('' : none set, nothing goes). */
    public string $testAddress = 'test@example.org';

    public function notify(string $code, string $event, int $accountId, Letter $letter): bool
    {
        $this->sent[] = ['code' => $code, 'event' => $event, 'account' => $accountId, 'letter' => $letter];
        return true;
    }

    /** @var list<array{code:string,event:string,letter:Letter}> the notifications to a setting's address */
    public array $addressed = [];

    public function notifyAddressee(string $code, string $event, Letter $letter): bool
    {
        $this->addressed[] = ['code' => $code, 'event' => $event, 'letter' => $letter];
        return true;
    }

    public function toTestAddress(string $code, string $event, Letter $letter): string
    {
        if ($this->testAddress !== '') {
            $this->samples[] = ['code' => $code, 'event' => $event, 'letter' => $letter];
        }
        return $this->testAddress;
    }

    /** @var list<array{code:string,account:int}> the accounts whose notifications of the code were switched on */
    public array $subscribed = [];

    public function subscribe(string $code, int $accountId): void
    {
        $this->subscribed[] = ['code' => $code, 'account' => $accountId];
    }
}
