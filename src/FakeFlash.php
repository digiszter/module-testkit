<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Http\Flash;

/** A flash in memory: a test reads {@see $messages}. */
final class FakeFlash implements Flash
{
    /** @var array<string,string> key → message */
    public array $messages = [];

    public function put(string $key, string $message): void
    {
        $this->messages[$key] = $message;
    }

    public function pull(string $key): string
    {
        $message = $this->messages[$key] ?? '';
        unset($this->messages[$key]);
        return $message;
    }
}
