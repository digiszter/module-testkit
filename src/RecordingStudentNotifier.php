<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Notification\StudentLetter;
use SchoolOs\ModuleApi\Notification\StudentNotifier;

/** The student notifier port that only records what it was asked to send (and answers `$delivers`). */
final class RecordingStudentNotifier implements StudentNotifier
{
    /** @var list<array{student:string,channel:string,letter:StudentLetter}> */
    public array $sent = [];

    public function __construct(private readonly string $portalUrl = 'https://diak.minta.example', private readonly bool $delivers = true)
    {
    }

    public function deliver(string $studentId, string $channel, StudentLetter $letter): bool
    {
        $this->sent[] = ['student' => $studentId, 'channel' => $channel, 'letter' => $letter];
        return $this->delivers;
    }

    public function portalUrl(string $path): string
    {
        return $this->portalUrl.'/'.ltrim($path, '/');
    }
}
