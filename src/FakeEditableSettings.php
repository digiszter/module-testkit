<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\InvalidInput;
use SchoolOs\ModuleApi\Module;
use SchoolOs\ModuleApi\Settings\EditableSettings;
use SchoolOs\ModuleApi\Settings\Field;

/**
 * The editable settings port in memory: the module's registered fields, their defaults, the saved values, and the
 * module's own state in the same store ({@see stored()}, {@see set()}, {@see claim()}, {@see remove()}).
 */
final class FakeEditableSettings implements EditableSettings
{
    /**
     * @param array<string,Field> $fields
     * @param array<string,string> $values
     */
    public function __construct(private readonly array $fields, private array $values = [])
    {
    }

    /** @param array<string,string> $values */
    public static function of(Module $module, array $values = []): self
    {
        return new self(RecordingRegistrar::of($module)->editableFields(), $values);
    }

    public function get(string $key): string
    {
        return $this->values[$key] ?? (isset($this->fields[$key]) ? $this->fields[$key]->default : '');
    }

    public function isOn(string $key): bool
    {
        return $this->get($key) === '1';
    }

    public function integer(string $key): int
    {
        return (int) $this->get($key);
    }

    public function save(array $values, ?int $accountId = null): array
    {
        $next = [];
        foreach ($values as $key => $value) {
            $field = $this->fields[$key] ?? throw new \OutOfBoundsException("No editable setting $key is registered");
            $value = trim((string) $value);
            $next[$key] = match ($field->type) {
                Field::TOGGLE => $value === '' || $value === '0' ? '0' : '1',
                Field::EMAIL => $value === '' || filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : throw new InvalidInput("{$field->label}: nem e-mail-cím."),
                Field::NUMBER => preg_match('/^-?\d+$/', $value) === 1 && (int) $value >= $field->min && (int) $value <= $field->max
                    ? $value : throw new InvalidInput("{$field->label}: {$field->min} és {$field->max} közötti egész szám."),
                Field::DATE => $value === '' || self::isDate($value) ? $value : throw new InvalidInput("{$field->label}: nem dátum (ÉÉÉÉ-HH-NN)."),
                Field::TIME => $value === '' || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value
                    : throw new InvalidInput("{$field->label}: nem időpont (ÓÓ:PP)."),
                Field::GRADES => $value === '' || preg_match('/^\d+(-\d+)?(,\d+(-\d+)?)*$/', $value) === 1 ? $value
                    : throw new InvalidInput("{$field->label}: évfolyamok, pl. 7-9,11."),
                Field::CHOICE => $value === '' || $field->optionsFrom !== null || array_key_exists($value, $field->options) ? $value
                    : throw new InvalidInput("{$field->label}: nincs ilyen választás."),
                default => $value,
            };
        }
        $changed = array_keys(array_filter($next, fn (string $value, string $key): bool => $value !== $this->get($key), ARRAY_FILTER_USE_BOTH));
        $this->values = $next + $this->values;
        return $changed;
    }

    public function stored(string $key): ?string
    {
        return $this->values[$key] ?? null;
    }

    public function set(string $key, string $value, ?int $accountId = null): void
    {
        $this->values[$key] = $value;
    }

    public function claim(string $key, string $value, ?int $accountId = null): bool
    {
        if (array_key_exists($key, $this->values)) {
            return false;
        }
        $this->values[$key] = $value;
        return true;
    }

    public function remove(string $key): void
    {
        unset($this->values[$key]);
    }

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
