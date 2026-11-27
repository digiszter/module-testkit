<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Rooms\Room;
use SchoolOs\ModuleApi\Rooms\Rooms;

/**
 * The room registry port on a fixed list of rooms (ordered by floor, then name) and the old spellings of their names; a
 * name it does not know becomes a new room ({@see $added}).
 */
final class FakeRooms implements Rooms
{
    /** @var list<Room> */
    private array $rooms;

    /** @var list<string> the names recorded as new rooms */
    public array $added = [];

    /**
     * @param list<Room> $rooms
     * @param array<string,string> $aliases an old spelling → the room's name
     */
    public function __construct(array $rooms, private readonly array $aliases = [])
    {
        $this->rooms = $rooms;
    }

    public function all(): array
    {
        $rooms = $this->rooms;
        usort($rooms, static fn (Room $a, Room $b): int => [$a->floorOrder, $a->name] <=> [$b->floorOrder, $b->name]);
        return $rooms;
    }

    public function picked(array $fields, string $field): string
    {
        $value = $fields[$field] ?? '';
        $value = is_string($value) ? trim($value) : '';
        if ($value === Rooms::NEW) {
            $value = $fields[$field.'_uj'] ?? '';
            $value = is_string($value) ? trim($value) : '';
        }
        $value = $this->aliases[$value] ?? $value;
        if ($value !== '' && !in_array($value, array_map(static fn (Room $room): string => $room->name, $this->rooms), true)) {
            $this->rooms[] = new Room($value);
            $this->added[] = $value;
        }
        return $value;
    }
}
