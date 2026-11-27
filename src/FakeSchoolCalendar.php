<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use DateTimeImmutable;
use SchoolOs\ModuleApi\Calendar\Recurrence;
use SchoolOs\ModuleApi\Calendar\Schedule;
use SchoolOs\ModuleApi\Calendar\SchoolCalendar;

/**
 * A school calendar of the test's school days (every weekday without them) and A weeks (Monday dates; the others are B
 * weeks): a weekly item on its weekdays, a monthly one on the n-th such weekday of its first day, an every-second-month
 * one in every second month; the descriptions are short (the host's are the room booking's).
 */
final class FakeSchoolCalendar implements SchoolCalendar
{
    /**
     * @param ?list<string> $schoolDays the school days ('Y-m-d'); null: every weekday
     * @param list<string> $aWeeks the Mondays of the A weeks
     */
    public function __construct(private readonly ?array $schoolDays = null, private readonly array $aWeeks = [])
    {
    }

    public function isSchoolDay(DateTimeImmutable $day): bool
    {
        return $this->schoolDays === null ? (int) $day->format('N') <= 5 : in_array($day->format('Y-m-d'), $this->schoolDays, true);
    }

    public function recurrence(Schedule $schedule): ?Recurrence
    {
        if ($schedule->frequency === Schedule::WEEKLY) {
            $weekdays = self::weekdays($schedule->weekdays);
            $week = Recurrence::cleanWeek($schedule->week);
            return $weekdays === [] ? null : new Recurrence(Schedule::WEEKLY, $weekdays, null, false, $week, 'minden '.($week !== '' ? $week.' heti ' : '').implode(', ', $weekdays));
        }
        $first = $schedule->frequency === Schedule::MONTHLY && $schedule->periodStart !== '' ? new DateTimeImmutable($schedule->periodStart) : null;
        return $first === null ? null : $this->monthly($first);
    }

    public function monthly(DateTimeImmutable $first): Recurrence
    {
        $week = min(5, intdiv((int) $first->format('j') - 1, 7) + 1);
        return new Recurrence(Schedule::MONTHLY, [(int) $first->format('N')], $week, false, '', 'minden hónap '.$week.'. '.$first->format('N'));
    }

    public function matches(Schedule $schedule, DateTimeImmutable $day): bool
    {
        $date = $day->format('Y-m-d');
        if ($schedule->day !== '') {
            return $schedule->day === $date;
        }
        if (($schedule->periodStart !== '' && $schedule->periodStart > $date) || ($schedule->periodEnd !== '' && $schedule->periodEnd < $date)) {
            return false;
        }
        $first = $schedule->periodStart === '' ? null : new DateTimeImmutable($schedule->periodStart);
        $rule = $schedule->frequency === Schedule::BIMONTHLY ? ($first === null ? null : $this->monthly($first)) : $this->recurrence($schedule);
        if ($rule === null || !in_array((int) $day->format('N'), $rule->weekdays, true)) {
            return false;
        }
        if ($rule->monthWeek !== null && min(5, intdiv((int) $day->format('j') - 1, 7) + 1) !== $rule->monthWeek) {
            return false;
        }
        if ($rule->week !== '' && (in_array($day->modify('monday this week')->format('Y-m-d'), $this->aWeeks, true) ? 'A' : 'B') !== $rule->week) {
            return false;
        }
        return $schedule->frequency !== Schedule::BIMONTHLY || $first === null
            || (((int) $day->format('Y') - (int) $first->format('Y')) * 12 + (int) $day->format('n') - (int) $first->format('n')) % 2 === 0;
    }

    public function next(Schedule $schedule, DateTimeImmutable $now): ?DateTimeImmutable
    {
        if ($schedule->day === '' && $schedule->frequency === Schedule::WEEKLY && Recurrence::cleanWeek($schedule->week) !== '') {
            return null;   // as the host's: the A/B weeks are not read
        }
        $day = new DateTimeImmutable($schedule->day !== '' ? $schedule->day : ($schedule->periodStart !== '' ? $schedule->periodStart : $now->format('Y-m-d')));
        for ($i = 0; $i < 402; $i++, $day = $day->modify('+1 day')) {
            if ($day->format('Y-m-d').' '.$schedule->start > $now->format('Y-m-d H:i') && $this->matches($schedule, $day)) {
                return $day;
            }
        }
        return null;
    }

    /** @return list<int> */
    private static function weekdays(int $mask): array
    {
        return array_values(array_filter(range(1, 7), static fn (int $day): bool => ($mask & (1 << ($day - 1))) !== 0));
    }
}
