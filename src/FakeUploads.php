<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Files\UploadedFile;
use SchoolOs\ModuleApi\Files\Uploads;
use SchoolOs\ModuleApi\InvalidInput;

/** The uploads port on given files (field → files); the count and extension rules are checked like the host's. */
final class FakeUploads implements Uploads
{
    /** @param array<string,list<UploadedFile>> $files */
    public function __construct(private readonly array $files = [], private readonly bool $tooLarge = false)
    {
    }

    public function files(string $field, string $what, int $maxBytes, array $extensions = [], int $maxCount = 10): array
    {
        $files = $this->files[$field] ?? [];
        if (count($files) > $maxCount) {
            throw new InvalidInput("Legfeljebb $maxCount fájl tölthető fel.");
        }
        foreach ($files as $file) {
            if ($file->size > $maxBytes || ($extensions !== [] && !in_array($file->extension, $extensions, true))) {
                throw new InvalidInput("A(z) {$file->name} nem tölthető fel.");
            }
        }
        return $files;
    }

    public function tooLarge(): bool
    {
        return $this->tooLarge;
    }
}
