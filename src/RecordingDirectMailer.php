<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Notification\Letter;
use SchoolOs\ModuleApi\Notification\DirectMailer;

/** The mailer port that only records what it was asked to queue. */
final class RecordingDirectMailer implements DirectMailer
{
    /** @var list<array{kind:string,address:string,letter:Letter,replyTo:string}> */
    public array $queued = [];

    public function queue(string $kind, string $address, Letter $letter, string $replyTo = ''): bool
    {
        $this->queued[] = ['kind' => $kind, 'address' => $address, 'letter' => $letter, 'replyTo' => $replyTo];
        return true;
    }

    /** @var list<array{kind:string,address:string,letter:Letter,replyTo:string,logSubject:string}> */
    public array $sent = [];

    public function send(string $kind, string $address, Letter $letter, string $replyTo = '', string $logSubject = ''): bool
    {
        $this->sent[] = ['kind' => $kind, 'address' => $address, 'letter' => $letter, 'replyTo' => $replyTo, 'logSubject' => $logSubject];
        return true;
    }
}
