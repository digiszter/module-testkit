<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Directory\NameMatcher;

/**
 * A plain name matcher: the same name (case and accents aside), or every word of the typed name in the person's name;
 * a suggestion shares the first word (the surname). The host's matcher is looser (titles, hyphens, misspellings).
 */
final class FakeNameMatcher implements NameMatcher
{
    public function find(string $name, array $people): array
    {
        $exact = array_keys(array_filter($people, static fn (string $person): bool => self::key($person) === self::key($name)));
        if ($exact !== []) {
            return $exact;
        }
        $words = self::words($name);
        return $words === [] ? [] : array_keys(array_filter($people, static fn (string $person): bool => array_diff($words, self::words($person)) === []));
    }

    public function suggest(string $name, array $people, int $max = 3): array
    {
        $surname = self::words($name)[0] ?? null;
        return $surname === null ? [] : array_slice(array_keys(array_filter($people, static fn (string $person): bool => (self::words($person)[0] ?? '') === $surname)), 0, $max);
    }

    private static function key(string $name): string
    {
        return implode(' ', self::words($name));
    }

    /** @return list<string> */
    private static function words(string $name): array
    {
        $plain = strtr(mb_strtolower($name), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ő' => 'o', 'ú' => 'u', 'ü' => 'u', 'ű' => 'u']);
        return array_values(array_filter(preg_split('/[\s\-.]+/u', $plain) ?: [], static fn (string $word): bool => $word !== ''));
    }
}
