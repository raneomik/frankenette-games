<?php

declare(strict_types=1);

namespace App\Model\Game\Engine;

use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\Value\Event;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Room\RoomFacade;
use Nette;

/**
 * runs a GameEngine on a room: load the events, replay, decide, append
 */
final readonly class GamePlay
{
    public function __construct(
        private Nette\Database\Explorer $database,
        private EventStore $store,
        private RoomFacade $rooms,
    ) {
    }

    /**
     * @template TState of State
     * @param GameEngine<TState, object> $engine
     * @return TState
     */
    public function state(GameEngine $engine, string $room): State
    {
        return $this->fold($engine, $engine->start($this->rooms->players($room)), $this->store->load($room));
    }

    /**
     * the transaction takes the write lock at BEGIN (SqliteConfigurator: immediate mode):
     * two simultaneous moves do not decide on the same state
     * @template TState of State
     * @param GameEngine<TState, object> $engine
     * @return TState
     * @throws IllegalMove nothing written
     */
    public function play(GameEngine $engine, string $room, string $playerId, Move $move): State
    {
        return $this->database->transaction(function () use ($engine, $room, $playerId, $move): State {
            $state = $this->state($engine, $room);
            $events = $engine->decide($state, $playerId, $move);
            $this->store->append($room, ...$events);

            return $this->fold($engine, $state, $events);
        });
    }

    /**
     * @template TState of State
     * @param GameEngine<TState, object> $engine
     * @param TState $state
     * @param list<Event> $events
     * @return TState
     */
    private function fold(GameEngine $engine, State $state, array $events): State
    {
        foreach ($events as $event) {
            $state = $engine->apply($state, $event);
        }

        return $state;
    }
}
