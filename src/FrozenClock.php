<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use Psr\Clock\ClockInterface;

/** A PSR-20 clock standing at one moment (a test moves it). */
final class FrozenClock implements ClockInterface
{
    public function __construct(private \DateTimeImmutable $now)
    {
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function moveTo(\DateTimeImmutable $now): void
    {
        $this->now = $now;
    }
}
