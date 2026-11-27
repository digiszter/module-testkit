<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Files\FileStore;

/** The file store port in a directory of the test's choice (a fresh temporary one by default). */
final class TempFileStore implements FileStore
{
    private readonly string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? sys_get_temp_dir().'/module-files-'.bin2hex(random_bytes(6));
    }

    public function directory(): string
    {
        return $this->directory;
    }
}
