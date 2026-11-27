<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use DateTimeImmutable;
use SchoolOs\ModuleApi\Rooms\BookableRoom;
use SchoolOs\ModuleApi\Rooms\BookingOutcome;
use SchoolOs\ModuleApi\Rooms\BookingPlan;
use SchoolOs\ModuleApi\Rooms\ItemBooking;
use SchoolOs\ModuleApi\Rooms\ItemBookings;
use SchoolOs\ModuleApi\Rooms\ItemRequest;
use SchoolOs\ModuleApi\Rooms\RoomAvailability;

/**
 * The item bookings in memory: a booking books the plan's day only (a series one booking too, counted as one), pending
 * in an approval room; a request is kept open until the test closes it ({@see reject()}). {@see $requests} and
 * {@see $participantChanges} record the calls.
 */
final class FakeItemBookings implements ItemBookings
{
    /** @var list<array{source:string,item:int,booking:ItemBooking,cancelled:bool}> */
    private array $bookings = [];

    /** @var list<array{source:string,item:int,plan:BookingPlan,needs:string,open:bool,rejected:?string,at:int}> */
    public array $requests = [];

    public int $participantChanges = 0;

    private int $nextId = 1;

    /** @param list<BookableRoom> $rooms */
    public function __construct(private readonly array $rooms = [])
    {
    }

    /** A room's owner attaches a booking of the room to the item. */
    public function attach(string $source, int $itemId, int $roomId, string $day, string $start, string $end): void
    {
        $this->bookings[] = ['source' => $source, 'item' => $itemId, 'cancelled' => false,
            'booking' => new ItemBooking($this->nextId++, $roomId, $this->name($roomId), $day, $start, $end, "{$start}–{$end}", ItemBooking::APPROVED, false)];
    }

    /** The room officers reject the item's open request. */
    public function reject(string $source, int $itemId, string $reason): void
    {
        foreach ($this->requests as $i => $request) {
            if ($request['source'] === $source && $request['item'] === $itemId && $request['open']) {
                $this->requests[$i] = ['open' => false, 'rejected' => $reason] + $request;
            }
        }
    }

    public function ofItem(string $source, int $itemId, DateTimeImmutable $from): array
    {
        $found = array_values(array_map(static fn (array $b): ItemBooking => $b['booking'], array_filter($this->bookings,
            static fn (array $b): bool => !$b['cancelled'] && $b['source'] === $source && $b['item'] === $itemId && $b['booking']->day >= $from->format('Y-m-d'))));
        usort($found, static fn (ItemBooking $a, ItemBooking $b): int => [$a->day, $a->start] <=> [$b->day, $b->start]);
        return $found;
    }

    public function book(string $source, int $itemId, int $roomId, BookingPlan $plan, int $bookerId, DateTimeImmutable $now): ?BookingOutcome
    {
        $room = $this->room($roomId);
        if ($room === null) {
            return null;
        }
        $state = $room->approval ? ItemBooking::PENDING : ItemBooking::APPROVED;
        $this->bookings[] = ['source' => $source, 'item' => $itemId, 'cancelled' => false,
            'booking' => new ItemBooking($this->nextId++, $roomId, $room->name, $plan->day, $plan->start, $plan->end, "{$plan->start}–{$plan->end}", $state, true)];
        return new BookingOutcome($room->name, 1, [], $room->approval);
    }

    public function request(string $source, int $itemId, BookingPlan $plan, string $needs, int $requesterId, DateTimeImmutable $now): void
    {
        $this->requests[] = ['source' => $source, 'item' => $itemId, 'plan' => $plan, 'needs' => $needs, 'open' => true, 'rejected' => null, 'at' => $now->getTimestamp()];
    }

    public function cancelOwn(string $source, int $itemId, int $actorId, DateTimeImmutable $now): int
    {
        $count = 0;
        foreach ($this->bookings as $i => $b) {
            if (!$b['cancelled'] && $b['source'] === $source && $b['item'] === $itemId && $b['booking']->own && $b['booking']->day >= $now->format('Y-m-d')) {
                $this->bookings[$i]['cancelled'] = true;
                $count++;
            }
        }
        return $count;
    }

    public function withdrawRequest(string $source, int $itemId, DateTimeImmutable $now): int
    {
        $count = 0;
        foreach ($this->requests as $i => $request) {
            if ($request['source'] === $source && $request['item'] === $itemId && $request['open']) {
                $this->requests[$i]['open'] = false;
                $count++;
            }
        }
        return $count;
    }

    public function detach(string $source, int $itemId): int
    {
        $before = count($this->bookings);
        $this->bookings = array_values(array_filter($this->bookings,
            static fn (array $b): bool => $b['booking']->own || $b['source'] !== $source || $b['item'] !== $itemId));
        return $before - count($this->bookings);
    }

    public function openRequest(string $source, int $itemId): ?ItemRequest
    {
        foreach (array_reverse($this->requests, true) as $i => $request) {
            if ($request['source'] === $source && $request['item'] === $itemId && $request['open']) {
                return new ItemRequest($i + 1, $request['at']);
            }
        }
        return null;
    }

    public function lastRejection(string $source, int $itemId): ?string
    {
        foreach (array_reverse($this->requests) as $request) {
            if ($request['source'] === $source && $request['item'] === $itemId) {
                return $request['rejected'];
            }
        }
        return null;
    }

    public function availability(BookingPlan $plan, array $except = []): array
    {
        $free = [];
        foreach ($this->rooms as $room) {
            $taken = array_filter($this->bookings, static fn (array $b): bool => !$b['cancelled'] && $b['booking']->roomId === $room->id
                && $b['booking']->day === $plan->day && $b['booking']->start < $plan->end && $plan->start < $b['booking']->end && !in_array($b['booking']->id, $except, true));
            $free[$room->id] = new RoomAvailability($taken === [] ? 0 : 1, 1, array_values(array_map(static fn (array $b): string => $b['booking']->time, $taken)));
        }
        return $free;
    }

    public function attachedRoomNames(string $source, array $itemIds, DateTimeImmutable $from): array
    {
        $names = [];
        foreach ($itemIds as $itemId) {
            foreach ($this->ofItem($source, $itemId, $from) as $booking) {
                if (!$booking->own) {
                    $names[$itemId] = $booking->roomName;
                    break;
                }
            }
        }
        return $names;
    }

    public function roomNames(array $roomIds): array
    {
        $names = [];
        foreach ($this->rooms as $room) {
            if (in_array($room->id, $roomIds, true)) {
                $names[$room->id] = $room->name;
            }
        }
        return $names;
    }

    public function participantsChanged(): void
    {
        $this->participantChanges++;
    }

    private function room(int $roomId): ?BookableRoom
    {
        foreach ($this->rooms as $room) {
            if ($room->id === $roomId) {
                return $room;
            }
        }
        return null;
    }

    private function name(int $roomId): string
    {
        return $this->room($roomId)->name ?? '';
    }
}
