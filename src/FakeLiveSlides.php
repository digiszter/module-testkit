<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Overview\LiveSlides;
use SchoolOs\ModuleApi\Overview\LiveSlideSource;

/** The switched-on modules' live slides as given here: key → source. */
final class FakeLiveSlides implements LiveSlides
{
    /** @param array<string,LiveSlideSource> $sources */
    public function __construct(private readonly array $sources = [])
    {
    }

    public function sources(): array
    {
        return $this->sources;
    }
}
