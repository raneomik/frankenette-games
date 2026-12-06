<?php

declare(strict_types=1);

namespace App\Model\Game\Engine;

use App\Model\Game\Engine\Value\Event;
use Nette;

/**
 * game_events: the append-only log of every room
 */
final readonly class EventStore
{
    public function __construct(
        private Nette\Database\Explorer $database,
    ) {
    }

    public function append(string $room, Event ...$events): void
    {
        foreach ($events as $event) {
            $this->database->table('game_events')->insert([
                'room' => $room,
                'matchNumber' => $event->matchNumber,
                'userId' => $event->playerId,
                'type' => $event->type,
                'payload' => json_encode($event->payload, JSON_THROW_ON_ERROR),
                'createdAt' => time(),
            ]);
        }
    }

    /**
     * @return list<Event> in insertion order
     */
    public function load(string $room): array
    {
        $events = [];
        foreach ($this->database->table('game_events')->where('room', $room)->order('id') as $row) {
            $payload = json_decode($row->payload, associative: true, flags: JSON_THROW_ON_ERROR);
            $events[] = new Event($row->type, $row->userId, \is_array($payload) ? $payload : [], $row->matchNumber);
        }

        return $events;
    }
}
