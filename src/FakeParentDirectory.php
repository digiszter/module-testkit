<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Directory\Guardian;
use SchoolOs\ModuleApi\Directory\ParentDirectory;
use SchoolOs\ModuleApi\Directory\StudentDirectory;

/**
 * The parent directory port on a fixed list of parents (ordered by name, then id) and their links to students (the
 * relation `anya`, `apa` or `gondviselo`); the children's grades come from a {@see StudentDirectory} (e.g. a
 * {@see FakeStudentDirectory}).
 */
final class FakeParentDirectory implements ParentDirectory
{
    private const RELATIONS = ['anya' => 0, 'apa' => 1, 'gondviselo' => 2];

    /** @var array<int,Guardian> */
    private array $parents = [];

    /**
     * @param list<Guardian> $parents
     * @param list<array{0:int,1:string,2?:string}> $links [parent id, student id, relation]
     */
    public function __construct(array $parents, private readonly array $links = [], private readonly ?StudentDirectory $students = null)
    {
        usort($parents, static fn (Guardian $a, Guardian $b): int => [$a->name, $a->id] <=> [$b->name, $b->id]);
        foreach ($parents as $parent) {
            $this->parents[$parent->id] = $parent;
        }
    }

    public function find(int $id): ?Guardian
    {
        return $this->parents[$id] ?? null;
    }

    public function byIds(array $ids): array
    {
        return array_values(array_filter($this->parents, static fn (Guardian $parent): bool => in_array($parent->id, $ids, true)));
    }

    public function withChildInGrades(string $email, array $grades = []): ?Guardian
    {
        $email = mb_strtolower(trim($email));
        $inGrades = $this->students === null ? [] : array_map(static fn ($student): string => $student->id, $this->students->inGrades($grades));
        foreach ($this->parents as $parent) {
            if ($email !== '' && mb_strtolower($parent->email) === $email) {
                foreach ($this->childrenOf([$parent->id])[$parent->id] ?? [] as $child) {
                    if (in_array($child, $inGrades, true)) {
                        return $parent;
                    }
                }
            }
        }
        return null;
    }

    public function ofStudents(array $studentIds): array
    {
        $rank = array_flip(array_keys($this->parents));
        $byStudent = [];
        foreach ($this->links as $link) {
            if (in_array($link[1], $studentIds, true) && isset($this->parents[$link[0]])) {
                $byStudent[$link[1]][] = [self::RELATIONS[$link[2] ?? 'gondviselo'] ?? 2, $rank[$link[0]], $this->parents[$link[0]]];
            }
        }
        return array_map(static function (array $rows): array {
            usort($rows, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            return array_map(static fn (array $row): Guardian => $row[2], $rows);
        }, $byStudent);
    }

    public function childrenOf(array $parentIds): array
    {
        $children = [];
        foreach ($this->links as $link) {
            if (in_array($link[0], $parentIds, true)) {
                $children[$link[0]][] = $link[1];
            }
        }
        foreach ($children as &$ids) {
            sort($ids);
        }
        return $children;
    }
}
