<?php

declare(strict_types=1);

namespace Fixture\Clean;

use Psr\Log\LoggerInterface;
use SchoolOs\ModuleApi\Data\Database;
use SchoolOs\ModuleApi\Manifest;
use SchoolOs\ModuleApi\Module;
use SchoolOs\ModuleApi\Registrar;

final class CleanModule implements Module
{
    public function __construct(private readonly ?Database $db = null, private readonly ?LoggerInterface $log = null)
    {
    }

    public function manifest(): Manifest
    {
        return new Manifest('fixture_clean', ['fixture_clean_rows']);
    }

    public function register(Registrar $registrar): void
    {
    }

    /** @return list<array<string,mixed>> */
    public function rows(): array
    {
        $this->log?->info('reading');
        $when = new \DateTimeImmutable();
        return $this->db?->fetchAll('WITH old AS (SELECT id FROM fixture_clean_rows WHERE created_at < ?)
            SELECT r.id, EXTRACT(YEAR FROM r.created_at) AS y FROM fixture_clean_rows r, old WHERE old.id = r.id', [$when->format('Y-m-d')]) ?? [];
    }
}
