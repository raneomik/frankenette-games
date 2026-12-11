<?php

declare(strict_types=1);

namespace App\Model\Game\Engine;

use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\Value\Event;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Engine\Value\Seats;
use App\Model\Game\Room\Value\Player;

/**
 * the rules of one game: decide() validates a move into events, apply() folds them into the state, view() projects it for a player
 * @template TState of State
 * @template-covariant TView of object
 */
interface GameEngine
{
    /**
     * playerId of the computer's marks (session ids come from Randomiser::id(), never this)
     */
    public const string Computer = 'computer';

    /**
     * stored in rooms.game, prefixes the session and topics
     */
    public function key(): string;

    public function seats(): Seats;

    /**
     * @param list<Player> $players
     * @return TState
     */
    public function start(array $players): State;

    /**
     * @param TState $state
     * @return list<Event>
     * @throws IllegalMove
     */
    public function decide(State $state, string $playerId, Move $move): array;

    /**
     * pure and deterministic: replaying the same events gives the same state
     * @param TState $state
     * @return TState
     */
    public function apply(State $state, Event $event): State;

    /**
     * @param TState $state
     * @return TView
     */
    public function view(State $state, string $viewerId): object;

    /**
     * @param TState $state
     */
    public function isOver(State $state): bool;
}
