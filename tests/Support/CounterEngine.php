<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\GameEngine;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Event;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Engine\Value\Seats;

/**
 * test-only engine: players add positive numbers until 10
 * @implements GameEngine<CounterState, CounterState>
 */
final class CounterEngine implements GameEngine
{
    public function key(): string
    {
        return 'counter';
    }

    public function seats(): Seats
    {
        return new Seats(1, 4);
    }

    public function start(array $players): State
    {
        return new CounterState();
    }

    public function decide(State $state, string $playerId, Move $move): array
    {
        $n = $move->payload['n'] ?? 0;
        if (! \is_int($n) || 0 >= $n) {
            throw new IllegalMove('counter.positive');
        }

        return [new Event('added', $playerId, $move->payload)];
    }

    public function apply(State $state, Event $event): State
    {
        $n = $event->payload['n'] ?? 0;

        return new CounterState($state->total + (\is_int($n) ? $n : 0), $event->payload);
    }

    public function view(State $state, string $viewerId): State
    {
        return $state;
    }

    public function isOver(State $state): bool
    {
        return 10 <= $state->total;
    }
}
