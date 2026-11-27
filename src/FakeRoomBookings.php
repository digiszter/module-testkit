<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use DateTimeImmutable;
use SchoolOs\ModuleApi\InvalidInput;
use SchoolOs\ModuleApi\Rooms\BookableRoom;
use SchoolOs\ModuleApi\Rooms\Booking;
use SchoolOs\ModuleApi\Rooms\BookingLabel;
use SchoolOs\ModuleApi\Rooms\RoomBookings;

/**
 * The room booking port in memory: the bookable rooms, the labels, the module's bookings by source and item, and the
 * room's other bookings ({@see occupy()}). Two bookings of a room conflict when their times overlap on the same day.
 */
final class FakeRoomBookings implements RoomBookings
{
    /** @var array<string,array<int,Booking>> source → item id → booking */
    private array $bookings = [];

    /** @var list<array{booking:Booking,line:string}> what else takes a room */
    private array $others = [];

    private int $nextId = 1;

    /**
     * @param list<BookableRoom> $rooms
     * @param list<BookingLabel> $labels
     */
    public function __construct(private readonly array $rooms, private readonly array $labels = [])
    {
    }

    /** Another booking of the room (not the module's): it conflicts with the module's bookings. */
    public function occupy(int $roomId, string $date, string $start, string $end, string $title): void
    {
        $this->others[] = ['booking' => new Booking($this->nextId++, $roomId, $date, $start, $end, $title, null, true, null),
            'line' => "{$start}–{$end} {$title}"];
    }

    public function rooms(): array
    {
        return $this->rooms;
    }

    public function labels(): array
    {
        return $this->labels;
    }

    public function labelFor(?int $chosenLabelId, ?int $roomLabelId): ?int
    {
        return $roomLabelId ?? $chosenLabelId;
    }

    public function ofSource(string $source, DateTimeImmutable $from): array
    {
        return array_filter($this->bookings[$source] ?? [], static fn (Booking $booking): bool => $booking->date >= $from->format('Y-m-d'));
    }

    public function find(string $source, int $itemId): ?Booking
    {
        return $this->bookings[$source][$itemId] ?? null;
    }

    public function book(string $source, int $itemId, int $roomId, DateTimeImmutable $day, string $start, string $end, string $title,
        string $description, int $bookerId, DateTimeImmutable $now, ?int $labelId = null, bool $takeOverImported = true): void
    {
        $own = $this->find($source, $itemId);
        $conflicts = $this->conflicts($roomId, $day, $start, $end, $own?->id);
        if ($conflicts !== []) {
            throw new InvalidInput('A terem ekkor foglalt: '.implode('; ', $conflicts).'.');
        }
        $room = array_values(array_filter($this->rooms, static fn (BookableRoom $room): bool => $room->id === $roomId))[0] ?? null;
        $this->bookings[$source][$itemId] = new Booking($own->id ?? $this->nextId++, $roomId, $day->format('Y-m-d'), $start, $end,
            mb_substr($title, 0, self::TITLE_MAX), $this->labelFor($labelId, $room?->labelId), true, $bookerId);
    }

    public function remove(string $source, int $itemId): void
    {
        unset($this->bookings[$source][$itemId]);
    }

    /** @var list<Booking> the bookings detached from their items (the rooms' past) */
    public array $detached = [];

    public function detach(string $source, int $itemId): void
    {
        $booking = $this->bookings[$source][$itemId] ?? null;
        if ($booking !== null) {
            $this->detached[] = $booking;
            $this->others[] = ['booking' => $booking, 'line' => "{$booking->start}–{$booking->end} {$booking->title}"];
            unset($this->bookings[$source][$itemId]);
        }
    }

    public function conflicts(int $roomId, DateTimeImmutable $day, string $start, string $end, ?int $exceptBookingId = null): array
    {
        $date = $day->format('Y-m-d');
        $lines = [];
        $all = [...array_map(static fn (Booking $booking): array => ['booking' => $booking, 'line' => "{$booking->start}–{$booking->end} {$booking->title}"],
            array_merge(...array_values(array_map('array_values', $this->bookings)))), ...$this->others];
        foreach ($all as ['booking' => $booking, 'line' => $line]) {
            if ($booking->id !== $exceptBookingId && $booking->roomId === $roomId && $booking->date === $date
                && $start < $booking->end && $booking->start < $end) {
                $lines[] = $line;
            }
        }
        return $lines;
    }
}
