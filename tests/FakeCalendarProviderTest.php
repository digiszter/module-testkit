<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SchoolOs\ModuleApi\ExternalCalendar\Attendee;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarChanges;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarEvent;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarProvider;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarRef;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarRefusal;
use SchoolOs\ModuleApi\ExternalCalendar\EventRecurrence;
use SchoolOs\ModuleApi\ExternalCalendar\EventTime;
use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\Integration\Outcome;
use SchoolOs\ModuleTestkit\CalendarConformance;
use SchoolOs\ModuleTestkit\FakeCalendarProvider;

/**
 * The in-memory calendar keeps the port's rules, and the conformance check sees an adapter that does not.
 *
 * @phpstan-import-type EventChanges from CalendarEvent
 */
final class FakeCalendarProviderTest extends TestCase
{
    private const DAY = '2026-12-07T12:00:00+01:00';

    public function testTheFakeConformsWithEveryCapabilityAndWithNone(): void
    {
        $shared = CalendarRef::shared('room-101@calendar.example.org');
        $other = CalendarRef::shared('other@calendar.example.org');
        $full = new FakeCalendarProvider(writable: [$shared->key()]);
        $this->assertSame([], CalendarConformance::problems($full, $shared, new DateTimeImmutable(self::DAY), $full->capabilities, $other,
            static fn (): array => array_merge(...array_column($full->invitations, 'emails'))));
        $this->assertSame([['calendar' => $shared->key(), 'key' => 'timed', 'emails' => ['guest@example.org']]], $full->invitations, 'invited once');
        $this->assertSame([], array_filter($full->calendars[$shared->key()], static fn (CalendarEvent $e): bool => $e->isLive()), 'it deletes what it made');
        $bare = new FakeCalendarProvider([], FakeCalendarProvider::OPAQUE);
        $this->assertSame([], CalendarConformance::problems($bare, $shared, new DateTimeImmutable(self::DAY), []));
    }

    public function testTheCheckSeesABrokenAdapter(): void
    {
        $calendar = CalendarRef::shared('room-101@calendar.example.org');
        $inner = new FakeCalendarProvider();
        // a second event for each create of the same key: no idempotence
        $broken = new class ($inner) implements CalendarProvider {
            private int $n = 0;

            public function __construct(private readonly FakeCalendarProvider $inner)
            {
            }

            public function managed(CalendarRef $calendar, string $owner, DateTimeImmutable $from, DateTimeImmutable $to): array
            {
                return $this->inner->managed($calendar, $owner, $from, $to);
            }

            public function events(CalendarRef $calendar, DateTimeImmutable $from, DateTimeImmutable $to): array
            {
                return $this->inner->events($calendar, $from, $to);
            }

            public function find(CalendarRef $calendar, string $owner, string $key): ?CalendarEvent
            {
                return $this->inner->find($calendar, $owner, $key);
            }

            public function create(CalendarRef $calendar, CalendarEvent $event, bool $notify): CalendarEvent
            {
                return $this->inner->create($calendar, $event->with(['key' => $event->key.'_'.++$this->n]), $notify);
            }

            public function update(CalendarRef $calendar, CalendarEvent $event, array $fields, bool $notify): CalendarEvent
            {
                return $this->inner->update($calendar, $event, $fields, $notify);
            }

            public function delete(CalendarRef $calendar, CalendarEvent $event): void
            {
                $this->inner->delete($calendar, $event);
            }

            public function changes(CalendarRef $calendar, ?string $cursor, DateTimeImmutable $from): CalendarChanges
            {
                return $this->inner->changes($calendar, $cursor, $from);
            }

            public function series(CalendarRef $calendar, string $seriesId): ?CalendarEvent
            {
                return $this->inner->series($calendar, $seriesId);
            }
        };
        $problems = CalendarConformance::problems($broken, $calendar, new DateTimeImmutable(self::DAY), $inner->capabilities);
        $this->assertContains('a create of the same key is the same event', $problems);
    }

    public function testIdsVersionsOwnersAndInvitations(): void
    {
        $calendar = CalendarRef::personal('teacher@example.org');
        $fake = new FakeCalendarProvider();
        $event = $this->event(['attendees' => [new Attendee('guest@example.org')]]);
        $made = $fake->create($calendar, $event, true);
        $this->assertSame('k'.substr(sha1('porta|porta|1'), 0, 24), $made->id, 'derived from the owner and the key');
        $again = $fake->create($calendar, $event, true);
        $this->assertSame($made->id, $again->id);
        $this->assertNotSame($made->version, $again->version, 'written again: a new version');
        $this->assertCount(1, $fake->invitations);
        $updated = $fake->update($calendar, $again->with(['attendees' => [new Attendee('guest@example.org'), new Attendee('second@example.org')]]), [CalendarEvent::ATTENDEES], true);
        $this->assertSame(['second@example.org'], $fake->invitations[1]['emails'], 'only the guest added is invited');
        try {
            $fake->update($calendar, $made, [CalendarEvent::TITLE], false);
            $this->fail('an old version');
        } catch (CalendarRefusal $e) {
            $this->assertSame(CalendarRefusal::CONFLICT, $e->reason);
        }
        $foreign = $fake->external($calendar, $this->event(['owner' => null, 'key' => null]));
        foreach (['update', 'delete'] as $method) {
            try {
                $method === 'update' ? $fake->update($calendar, $foreign, [CalendarEvent::TITLE], false) : $fake->delete($calendar, $foreign);
                $this->fail("a foreign event: $method");
            } catch (CalendarRefusal $e) {
                $this->assertSame(CalendarRefusal::FORBIDDEN, $e->reason);
            }
        }
        $this->assertTrue($fake->calendars[$calendar->key()][(string) $foreign->id]->isLive(), 'a foreign event is never deleted');
        $fake->remove($calendar, (string) $updated->id);
        $revived = $fake->create($calendar, $event, true);
        $this->assertSame([$made->id, CalendarEvent::CONFIRMED], [$revived->id, $revived->status], 'a cancelled one is revived, not doubled');
        $this->assertCount(2, $fake->invitations, 'and no invitation again');

        $personal = new FakeCalendarProvider([CalendarProvider::VERSIONS]);
        try {
            $personal->create($calendar, $event, false);
            $this->fail('a personal calendar without the capability');
        } catch (CalendarRefusal $e) {
            $this->assertSame(CalendarRefusal::UNSUPPORTED, $e->reason);
        }
        $this->assertSame([], $personal->invitations);
    }

    public function testMovesChangesSeriesAndFailures(): void
    {
        $calendar = CalendarRef::shared('room-101@calendar.example.org');
        $elsewhere = CalendarRef::shared('room-102@calendar.example.org');
        $fake = new FakeCalendarProvider(ids: FakeCalendarProvider::OPAQUE);
        $start = $fake->changes($calendar, null, new DateTimeImmutable('2026-12-01'));
        $this->assertSame([], $start->events);
        $made = $fake->create($calendar, $this->event(), false);
        $this->assertSame('evt-1', $made->id, 'opaque ids in turn');
        $changed = $fake->changes($calendar, $start->cursor, new DateTimeImmutable('2026-12-01'));
        $this->assertSame([$made->id], array_map(static fn (CalendarEvent $e): ?string => $e->id, $changed->events));
        $moved = $fake->move($calendar, (string) $made->id, $elsewhere);
        $this->assertNull($moved->owner, 'it arrives without the host\'s marks');
        $this->assertSame(CalendarEvent::MOVED, $fake->find($calendar, 'porta', 'porta|1')?->status);
        foreach (['create' => fn () => $fake->create($calendar, $this->event(), false), 'update' => fn () => $fake->update($calendar, $made, [CalendarEvent::TITLE], false)] as $method => $write) {
            try {
                $write();
                $this->fail("a moved event: $method");
            } catch (CalendarRefusal $e) {
                $this->assertSame(CalendarRefusal::GONE, $e->reason);
            }
        }
        $fake->expireCursors($calendar);
        try {
            $fake->changes($calendar, $changed->cursor, new DateTimeImmutable('2026-12-01'));
            $this->fail('an expired cursor');
        } catch (CalendarRefusal $e) {
            $this->assertSame(CalendarRefusal::CURSOR_EXPIRED, $e->reason);
        }
        $series = $fake->external($calendar, $this->event(['owner' => null, 'key' => null, 'recurrence' => new EventRecurrence('FREQ=WEEKLY;BYDAY=MO')]));
        $this->assertSame('FREQ=WEEKLY;BYDAY=MO', $fake->series($calendar, (string) $series->id)?->recurrence?->rule);
        $this->assertSame([], $fake->events($calendar, new DateTimeImmutable('2026-12-07'), new DateTimeImmutable('2026-12-08')), 'a series is no occurrence');
        $this->assertNull($fake->series($calendar, 'nope'));

        $fake->fail('create', new OutboundFailure(Outcome::uncertain('timeout')), afterWrite: true);
        try {
            $fake->create($calendar, $this->event(['key' => 'porta|2']), false);
            $this->fail('the answer is lost');
        } catch (OutboundFailure $e) {
            $this->assertSame(Outcome::UNCERTAIN, $e->outcome->kind);
        }
        $this->assertNotNull($fake->find($calendar, 'porta', 'porta|2'), 'written all the same');
        $fake->fail('delete', new OutboundFailure(Outcome::transient('busy')));
        try {
            $fake->delete($calendar, $fake->find($calendar, 'porta', 'porta|2') ?? $made);
            $this->fail('a transient failure before the write');
        } catch (OutboundFailure) {
            $this->assertTrue($fake->find($calendar, 'porta', 'porta|2')?->isLive());
        }
        $bare = new FakeCalendarProvider([]);
        foreach ([fn () => $bare->changes($calendar, null, new DateTimeImmutable()), fn () => $bare->series($calendar, 'x')] as $call) {
            try {
                $call();
                $this->fail('a capability it does not offer');
            } catch (CalendarRefusal $e) {
                $this->assertSame(CalendarRefusal::UNSUPPORTED, $e->reason);
            }
        }
    }

    public function testBoundEventsAreReadAndWrittenOnlyAsNamed(): void
    {
        $calendar = CalendarRef::shared('room-101@calendar.example.org');
        $fake = new FakeCalendarProvider(writable: [$calendar->key()]);
        $foreign = $fake->external($calendar, $this->event(['owner' => null, 'key' => null, 'attendees' => [new Attendee('cleaner@example.org')],
            'properties' => ['kept' => 'yes']]));
        $written = $fake->writeBound($calendar, $foreign->with(['title' => 'Bound', 'description' => 'not named', 'properties' => ['guests' => 'guest@example.org'],
            'attendees' => [new Attendee('cleaner@example.org'), new Attendee('guest@example.org')]]), [CalendarEvent::TITLE, CalendarEvent::ATTENDEES], true);
        $this->assertSame(['Bound', $foreign->description, null, ['guests' => 'guest@example.org', 'kept' => 'yes']],
            [$written->title, $written->description, $written->owner, $written->properties], 'the fields named, the properties merged, still foreign');
        $this->assertSame([['calendar' => $calendar->key(), 'key' => null, 'emails' => ['guest@example.org']]], $fake->invitations);
        $fake->remove($calendar, (string) $foreign->id);
        $this->assertSame(CalendarEvent::CANCELLED, $fake->bound($calendar, (string) $foreign->id)?->status, 'a cancelled one read as stored');
        $this->assertTrue($fake->writeBound($calendar, $written->with(['version' => null]), [CalendarEvent::TITLE], false)->isLive(), 'written to life');
        $fake->deleteBound($calendar, $written);
        $fake->deleteBound($calendar, $written);
        $this->assertFalse($fake->bound($calendar, (string) $foreign->id)?->isLive());
        $master = $fake->external($calendar, $this->event(['owner' => null, 'key' => null, 'recurrence' => new EventRecurrence('FREQ=WEEKLY;COUNT=2')]));
        $first = $fake->external($calendar, $this->event(['owner' => null, 'key' => null, 'series' => $master->id, 'originalStart' => EventTime::at('2026-12-07T08:00', 'Europe/Budapest')]));
        $fake->remove($calendar, (string) $first->id);
        $this->assertSame([$first->id], array_map(static fn (CalendarEvent $e): ?string => $e->id, $fake->occurrences($calendar, (string) $master->id)), 'the cancelled ones too');
        $second = $fake->external($calendar, $this->event(['owner' => null, 'key' => null, 'series' => $master->id, 'originalStart' => EventTime::at('2026-12-14T08:00', 'Europe/Budapest')]));
        $fake->cut($calendar, (string) $second->id);
        $this->assertSame([$first->id], array_map(static fn (CalendarEvent $e): ?string => $e->id, $fake->occurrences($calendar, (string) $master->id)), 'a cut one is none');
        $this->assertSame([$master->id, false], [$fake->bound($calendar, (string) $second->id)?->series, $fake->bound($calendar, (string) $second->id)?->isLive()]);
        $fake->remove($calendar, (string) $master->id);
        $this->assertNull($fake->series($calendar, (string) $master->id), 'a cancelled series is none');
        $moved = $fake->external($calendar, $this->event(['owner' => null, 'key' => null]));
        $fake->move($calendar, (string) $moved->id, CalendarRef::shared('room-102@calendar.example.org'));
        foreach (['writeBound' => fn () => $fake->writeBound($calendar, $moved, [CalendarEvent::TITLE], false), 'deleteBound' => fn () => $fake->deleteBound($calendar, $moved),
            'forbidden' => fn () => $fake->writeBound(CalendarRef::shared('room-102@calendar.example.org'), $moved, [CalendarEvent::TITLE], false)] as $what => $write) {
            try {
                $write();
                $this->fail($what);
            } catch (CalendarRefusal $e) {
                $this->assertSame($what === 'forbidden' ? CalendarRefusal::FORBIDDEN : CalendarRefusal::GONE, $e->reason, $what);
            }
        }
        try {
            (new FakeCalendarProvider(array_values(array_diff(FakeCalendarProvider::CAPABILITIES, [CalendarProvider::BOUND]))))->bound($calendar, 'x');
            $this->fail('without the capability');
        } catch (CalendarRefusal $e) {
            $this->assertSame(CalendarRefusal::UNSUPPORTED, $e->reason);
        }
    }

    /** @param EventChanges $changes */
    private function event(array $changes = []): CalendarEvent
    {
        return (new CalendarEvent('Vendég – Megbeszélés', EventTime::at('2026-12-07T08:00', 'Europe/Budapest'), EventTime::at('2026-12-07T09:00', 'Europe/Budapest'),
            location: '101', description: 'Kapcsolattartó: Minta Tanár', busy: false, owner: 'porta', key: 'porta|1'))->with($changes);
    }
}
