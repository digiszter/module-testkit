<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Data\Database;
use SchoolOs\ModuleApi\Data\Seats;

/**
 * The seats on the test's database (e.g. {@see PdoDatabase}): the same atomic statements as the host's; the student's
 * lock only runs the work (a test runs one request at a time). {@see $locks} records the locks asked for.
 */
final class FakeSeats implements Seats
{
    /** @var list<string> scope:student */
    public array $locks = [];

    public function __construct(private readonly Database $db)
    {
    }

    public function take(string $table, array $key, string $free = 'szabad', string $capacity = 'keret'): bool
    {
        [$where, $values] = self::where($key);
        return $this->db->execute("UPDATE `{$this->db->table($table)}` SET `$free` = `$free` - 1 WHERE $where AND `$free` > 0", $values) === 1;
    }

    public function give(string $table, array $key, int $count = 1, string $free = 'szabad', string $capacity = 'keret'): int
    {
        if ($count < 1) {
            return 0;
        }
        [$where, $values] = self::where($key);
        return $this->db->execute("UPDATE `{$this->db->table($table)}` SET `$free` = CASE WHEN `$free` + ? > `$capacity` THEN `$capacity` ELSE `$free` + ? END
            WHERE $where AND `$capacity` IS NOT NULL", [$count, $count, ...$values]);
    }

    public function withStudentLock(string $scope, string $studentId, callable $work, int $timeout = 10,
        string $message = 'A foglalási zár nem szerezhető meg.'): mixed
    {
        $this->locks[] = $scope.':'.$studentId;
        return $work();
    }

    /**
     * @param array<string,int|string> $key
     * @return array{0:string,1:list<int|string>}
     */
    private static function where(array $key): array
    {
        return [implode(' AND ', array_map(static fn (string $column): string => "`$column` = ?", array_keys($key))), array_values($key)];
    }
}
