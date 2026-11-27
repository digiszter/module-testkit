<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Auth\Actor;

/** A made-up actor: logged in with the given rights (and as a teacher of the registry), or nobody. */
final class FakeActor implements Actor
{
    /**
     * @param list<string> $rights
     */
    public function __construct(private readonly ?int $id = null, private readonly string $name = '', private readonly array $rights = [],
        private readonly ?string $teacherId = null)
    {
    }

    public static function nobody(): self
    {
        return new self();
    }

    public function isLoggedIn(): bool
    {
        return $this->id !== null;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function teacherId(): ?string
    {
        return $this->id === null ? null : $this->teacherId;
    }

    public function can(string $right): bool
    {
        return $this->id !== null && in_array($right, $this->rights, true);
    }
}
