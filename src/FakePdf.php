<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Documents\Pdf;

/** The PDF port without a PDF engine: it keeps the documents, and the „PDF” is a marker line and the HTML itself. */
final class FakePdf implements Pdf
{
    public const MARKER = "%PDF-fake\n";

    /** @var list<array{html:string,landscape:bool}> */
    public array $documents = [];

    public function fromHtml(string $html, bool $landscape = false): string
    {
        $this->documents[] = ['html' => $html, 'landscape' => $landscape];
        return self::MARKER.$html;
    }
}
