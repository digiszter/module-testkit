<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Module;
use SchoolOs\ModuleApi\Settings\Setting;
use SchoolOs\ModuleApi\Settings\Settings;

/** A module's settings as the host gives them: the registered keys, a value given here or the registered default. */
final class FakeSettings implements Settings
{
    /**
     * @param array<string,Setting> $registered
     * @param array<string,mixed> $values
     */
    public function __construct(private readonly array $registered, private readonly array $values = [])
    {
    }

    /** @param array<string,mixed> $values */
    public static function of(Module $module, array $values = []): self
    {
        return new self(RecordingRegistrar::of($module)->settings, $values);
    }

    public function get(string $name): mixed
    {
        $setting = $this->registered[$name] ?? throw new \OutOfBoundsException("No setting $name is registered");
        return array_key_exists($name, $this->values) ? $this->values[$name] : $setting->default;
    }

    public function integer(string $name): int
    {
        $value = $this->get($name);
        return is_int($value) ? $value : throw new \UnexpectedValueException("$name is not an integer");
    }

    public function string(string $name): string
    {
        $value = $this->get($name);
        return is_string($value) ? $value : throw new \UnexpectedValueException("$name is not a string");
    }

    public function boolean(string $name): bool
    {
        $value = $this->get($name);
        return is_bool($value) ? $value : throw new \UnexpectedValueException("$name is not a boolean");
    }
}
