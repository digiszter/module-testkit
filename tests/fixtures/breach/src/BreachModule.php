<?php

declare(strict_types=1);

namespace Fixture\Breach;

use SampleHost\Core\Database\Db;
use SchoolOs\ModuleApi\Manifest;
use SchoolOs\ModuleApi\Module;
use SchoolOs\ModuleApi\Registrar;

final class BreachModule implements Module
{
    public function manifest(): Manifest
    {
        return new Manifest('fixture_breach', ['fixture_breach_rows']);
    }

    public function register(Registrar $registrar): void
    {
    }

    public function rows(Db $db): int
    {
        \SampleHost\Core\Auth\Session::start();
        if ($db instanceof \Monolog\Logger) {
            return 0;
        }
        \SampleHost\helper();
        return count($db->fetchAll('SELECT f.id FROM fixture_breach_rows f JOIN tanarok t ON t.id = f.teacher_id'))
            + count($db->fetchAll('SELECT f.id FROM fixture_breach_rows f, felhasznalok u WHERE u.id = f.user_id'))
            + count($db->fetchAll('SELECT f.id FROM (fixture_breach_rows f, diakok d) WHERE d.id = f.student_id'));
    }
}
