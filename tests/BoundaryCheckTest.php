<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit\Tests;

use PHPUnit\Framework\TestCase;
use SchoolOs\ModuleTestkit\BoundaryCheck;
use SchoolOs\ModuleTestkit\BoundaryCheckRules;

/** The boundary check on two made-up packages: one keeping the rules, one breaking each of them. */
final class BoundaryCheckTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        spl_autoload_register(static function (string $class): void {
            foreach (['Fixture\\Clean\\' => 'clean', 'Fixture\\Breach\\' => 'breach'] as $namespace => $directory) {
                if (str_starts_with($class, $namespace)) {
                    $file = __DIR__."/fixtures/$directory/src/".str_replace('\\', '/', substr($class, strlen($namespace))).'.php';
                    if (is_file($file)) {
                        require $file;
                    }
                }
            }
        });
    }

    public function testAPackageKeepingTheRulesHasNoBreach(): void
    {
        $this->assertSame([], BoundaryCheck::package(__DIR__.'/fixtures/clean'));
    }

    public function testEveryBreachIsFoundWithItsLine(): void
    {
        $problems = BoundaryCheck::package(__DIR__.'/fixtures/breach');

        $expected = [
            'src/BreachModule.php:23: uses SampleHost\\Core\\Database\\Db',
            'src/BreachModule.php:25: uses SampleHost\\Core\\Auth\\Session',
            'src/BreachModule.php:26: uses Monolog\\Logger',
            'src/BreachModule.php:29: calls the function SampleHost\\helper',
            'src/BreachModule.php:30: its SQL names the table tanarok',
            'src/BreachModule.php:31: its SQL names the table felhasznalok',
            'src/BreachModule.php:32: its SQL names the table diakok',
            'src/views/list.php:5: uses SampleHost\\Core\\View\\AppShell',
        ];
        foreach ($expected as $start) {
            $this->assertCount(1, array_filter($problems, static fn (string $p): bool => str_starts_with($p, $start)), "$start\n".implode("\n", $problems));
        }
        $this->assertCount(count($expected), $problems, implode("\n", $problems));
    }

    public function testTheTablesOfAnSqlText(): void
    {
        $this->assertSame(['notes', 'tags'], BoundaryCheckRules::tables('SELECT n.id FROM `notes` n LEFT JOIN tags t ON t.note = n.id'));
        $this->assertSame(['notes'], BoundaryCheckRules::tables('INSERT INTO notes (title) VALUES (?)'));
        $this->assertSame(['notes'], BoundaryCheckRules::tables("UPDATE notes SET title = ? WHERE id = ?"));
        $this->assertSame(['notes'], BoundaryCheckRules::tables('SELECT EXTRACT(YEAR FROM created_at) FROM notes'));
        $this->assertSame([], BoundaryCheckRules::tables('Selected from the list'), 'no SQL statement');
        $this->assertSame(['owned', 'users'], BoundaryCheckRules::tables('SELECT * FROM owned, users'), 'a comma-separated FROM list');
        $this->assertSame(['owned', 'users', 'tags'], BoundaryCheckRules::tables('SELECT * FROM `owned` o, users AS u, tags WHERE u.id IN (1, 2) ORDER BY o.id, u.id'));
        $this->assertSame(['owned', 'users'], BoundaryCheckRules::tables('UPDATE owned o, users u SET o.name = u.name, o.x = 1 WHERE o.id = u.id'), 'a multi-table UPDATE');
        $this->assertSame(['notes'], BoundaryCheckRules::tables('WITH recent AS (SELECT id FROM notes WHERE id > ?) SELECT * FROM recent'), 'a CTE is no table');
        $this->assertSame(['tags', 'notes'], BoundaryCheckRules::tables(
            'WITH RECURSIVE tree (id) AS (SELECT id FROM tags UNION ALL SELECT t.id FROM tree t), latest AS (SELECT id FROM notes) SELECT * FROM tree, latest'));
        $this->assertSame(['notes', 'users'], BoundaryCheckRules::tables('SELECT d.n FROM (SELECT COUNT(*) AS n FROM notes) d, users'), 'a derived table');
        $this->assertSame(['notes'], BoundaryCheckRules::tables('SELECT * FROM notes LIMIT 10, 20'));
        $this->assertSame(['owned', 'users'], BoundaryCheckRules::tables('SELECT * FROM (owned, users)'), 'a parenthesised FROM list');
        $this->assertSame(['owned', 'users', 'tags'], BoundaryCheckRules::tables('SELECT * FROM ((owned o, users u), tags t) WHERE (o.id = u.id)'));
        $this->assertSame(['owned', 'users', 'tags'], BoundaryCheckRules::tables('SELECT * FROM owned, (users u JOIN tags t ON (t.user = u.id))'));
        $this->assertSame(['owned', 'users'], BoundaryCheckRules::tables('UPDATE (owned o, users u) SET o.name = COALESCE(u.name, (o.name)) WHERE o.id = u.id'));
        $this->assertSame(['notes'], BoundaryCheckRules::tables('SELECT TRIM((title)), SUBSTRING((title) FROM 2) FROM notes WHERE id IN ((1), (2))'),
            'a parenthesised argument of a function is no table list');
    }
}
