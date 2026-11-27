<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Data\Database;

/** The database port on any PDO connection: an in-memory SQLite one makes a module's repository testable alone. */
final class PdoDatabase implements Database
{
    public function __construct(public readonly \PDO $pdo)
    {
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
    }

    /** A fresh in-memory SQLite database. */
    public static function sqlite(): self
    {
        return new self(new \PDO('sqlite::memory:'));
    }

    public function table(string $name): string
    {
        return $name;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        /** @var list<array<string,mixed>> */
        return $statement->fetchAll();
    }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        return $this->fetchAll($sql, $params)[0] ?? null;
    }

    public function execute(string $sql, array $params = []): int
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement->rowCount();
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    public function transaction(callable $work): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $work();
        }
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @var list<array{label:string,tables:list<string>}> the backups asked for (nothing is written) */
    public array $backups = [];

    public function backup(string $label, array $tables = []): string
    {
        $this->backups[] = ['label' => $label, 'tables' => $tables];
        return $label.'.sql.gz';
    }

    /** @var list<array{label:string,days:int}> the purges asked for (nothing is deleted) */
    public array $purges = [];

    public function purgeBackups(string $label, int $days): int
    {
        $this->purges[] = ['label' => $label, 'days' => $days];
        return 0;
    }
}
