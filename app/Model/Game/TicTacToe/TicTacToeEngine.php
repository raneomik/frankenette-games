<?php

declare(strict_types=1);

namespace App\Model\Game\TicTacToe;

use App\Model\Game\Engine\ComputerPlayer;
use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\GameEngine;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Event;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Engine\Value\Result;
use App\Model\Game\Engine\Value\Seats;
use App\Model\Game\TicTacToe\Value\TicTacToeView;
use Random\Randomizer;

/**
 * turn-based 3×3: the first to mark a match is X; matches follow each other in the same room (matchNumber)
 * @implements GameEngine<TicTacToeState, TicTacToeView>
 */
final readonly class TicTacToeEngine implements GameEngine
{
    /**
     * @var ComputerPlayer<TicTacToeState>
     */
    private ComputerPlayer $computer;

    /**
     * @param ComputerPlayer<TicTacToeState>|null $computer default: TicTacToeComputer, drawing from the same randomizer
     */
    public function __construct(
        Randomizer $randomizer = new Randomizer(),
        ?ComputerPlayer $computer = null,
    ) {
        $this->computer = $computer ?? new TicTacToeComputer($randomizer);
    }

    public function key(): string
    {
        return 'tic-tac-toe';
    }

    public function seats(): Seats
    {
        return new Seats(2, 2);
    }

    public function start(array $players): State
    {
        return new TicTacToeState($players);
    }

    public function decide(State $state, string $playerId, Move $move): array
    {
        return match ($move->type) {
            'mark' => $this->mark($state, $playerId, $move->payload['cell'] ?? null),
            'rematch' => $this->rematch($state, $playerId),
            default => throw new IllegalMove('tictactoe.unknownMove'),
        };
    }

    public function apply(State $state, Event $event): State
    {
        return match ($event->type) {
            'marked' => $state->withMark((int) $event->payload['cell'], (string) $event->playerId),
            'matchStarted' => $state->newMatch($event->matchNumber),
            default => $state,
        };
    }

    public function view(State $state, string $viewerId): TicTacToeView
    {
        // the board stays stored for the one who left; the next mark starts a match against the computer
        if ($this->isAbandoned($state, $viewerId)) {
            return new TicTacToeView(myTurn: true, solo: true, waiting: true);
        }

        [$x, $o] = $this->seatsOf($state);
        $mySymbol = null === $state->x ? null : match ($viewerId) {
            $x => 'X',
            $o => 'O',
            default => null,
        };
        $opponent = match ($viewerId) {
            $x => $o,
            $o => $x,
            default => null,
        };
        $seated = \in_array($viewerId, [$x, $o], strict: true);
        $winner = $state->winner();

        $myScore = $theirScore = 0;
        foreach ($state->results as $result) {
            $pair = [$result['x'], $result['o']];
            if (null !== $opponent && \in_array($viewerId, $pair, strict: true) && \in_array($opponent, $pair, strict: true)) {
                $myScore += (int) ($result['winner'] === $viewerId);
                $theirScore += (int) ($result['winner'] === $opponent);
            }
        }

        $outcome = ($state->isOver() && $seated)
            ? match ($winner) {
                null => Result::Draw,
                $viewerId => Result::Win,
                default => Result::Lose,
            }
            : null;

        return new TicTacToeView(
            cells: array_map(fn (?string $cell): ?string => match ($cell) {
                null => null,
                $state->x => 'X',
                default => 'O',
            }, array_values($state->board)),
            mySymbol: $mySymbol,
            myTurn: $this->mayMove($state, $viewerId),
            xName: null === $x ? null : $state->username($x),
            oName: null === $o ? null : $state->username($o),
            outcome: $outcome,
            winningLine: $state->winningLine(),
            myScore: $myScore,
            theirScore: $theirScore,
            canRematch: $state->isOver() && \in_array($viewerId, [$state->x, $state->o], strict: true),
            solo: self::Computer === $o,
            spectator: ! $seated,
            waiting: [] === array_diff($state->humans(), [$viewerId]),
        );
    }

    public function isOver(State $state): bool
    {
        return $state->isOver();
    }

    /**
     * @return list<Event>
     */
    private function mark(TicTacToeState $state, string $playerId, mixed $cell): array
    {
        if ($this->isAbandoned($state, $playerId)) {
            $started = new Event('matchStarted', $playerId, [], $state->matchNumber + 1);

            return [$started, ...$this->mark($this->apply($state, $started), $playerId, $cell)];
        }

        if ($state->isOver()) {
            throw new IllegalMove('tictactoe.over');
        }

        if (! \is_int($cell) || ! \array_key_exists($cell, $state->board)) {
            throw new IllegalMove('tictactoe.outOfBounds');
        }

        if (null !== $state->board[$cell]) {
            throw new IllegalMove('tictactoe.taken');
        }

        if (! \in_array($playerId, $this->seatsOf($state), strict: true)) {
            throw new IllegalMove('tictactoe.spectator');
        }

        if (! $this->mayMove($state, $playerId)) {
            throw new IllegalMove('tictactoe.notYourTurn');
        }

        $marked = new Event('marked', $playerId, [
            'cell' => $cell,
        ], $state->matchNumber);
        $after = $this->apply($state, $marked);
        if (self::Computer === $playerId || $after->isOver() || self::Computer !== $this->seatsOf($after)[1]) {
            return [$marked];
        }

        // the computer's answer goes through the same checks as a human's mark
        return [$marked, ...$this->mark($after, self::Computer, $this->computer->move($after)->payload['cell'] ?? null)];
    }

    /**
     * @return list<Event>
     */
    private function rematch(TicTacToeState $state, string $playerId): array
    {
        $seated = \in_array($playerId, [$state->x, $state->o], strict: true);
        $arrivedDuringSolo = self::Computer === $state->o && ! $seated && $state->isPresent($playerId);
        if ((! $state->isOver() || ! $seated) && ! $arrivedDuringSolo) {
            throw new IllegalMove('tictactoe.noRematch');
        }

        return [new Event('matchStarted', $playerId, [], $state->matchNumber + 1)];
    }

    /**
     * X and O of the current match, the ones already known or the ones the next marks will seat
     * @return array{string|null, string|null}
     */
    private function seatsOf(TicTacToeState $state): array
    {
        $humans = $state->humans();

        if (null !== $state->x) {
            return [$state->x, $state->o ?? array_first(array_diff($humans, [$state->x])) ?? self::Computer];
        }

        if (null !== $state->firstOfNextMatch && $state->isPresent($state->firstOfNextMatch)) {
            return [$state->firstOfNextMatch, array_first(array_diff(\array_slice($humans, 0, 2), [$state->firstOfNextMatch])) ?? self::Computer];
        }

        return [$humans[0] ?? null, $humans[1] ?? self::Computer];
    }

    /**
     * the player's human opponent left during a match that has started and is not over (before or after their first mark)
     */
    private function isAbandoned(TicTacToeState $state, string $playerId): bool
    {
        [$x, $o] = $this->seatsOf($state);
        $opponent = match ($playerId) {
            $x => $o,
            $o => $x,
            default => null,
        };

        if (null === $opponent || 0 === $state->marks() || $state->isOver()) {
            return false;
        }

        // the computer only stands in for a player who left before marking: it never seated itself, nobody would play its turn
        return self::Computer === $opponent ? null === $state->o : ! $state->isPresent($opponent);
    }

    private function mayMove(TicTacToeState $state, string $playerId): bool
    {
        if ($state->isOver()) {
            return false;
        }

        [$x, $o] = $this->seatsOf($state);

        // nobody has marked and no rematch order: either of the two may start (and becomes X)
        if (null === $state->x && (null === $state->firstOfNextMatch || ! $state->isPresent($state->firstOfNextMatch))) {
            return \in_array($playerId, [$x, $o], strict: true);
        }

        return $playerId === (0 === $state->marks() % 2 ? $x : $o);
    }
}
