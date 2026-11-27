<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Directory\Student;
use SchoolOs\ModuleApi\Directory\StudentDirectory;

/**
 * The student directory port on a fixed list of students (ordered by name, then id; a student with an empty class code
 * has no class this year) and the homeroom classes by teacher id.
 */
final class FakeStudentDirectory implements StudentDirectory
{
    /** @var array<string,Student> */
    private array $students = [];

    /**
     * @param list<Student> $students
     * @param array<string,list<string>> $homerooms teacher id → class codes
     */
    public function __construct(array $students, private readonly array $homerooms = [], private readonly string $schoolYear = '2026/2027')
    {
        usort($students, static fn (Student $a, Student $b): int => [$a->name, $a->id] <=> [$b->name, $b->id]);
        foreach ($students as $student) {
            $this->students[$student->id] = $student;
        }
    }

    public function schoolYear(): string
    {
        return $this->schoolYear;
    }

    public function inGrades(array $grades = []): array
    {
        return array_values(array_filter($this->students,
            static fn (Student $student): bool => $student->hasClass() && ($grades === [] || in_array($student->grade, $grades, true))));
    }

    public function everyone(): array
    {
        return array_values($this->students);
    }

    public function byIds(array $ids): array
    {
        return array_filter($this->students, static fn (Student $student): bool => in_array($student->id, $ids, true));
    }

    public function find(string $id): ?Student
    {
        return $this->students[$id] ?? null;
    }

    public function classes(array $grades = []): array
    {
        $classes = array_values(array_unique(array_map(static fn (Student $student): string => $student->classCode, $this->inGrades($grades))));
        natsort($classes);
        return array_values($classes);
    }

    public function homeroomClasses(string $teacherId): array
    {
        return $this->homerooms[$teacherId] ?? [];
    }

    public function classLabel(string $classCode): string
    {
        return preg_match('/^(\d+)([a-z]+)$/', $classCode, $m) === 1 ? $m[1].'.'.strtoupper($m[2]) : $classCode;
    }

    public function classOfSearch(string $text): ?string
    {
        $code = strtolower((string) preg_replace('/[\s.]+/', '', $text));
        return in_array($code, $this->classes(), true) ? $code : null;
    }

    public function greetingName(string $givenNames): string
    {
        return explode(' ', trim($givenNames))[0];
    }
}
