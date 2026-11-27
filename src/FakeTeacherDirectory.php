<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Directory\Teacher;
use SchoolOs\ModuleApi\Directory\TeacherDirectory;

/** The teacher registry port on a fixed list of teachers (ordered by name, then id); those who left by id. */
final class FakeTeacherDirectory implements TeacherDirectory
{
    /** @var array<string,Teacher> */
    private array $teachers = [];

    /**
     * @param list<Teacher> $teachers
     * @param list<string> $left
     * @param array<string,list<string>> $subjects subject → its teachers' ids
     */
    public function __construct(array $teachers, private readonly array $left = [], private readonly array $subjects = [])
    {
        usort($teachers, static fn (Teacher $a, Teacher $b): int => [$a->name, $a->id] <=> [$b->name, $b->id]);
        foreach ($teachers as $teacher) {
            $this->teachers[$teacher->id] = $teacher;
        }
    }

    public function selectable(array $keep = []): array
    {
        return array_values(array_filter($this->teachers,
            fn (Teacher $teacher): bool => !in_array($teacher->id, $this->left, true) || in_array($teacher->id, $keep, true)));
    }

    public function byIds(array $ids): array
    {
        return array_filter($this->teachers, static fn (Teacher $teacher): bool => in_array($teacher->id, $ids, true));
    }

    public function find(string $id): ?Teacher
    {
        return $this->teachers[$id] ?? null;
    }

    public function teachersOfSubject(string $subject): array
    {
        return $this->subjects[$subject] ?? [];
    }
}
