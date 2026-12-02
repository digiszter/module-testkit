<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use DateTimeImmutable;
use SchoolOs\ModuleApi\ExternalCalendar\BoundEvents;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarChanges;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarEvent;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarProvider;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarRef;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarRefusal;

/**
 * An in-memory calendar ({@see CalendarProvider}, `core.calendar` 1.1, with {@see BoundEvents}) that keeps the port's rules: the reference an
 * adapter's behaviour is compared with ({@see CalendarConformance}), and a host's tests' provider. Per axis switchable:
 * its capabilities, its ids (`derived` from the owner and the key, as a provider choosing the ids itself; or `opaque`,
 * assigned in turn), the calendars it may write (null: any). It keeps every call (`$calls`: `<method> <calendar>`) and
 * every invitation it sent; a test changes a calendar from outside ({@see external()}, {@see edit()}, {@see remove()},
 * {@see move()}, {@see expireCursors()}) and makes the next call of a method fail ({@see fail()}; with `$afterWrite`
 * the write happens first: an answer lost on its way back).
 *
 * @phpstan-import-type EventChanges from CalendarEvent
 */
final class FakeCalendarProvider implements CalendarProvider, BoundEvents
{
    public const DERIVED = 'derived';
    public const OPAQUE = 'opaque';

    /** @var array<string,array<string,CalendarEvent>> calendar key → id → the stored event */
    public array $calendars = [];

    /** @var list<string> */
    public array $calls = [];

    /** @var list<array{calendar:string,key:?string,emails:list<string>}> */
    public array $invitations = [];

    /** @var array<string,list<array{0:\Throwable,1:bool}>> method → the failures queued */
    private array $failures = [];

    /** @var array<string,array<string,int>> calendar key → id → the sequence of its last change */
    private array $changed = [];

    /** @var array<string,int> calendar key → the oldest cursor still valid */
    private array $cursorFloor = [];
    /** @var array<string,array<string,true>> calendar => the occurrences cut from their series ({@see cut()}) */
    private array $cut = [];

    private int $sequence = 0;

    /**
     * @param list<string> $capabilities
     * @param ?list<string> $writable the calendars ({@see CalendarRef::key()}) it may write, null: any
     */
    public function __construct(
        public readonly array $capabilities = self::CAPABILITIES,
        private readonly string $ids = self::DERIVED,
        private readonly ?array $writable = null,
        private readonly string $zone = 'Europe/Budapest',
    ) {
    }

    /** The next call of `$method` throws `$error`; with `$afterWrite` its write is done first (an answer lost). */
    public function fail(string $method, \Throwable $error, bool $afterWrite = false): void
    {
        $this->failures[$method][] = [$error, $afterWrite];
    }

    public function managed(CalendarRef $calendar, string $owner, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $this->call('managed', $calendar);
        return array_values(array_filter($this->live($calendar, $from, $to), static fn (CalendarEvent $event): bool => $event->owner === $owner));
    }

    public function events(CalendarRef $calendar, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $this->call('events', $calendar);
        return $this->live($calendar, $from, $to);
    }

    public function find(CalendarRef $calendar, string $owner, string $key): ?CalendarEvent
    {
        $this->call('find', $calendar);
        return $this->byKey($calendar, $owner, $key);
    }

    public function create(CalendarRef $calendar, CalendarEvent $event, bool $notify): CalendarEvent
    {
        $this->call('create', $calendar);
        $this->writable($calendar);
        if ($event->owner === null || $event->key === null) {
            throw new CalendarRefusal(CalendarRefusal::FORBIDDEN, 'only a managed event is created');
        }
        $failure = $this->failure('create');
        $existing = $this->byKey($calendar, $event->owner, $event->key);
        if ($existing?->status === CalendarEvent::MOVED) {
            throw new CalendarRefusal(CalendarRefusal::GONE, 'moved to another calendar');
        }
        $stored = $this->store($calendar, $event->with([
            'id' => $existing->id ?? $this->newId($event->owner, $event->key),
            'status' => CalendarEvent::CONFIRMED,
            'attendees' => in_array(self::ATTENDEES, $this->capabilities, true) ? $event->attendees : [],
            'series' => null, 'originalStart' => null, 'recurrence' => null,
        ]));
        if ($existing === null && $notify) {
            $this->invite($calendar, $stored, array_map(static fn ($a): string => $a->email, $stored->attendees));
        }
        return $this->after($failure, $stored);
    }

    public function update(CalendarRef $calendar, CalendarEvent $event, array $fields, bool $notify): CalendarEvent
    {
        $this->call('update', $calendar);
        $this->writable($calendar);
        $stored = $this->writableEvent($calendar, $event);
        $failure = $this->failure('update');
        return $this->after($failure, $this->write($calendar, $stored, ['properties' => $event->properties] + $this->fields($event, $fields), $notify));
    }

    public function delete(CalendarRef $calendar, CalendarEvent $event): void
    {
        $this->call('delete', $calendar);
        $this->writable($calendar);
        $stored = $this->calendars[$calendar->key()][(string) $event->id] ?? null;
        if ($stored === null || !$stored->isLive()) {
            return;
        }
        $this->writableEvent($calendar, $event);
        $failure = $this->failure('delete');
        $this->store($calendar, $stored->with(['status' => CalendarEvent::CANCELLED]));
        $this->after($failure, $stored);
    }

    public function changes(CalendarRef $calendar, ?string $cursor, DateTimeImmutable $from): CalendarChanges
    {
        $this->call('changes', $calendar);
        $this->supports(self::CHANGES);
        $now = 'c'.$this->sequence;
        if ($cursor === null) {
            return new CalendarChanges($this->live($calendar, $from, new DateTimeImmutable('9999-01-01')), $now);
        }
        $after = preg_match('/^c(\d+)$/', $cursor, $m) === 1 ? (int) $m[1] : -1;
        if ($after < ($this->cursorFloor[$calendar->key()] ?? 0)) {
            throw new CalendarRefusal(CalendarRefusal::CURSOR_EXPIRED, 'the cursor expired');
        }
        $events = [];
        foreach ($this->changed[$calendar->key()] ?? [] as $id => $sequence) {
            if ($sequence > $after) {
                $events[] = $this->calendars[$calendar->key()][$id];
            }
        }
        return new CalendarChanges($events, $now);
    }

    public function series(CalendarRef $calendar, string $seriesId): ?CalendarEvent
    {
        $this->call('series', $calendar);
        $this->supports(self::SERIES);
        $event = $this->calendars[$calendar->key()][$seriesId] ?? null;
        return $event?->recurrence !== null && $event->isLive() ? $event : null;
    }

    public function bound(CalendarRef $calendar, string $id): ?CalendarEvent
    {
        $this->call('bound', $calendar);
        $this->supports(self::BOUND);
        return $this->calendars[$calendar->key()][$id] ?? null;
    }

    public function writeBound(CalendarRef $calendar, CalendarEvent $event, array $fields, bool $notify): CalendarEvent
    {
        $this->call('writeBound', $calendar);
        $this->supports(self::BOUND);
        $this->writable($calendar);
        $stored = $this->calendars[$calendar->key()][(string) $event->id] ?? null;
        if ($stored === null || $stored->status === CalendarEvent::MOVED) {
            throw new CalendarRefusal(CalendarRefusal::GONE, 'the event is no more in the calendar');
        }
        if ($event->version !== null && $stored->version !== null && $event->version !== $stored->version) {
            throw new CalendarRefusal(CalendarRefusal::CONFLICT, 'the event changed meanwhile');
        }
        $failure = $this->failure('writeBound');
        return $this->after($failure, $this->write($calendar, $stored, ['properties' => $event->properties + $stored->properties,
            'status' => CalendarEvent::CONFIRMED] + $this->fields($event, $fields), $notify));
    }

    public function deleteBound(CalendarRef $calendar, CalendarEvent $event): void
    {
        $this->call('deleteBound', $calendar);
        $this->supports(self::BOUND);
        $this->writable($calendar);
        $stored = $this->calendars[$calendar->key()][(string) $event->id] ?? null;
        if ($stored?->status === CalendarEvent::MOVED) {
            throw new CalendarRefusal(CalendarRefusal::GONE, 'moved to another calendar');
        }
        if ($stored === null || !$stored->isLive()) {
            return;
        }
        $failure = $this->failure('deleteBound');
        $this->store($calendar, $stored->with(['status' => CalendarEvent::CANCELLED]));
        $this->after($failure, $stored);
    }

    public function occurrences(CalendarRef $calendar, string $seriesId): array
    {
        $this->call('occurrences', $calendar);
        $this->supports(self::BOUND);
        $cut = $this->cut[$calendar->key()] ?? [];
        return array_values(array_filter($this->calendars[$calendar->key()] ?? [], static fn (CalendarEvent $event): bool => $event->series === $seriesId
            && !isset($cut[(string) $event->id])));
    }

    /** An event made in the calendar from outside (a foreign one, or one with another tool's marks): stored with an id. */
    public function external(CalendarRef $calendar, CalendarEvent $event): CalendarEvent
    {
        return $this->store($calendar, $event->with(['id' => $event->id ?? $this->newId('external', (string) ++$this->sequence), 'status' => CalendarEvent::CONFIRMED]));
    }

    /**
     * An event changed from outside (someone edited it in the calendar).
     *
     * @param EventChanges $changes
     */
    public function edit(CalendarRef $calendar, string $id, array $changes): CalendarEvent
    {
        return $this->store($calendar, $this->calendars[$calendar->key()][$id]->with($changes));
    }

    /** An event deleted from outside. */
    public function remove(CalendarRef $calendar, string $id): void
    {
        $this->edit($calendar, $id, ['status' => CalendarEvent::CANCELLED]);
    }

    /**
     * An occurrence its series' rule no more gives (a `COUNT` used up, or an `UNTIL` cut, in the calendar): cancelled, read
     * back with its series and original start, but no more among the series' {@see occurrences()}.
     */
    public function cut(CalendarRef $calendar, string $id): void
    {
        $this->remove($calendar, $id);
        $this->cut[$calendar->key()][$id] = true;
    }

    /** An event moved to another calendar from outside: it arrives there without the host's marks. */
    public function move(CalendarRef $calendar, string $id, CalendarRef $to): CalendarEvent
    {
        $event = $this->edit($calendar, $id, ['status' => CalendarEvent::MOVED]);
        return $this->external($to, $event->with(['id' => null, 'owner' => null, 'key' => null, 'properties' => [], 'version' => null]));
    }

    /** Every cursor of the calendar given so far expires. */
    public function expireCursors(CalendarRef $calendar): void
    {
        $this->cursorFloor[$calendar->key()] = $this->sequence + 1;
    }

    /**
     * The live events of a calendar touching `[$from, $to)`.
     *
     * @return list<CalendarEvent>
     */
    private function live(CalendarRef $calendar, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return array_values(array_filter($this->calendars[$calendar->key()] ?? [], fn (CalendarEvent $event): bool => $event->isLive()
            && $event->recurrence === null && $event->start->instant($this->zone) < $to && $event->end->instant($this->zone) > $from));
    }

    private function byKey(CalendarRef $calendar, string $owner, string $key): ?CalendarEvent
    {
        foreach ($this->calendars[$calendar->key()] ?? [] as $event) {
            if ($event->owner === $owner && $event->key === $key) {
                return $event;
            }
        }
        return null;
    }

    private function store(CalendarRef $calendar, CalendarEvent $event): CalendarEvent
    {
        $this->sequence++;
        $event = $event->with(['version' => in_array(self::VERSIONS, $this->capabilities, true) ? 'v'.$this->sequence : null]);
        $this->calendars[$calendar->key()][(string) $event->id] = $event;
        $this->changed[$calendar->key()][(string) $event->id] = $this->sequence;
        return $event;
    }

    private function newId(string $owner, string $key): string
    {
        return $this->ids === self::DERIVED ? 'k'.substr(sha1($owner.'|'.$key), 0, 24) : 'evt-'.(++$this->sequence);
    }

    /**
     * The changes of the fields named, from the event.
     *
     * @param list<string> $fields
     * @return EventChanges
     */
    private function fields(CalendarEvent $event, array $fields): array
    {
        $changes = [];
        foreach ($fields as $field) {
            $changes += match ($field) {
                CalendarEvent::TITLE => ['title' => $event->title],
                CalendarEvent::TIME => ['start' => $event->start, 'end' => $event->end],
                CalendarEvent::LOCATION => ['location' => $event->location],
                CalendarEvent::DESCRIPTION => ['description' => $event->description],
                CalendarEvent::BUSY => ['busy' => $event->busy],
                CalendarEvent::TONE => ['tone' => $event->tone],
                CalendarEvent::ATTENDEES => in_array(self::ATTENDEES, $this->capabilities, true) ? ['attendees' => $event->attendees] : [],
                default => throw new CalendarRefusal(CalendarRefusal::UNSUPPORTED, "unknown field $field"),
            };
        }
        return $changes;
    }

    /**
     * Writes the changes into the stored event; the guests added are invited when asked.
     *
     * @param EventChanges $changes
     */
    private function write(CalendarRef $calendar, CalendarEvent $stored, array $changes, bool $notify): CalendarEvent
    {
        $before = array_map(static fn ($a): string => $a->email, $stored->attendees);
        $written = $this->store($calendar, $stored->with($changes));
        $added = array_values(array_diff(array_map(static fn ($a): string => $a->email, $written->attendees), $before));
        if ($notify && $added !== []) {
            $this->invite($calendar, $written, $added);
        }
        return $written;
    }

    /** The stored event an update or a delete may write: live, the caller's owner, its version. */
    private function writableEvent(CalendarRef $calendar, CalendarEvent $event): CalendarEvent
    {
        $stored = $this->calendars[$calendar->key()][(string) $event->id] ?? null;
        if ($stored === null || !$stored->isLive()) {
            throw new CalendarRefusal(CalendarRefusal::GONE, 'the event is no more in the calendar');
        }
        if ($event->owner === null || $stored->owner !== $event->owner || $stored->key !== $event->key) {
            throw new CalendarRefusal(CalendarRefusal::FORBIDDEN, 'an event of another owner or a foreign one');
        }
        if ($stored->version !== null && $event->version !== $stored->version) {
            throw new CalendarRefusal(CalendarRefusal::CONFLICT, 'the event changed meanwhile');
        }
        return $stored;
    }

    private function writable(CalendarRef $calendar): void
    {
        if ($calendar->kind === CalendarRef::PERSONAL) {
            $this->supports(self::PERSONAL);
        }
        if ($this->writable !== null && !in_array($calendar->key(), $this->writable, true)) {
            throw new CalendarRefusal(CalendarRefusal::FORBIDDEN, 'the installation does not allow writing this calendar');
        }
    }

    private function supports(string $capability): void
    {
        if (!in_array($capability, $this->capabilities, true)) {
            throw new CalendarRefusal(CalendarRefusal::UNSUPPORTED, "no $capability capability");
        }
    }

    private function call(string $method, CalendarRef $calendar): void
    {
        $this->calls[] = $method.' '.$calendar->key();
        $queued = $this->failures[$method][0] ?? null;
        if ($queued !== null && !$queued[1]) {
            array_shift($this->failures[$method]);
            throw $queued[0];
        }
    }

    /** A failure queued to come after the write. */
    private function failure(string $method): ?\Throwable
    {
        $queued = $this->failures[$method][0] ?? null;
        if ($queued === null) {
            return null;
        }
        array_shift($this->failures[$method]);
        return $queued[0];
    }

    private function after(?\Throwable $failure, CalendarEvent $event): CalendarEvent
    {
        if ($failure !== null) {
            throw $failure;
        }
        return $event;
    }

    /** @param list<string> $emails */
    private function invite(CalendarRef $calendar, CalendarEvent $event, array $emails): void
    {
        if ($emails !== [] && in_array(self::NOTIFY, $this->capabilities, true) && in_array(self::ATTENDEES, $this->capabilities, true)) {
            $this->invitations[] = ['calendar' => $calendar->key(), 'key' => $event->key, 'emails' => $emails];
        }
    }
}
