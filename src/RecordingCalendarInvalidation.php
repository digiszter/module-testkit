<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Calendar\CalendarInvalidation;

/** The calendar invalidation port that only records the days it was told about (each once, in order). */
final class RecordingCalendarInvalidation implements CalendarInvalidation
{
    /** @var list<string> */
    public array $days = [];

    public function changed(array $days): void
    {
        foreach ($days as $day) {
            if ($day !== '' && !in_array($day, $this->days, true)) {
                $this->days[] = $day;
            }
        }
    }
}
