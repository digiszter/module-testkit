<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

/** The rules of {@see BoundaryCheck}: what is PHP's own, what is allowed, and the tables an SQL text names. */
final class BoundaryCheckRules
{
    /** @return list<string> the namespaces every module may use */
    public static function allowedPrefixes(): array
    {
        return ['SchoolOs\\ModuleApi\\', 'Psr\\'];
    }

    /** A global class, interface, trait or enum PHP itself defines. */
    public static function isPhpClass(string $name): bool
    {
        $name = ltrim($name, '\\');
        if (!class_exists($name) && !interface_exists($name) && !trait_exists($name) && !enum_exists($name)) {
            return false;
        }
        return (new \ReflectionClass($name))->isInternal();
    }

    /** A global function PHP itself defines. */
    public static function isPhpFunction(string $name): bool
    {
        return function_exists($name) && (new \ReflectionFunction($name))->isInternal();
    }

    /** An identifier, optionally in backticks; its name is the group `name`. */
    private const NAME = '`?(?<name>[A-Za-z_][A-Za-z0-9_]*)`?';

    /** A table with an optional alias (`notes n`, `notes AS n`): an item of a FROM or a multi-table UPDATE list. */
    private const ITEM = '`?[A-Za-z_][A-Za-z0-9_]*`?(?:\s+(?:AS\s+)?`?[A-Za-z_][A-Za-z0-9_]*`?)?';

    /** What a subquery is replaced with in its statement: the name of no table. */
    private const SUBQUERY = '__subquery';

    /**
     * The tables an SQL text names: after FROM and UPDATE (each item of a comma-separated list), JOIN and INTO, in its
     * subqueries too (none when the text is no SQL statement). The names of the statement's common table expressions
     * (WITH) are none.
     *
     * @return list<string>
     */
    public static function tables(string $text): array
    {
        if (preg_match('/^\s*(SELECT|INSERT|UPDATE|DELETE|REPLACE|WITH)\b/i', $text) !== 1) {
            return [];
        }
        $ctes = array_map('strtolower', self::commonTableExpressions($text));
        // the parenthesised parts, innermost first: a subquery is read on its own and stands as one name in its
        // statement (`FROM (SELECT …) d, users`); a group of table references (after FROM, JOIN, UPDATE, an opening
        // parenthesis or a comma: `FROM (owned, users)`, `FROM ((a, b), c)`) is unwrapped; any other part (a function's
        // arguments such as EXTRACT(… FROM …), a column list, an IN list, a condition) names no table
        $tables = [];
        while (preg_match('/\(([^()]*)\)/', $text, $m, PREG_OFFSET_CAPTURE) === 1) {
            if (preg_match('/^\s*(SELECT|WITH)\b/i', $m[1][0]) === 1) {
                $tables = [...$tables, ...self::named($m[1][0])];
                $replacement = ' '.self::SUBQUERY.' ';
            } elseif (preg_match('/(?:\b(?:FROM|JOIN|UPDATE)|[(,])\s*$/i', substr($text, 0, $m[0][1])) === 1) {
                $replacement = ' '.$m[1][0].' ';
            } else {
                $replacement = ' ';
            }
            $text = substr_replace($text, $replacement, $m[0][1], strlen($m[0][0]));
        }
        $tables = [...$tables, ...self::named($text)];
        return array_values(array_unique(array_filter($tables, static fn (string $table): bool => !in_array(strtolower($table),
            ['dual', self::SUBQUERY, ...$ctes], true))));
    }

    /**
     * The names in a statement without parentheses, in order: each item of a FROM or UPDATE list, after JOIN and INTO.
     *
     * @return list<string>
     */
    private static function named(string $text): array
    {
        $found = [];
        preg_match_all('/\b(?:FROM|UPDATE)\s+(?<list>'.self::ITEM.'(?:\s*,\s*'.self::ITEM.')*)/i', $text, $lists, PREG_OFFSET_CAPTURE);
        foreach ($lists['list'] as [$list, $offset]) {
            foreach (explode(',', $list) as $i => $item) {
                $found[] = [$offset + $i, preg_match('/'.self::NAME.'/', $item, $m) === 1 ? $m['name'] : trim($item)];
            }
        }
        preg_match_all('/\b(?:JOIN|INTO)\s+'.self::NAME.'/i', $text, $singles, PREG_OFFSET_CAPTURE);
        foreach ($singles['name'] as [$name, $offset]) {
            $found[] = [$offset, $name];
        }
        usort($found, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        return array_column($found, 1);
    }

    /**
     * The names a statement starting with WITH gives its common table expressions (`WITH [RECURSIVE] a AS (…), b (x) AS (…)`).
     *
     * @return list<string>
     */
    private static function commonTableExpressions(string $text): array
    {
        if (preg_match('/^\s*WITH\b/i', $text) !== 1) {
            return [];
        }
        preg_match_all('/(?:^\s*WITH(?:\s+RECURSIVE)?|,)\s*'.self::NAME.'\s*(?:\([^()]*\)\s*)?AS\s*\(/i', $text, $m);
        return $m['name'];
    }
}
