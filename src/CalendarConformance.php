<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use DateTimeImmutable;
use DateTimeZone;
use SchoolOs\ModuleApi\ExternalCalendar\Attendee;
use SchoolOs\ModuleApi\ExternalCalendar\BoundEvents;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarEvent;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarProvider;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarRef;
use SchoolOs\ModuleApi\ExternalCalendar\CalendarRefusal;
use SchoolOs\ModuleApi\ExternalCalendar\EventTime;

/**
 * The shared invariants of a `core.calendar` adapter ({@see CalendarProvider}), without a host: what a host relies on.
 * It writes a few managed events into the calendar given (an empty test calendar of the provider: it deletes what it
 * made) on the day given, and returns the rules broken, in sentences ([]: none):
 * - a created event is given back with an id, by {@see CalendarProvider::find()} and {@see CalendarProvider::managed()},
 *   with its time in the zone it was written with, an all-day one by its dates;
 * - a create of the same key again is the same event (no second one), and sends no invitation again;
 * - an update writes only the fields named, and keeps the properties given;
 * - with versions, an update with an old version is a conflict;
 * - an event of another owner is neither listed nor written;
 * - a deleted event is not listed as live, and a delete again is no fault;
 * - a write outside the allowed calendars (`$forbidden`, if given) is refused before any request;
 * - with {@see CalendarProvider::BOUND}, an event named by its id is read as stored, written in the fields named (its
 *   owner, its key and its other properties kept), deleted and written to life again; nothing at an unknown id or series.
 */
final class CalendarConformance
{
    /**
     * @param list<string> $capabilities the capabilities the adapter declares
     * @param ?callable():list<string> $invitations the e-mail addresses invited so far (a provider's test double
     *        knows them; null: not checked)
     * @return list<string>
     */
    public static function problems(CalendarProvider $provider, CalendarRef $calendar, DateTimeImmutable $day, array $capabilities,
        ?CalendarRef $forbidden = null, ?callable $invitations = null): array
    {
        $problems = [];
        $zone = 'Europe/Budapest';
        $date = $day->setTimezone(new DateTimeZone($zone))->format('Y-m-d');
        $from = new DateTimeImmutable($date.'T00:00:00', new DateTimeZone($zone));
        $to = $from->modify('+1 day');
        $at = static fn (string $time): EventTime => EventTime::at($date.'T'.$time, $zone);
        $attendees = in_array(CalendarProvider::ATTENDEES, $capabilities, true) ? [new Attendee('guest@example.org')] : [];
        $timed = new CalendarEvent('Conformance – timed', $at('08:00'), $at('09:00'), location: '101', description: 'Line one',
            busy: false, attendees: $attendees, owner: 'conformance', key: 'timed', properties: ['fingerprint' => 'f1']);
        $allDay = new CalendarEvent('Conformance – all day', EventTime::allDay($date), EventTime::allDay($to->format('Y-m-d')),
            owner: 'conformance', key: 'all_day');
        $other = new CalendarEvent('Conformance – other owner', $at('10:00'), $at('11:00'), owner: 'conformance_other', key: 'timed');
        $notify = in_array(CalendarProvider::NOTIFY, $capabilities, true);
        $made = [];
        try {
            $created = $provider->create($calendar, $timed, $notify);
            $made[] = $created;
            if ($created->id === null) {
                $problems[] = 'a created event has an id';
            }
            $made[] = $provider->create($calendar, $allDay, false);
            $made[] = $provider->create($calendar, $other, false);
            $invited = $invitations === null ? [] : $invitations();
            $again = $provider->create($calendar, $timed, $notify);
            if ($again->id !== $created->id) {
                $problems[] = 'a create of the same key is the same event';
            }
            if ($invitations !== null && $invitations() !== $invited) {
                $problems[] = 'a create of the same key sends no invitation again';
            }
            $found = $provider->find($calendar, 'conformance', 'timed');
            if ($found === null || $found->id !== $created->id || $found->differences($timed) !== [] || $found->properties !== $timed->properties) {
                $problems[] = 'find() gives the event back as written (its fields, its zone, its properties)';
            }
            $managed = $provider->managed($calendar, 'conformance', $from, $to);
            $keys = array_map(static fn (CalendarEvent $e): ?string => $e->key, $managed);
            sort($keys);
            if ($keys !== ['all_day', 'timed']) {
                $problems[] = 'managed() lists the owner\'s live events only, both of them ('.implode(',', array_map('strval', $keys)).')';
            }
            foreach ($managed as $event) {
                if ($event->key === 'all_day' && $event->differences($allDay, [CalendarEvent::TIME]) !== []) {
                    $problems[] = 'an all-day event is given back by its dates';
                }
            }
            $current = $found ?? $created;
            $edited = $current->with(['title' => 'Conformance – renamed', 'location' => 'elsewhere', 'properties' => ['fingerprint' => 'f2']]);
            $updated = $provider->update($calendar, $edited, [CalendarEvent::TITLE], false);
            $read = $provider->find($calendar, 'conformance', 'timed');
            if ($read === null || $read->title !== 'Conformance – renamed' || $read->location !== '101' || ($read->properties['fingerprint'] ?? null) !== 'f2') {
                $problems[] = 'an update writes only the fields named, and the properties given';
            }
            if (in_array(CalendarProvider::VERSIONS, $capabilities, true)) {
                if ($updated->version === null || $updated->version === $current->version) {
                    $problems[] = 'with versions, a write gives a new version';
                }
                try {
                    $provider->update($calendar, $current->with(['title' => 'Conformance – stale']), [CalendarEvent::TITLE], false);
                    $problems[] = 'with versions, an update with an old version is a conflict';
                } catch (CalendarRefusal $e) {
                    if ($e->reason !== CalendarRefusal::CONFLICT) {
                        $problems[] = 'with versions, an update with an old version is a conflict, not '.$e->reason;
                    }
                }
            }
            try {
                $provider->update($calendar, $updated->with(['owner' => 'conformance_other']), [CalendarEvent::TITLE], false);
                $problems[] = 'an event of another owner is not written';
            } catch (CalendarRefusal $e) {
                if (!in_array($e->reason, [CalendarRefusal::FORBIDDEN, CalendarRefusal::CONFLICT], true)) {
                    $problems[] = 'an event of another owner is refused as forbidden, not '.$e->reason;
                }
            }
            if (in_array(CalendarProvider::BOUND, $capabilities, true)) {
                $problems = [...$problems, ...($provider instanceof BoundEvents ? self::bound($provider, $calendar, $made[1], $forbidden)
                    : ['a provider declaring the bound capability implements BoundEvents'])];
            }
            $provider->delete($calendar, $updated);
            $provider->delete($calendar, $updated);
            if (array_filter($provider->managed($calendar, 'conformance', $from, $to), static fn (CalendarEvent $e): bool => $e->key === 'timed') !== []) {
                $problems[] = 'a deleted event is not listed';
            }
            if ($forbidden !== null) {
                try {
                    $provider->create($forbidden, $allDay, false);
                    $problems[] = 'a write outside the allowed calendars is refused';
                } catch (CalendarRefusal $e) {
                    if ($e->reason !== CalendarRefusal::FORBIDDEN) {
                        $problems[] = 'a write outside the allowed calendars is forbidden, not '.$e->reason;
                    }
                }
            }
        } catch (\Throwable $e) {
            $problems[] = 'an unexpected '.$e::class.': '.$e->getMessage();
        } finally {
            foreach ($made as $event) {
                try {
                    $stored = $event->owner === null || $event->key === null ? null : $provider->find($calendar, $event->owner, $event->key);
                    if ($stored !== null && $stored->isLive()) {
                        $provider->delete($calendar, $stored);
                    }
                } catch (\Throwable) {
                    // the cleanup does what it can
                }
            }
        }
        return $problems;
    }

    /**
     * The bound events' rules, on a managed event the check made (the provider has no way to make a foreign one).
     *
     * @return list<string>
     */
    private static function bound(BoundEvents $provider, CalendarRef $calendar, CalendarEvent $made, ?CalendarRef $forbidden): array
    {
        $problems = [];
        $read = $provider->bound($calendar, (string) $made->id);
        if ($read === null || $read->id !== $made->id || $read->owner !== $made->owner || $read->key !== $made->key || $read->differences($made) !== []) {
            return ['bound() gives the event at the id back as stored'];
        }
        $written = $provider->writeBound($calendar, $read->with(['title' => 'Conformance – bound', 'location' => 'elsewhere', 'properties' => ['note' => 'n1']]),
            [CalendarEvent::TITLE], false);
        $read = $provider->bound($calendar, (string) $made->id);
        if ($read === null || $read->title !== 'Conformance – bound' || $read->location !== $made->location || $read->owner !== $made->owner
            || $read->key !== $made->key || ($read->properties['note'] ?? null) !== 'n1' || $written->id !== $made->id) {
            $problems[] = 'writeBound() writes only the fields named and the properties given, keeping the owner and the key';
        }
        $provider->deleteBound($calendar, $written);
        $provider->deleteBound($calendar, $written);
        $deleted = $provider->bound($calendar, (string) $made->id);
        if ($deleted === null || $deleted->isLive()) {
            $problems[] = 'a bound event deleted is read back cancelled';
        } elseif (!$provider->writeBound($calendar, $deleted->with(['title' => 'Conformance – back']), [CalendarEvent::TITLE], false)->isLive()) {
            $problems[] = 'a cancelled bound event written lives again';
        }
        if ($provider->bound($calendar, 'conformance0unknown0id') !== null) {
            $problems[] = 'bound() of an unknown id is null';
        }
        if ($provider->occurrences($calendar, 'conformance0unknown0series') !== []) {
            $problems[] = 'occurrences() of an unknown series are none';
        }
        if ($forbidden !== null) {
            try {
                $provider->writeBound($forbidden, $made, [CalendarEvent::TITLE], false);
                $problems[] = 'a bound write outside the allowed calendars is refused';
            } catch (CalendarRefusal $e) {
                if ($e->reason !== CalendarRefusal::FORBIDDEN) {
                    $problems[] = 'a bound write outside the allowed calendars is forbidden, not '.$e->reason;
                }
            }
        }
        return $problems;
    }
}
