<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use DateTimeImmutable;
use SchoolOs\ModuleApi\Module;
use SchoolOs\ModuleApi\Settings\EditableSettings;
use SchoolOs\ModuleApi\Settings\TimedSwitch;
use SchoolOs\ModuleApi\Settings\TimedSwitches;

/**
 * The timed switches port on the editable settings of the tests ({@see FakeEditableSettings}), with the host's rules: a
 * time already come counts from its minute (in time order; in the same minute the opening first), {@see apply()} sets the
 * switch to its final state and clears the day of each time that came. The sentences are shorter than the host's.
 */
final class FakeTimedSwitches implements TimedSwitches
{
    private const OPEN = 'open';
    private const CLOSE = 'close';

    /** @var array<string,TimedSwitch> */
    private array $switches = [];

    /**
     * @param list<TimedSwitch> $switches
     */
    public function __construct(private readonly EditableSettings $settings, array $switches, private readonly string $timeZone = 'Europe/Budapest',
        private readonly ?DateTimeImmutable $now = null)
    {
        foreach ($switches as $switch) {
            $this->switches[$switch->switch] = $switch;
        }
    }

    /** The module's registered timed switches on the settings (`$now`: the moment of a call without one; null: the clock). */
    public static function of(Module $module, EditableSettings $settings, ?DateTimeImmutable $now = null): self
    {
        return new self($settings, RecordingRegistrar::of($module)->timedSwitches, now: $now);
    }

    public function isOn(string $switch, ?DateTimeImmutable $at = null): bool
    {
        $on = $this->settings->isOn($this->timed($switch)->switch);
        foreach ($this->due($switch, $at ?? $this->now ?? new DateTimeImmutable()) as [$kind]) {
            $on = $kind === self::OPEN;
        }
        return $on;
    }

    public function opensAt(string $switch): ?DateTimeImmutable
    {
        $timed = $this->timed($switch);
        return $this->moment($timed->openDate, $timed->openTime);
    }

    public function closesAt(string $switch): ?DateTimeImmutable
    {
        $timed = $this->timed($switch);
        return $this->moment($timed->closeDate, $timed->closeTime);
    }

    public function apply(string $switch, DateTimeImmutable $now): ?string
    {
        $timed = $this->timed($switch);
        $due = $this->due($switch, $now);
        if ($due === []) {
            return null;
        }
        $on = $this->isOn($switch, $now);
        $this->settings->set($switch, $on ? '1' : '0');
        foreach ($due as [$kind]) {
            $this->settings->remove((string) ($kind === self::OPEN ? $timed->openDate : $timed->closeDate));
        }
        return $on !== $timed->onMeansClosed ? 'megnyitva' : 'lezárva';
    }

    public function noticeAfterSave(string $switch, DateTimeImmutable $now, array $changed): ?string
    {
        $warning = $this->overrideWarning($switch, $now, $changed);
        $applied = $this->apply($switch, $now);
        $notices = array_values(array_filter([$applied === null ? null : 'az automatikus időzítés ideje már elmúlt: '.$applied.'.', $warning],
            static fn (?string $notice): bool => $notice !== null));
        return $notices === [] ? null : implode(' ', $notices);
    }

    public function overrideWarning(string $switch, DateTimeImmutable $now, array $changed): ?string
    {
        if (!in_array($this->timed($switch)->switch, $changed, true)) {
            return null;
        }
        $pending = array_filter($this->events($switch), static fn (array $event): bool => $event[1] > $now);
        return $pending === [] ? null : 'a kapcsoló kézi átállításával felülbírálod az automatikus időzítést, de az időzítés megmarad.';
    }

    private function timed(string $switch): TimedSwitch
    {
        return $this->switches[$switch] ?? throw new \OutOfBoundsException("No timed switch $switch is registered");
    }

    private function moment(?string $dateKey, ?string $timeKey): ?DateTimeImmutable
    {
        if ($dateKey === null || $timeKey === null) {
            return null;
        }
        $moment = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $this->settings->get($dateKey).' '.$this->settings->get($timeKey),
            new \DateTimeZone($this->timeZone));
        return $moment === false ? null : $moment;
    }

    /** @return list<array{0:string,1:DateTimeImmutable}> the times set, in time order (in the same minute the opening first) */
    private function events(string $switch): array
    {
        $events = [];
        foreach ([self::OPEN => $this->opensAt($switch), self::CLOSE => $this->closesAt($switch)] as $kind => $at) {
            if ($at !== null) {
                $events[] = [$kind, $at];
            }
        }
        usort($events, static fn (array $a, array $b): int => $a[1] <=> $b[1]);
        return $events;
    }

    /** @return list<array{0:string,1:DateTimeImmutable}> */
    private function due(string $switch, DateTimeImmutable $now): array
    {
        return array_values(array_filter($this->events($switch), static fn (array $event): bool => $event[1] <= $now));
    }
}
