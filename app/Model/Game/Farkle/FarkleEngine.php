<?php

declare(strict_types=1);

namespace App\Model\Game\Farkle;

use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\GameEngine;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Event;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Engine\Value\Result;
use App\Model\Game\Engine\Value\Seats;
use App\Model\Game\Farkle\Value\FarkleView;
use Random\Randomizer;

/**
 * Farkle (10000): roll, set scoring dice aside, roll again or bank; the dice drawn are stored in the events
 * @implements GameEngine<FarkleState, FarkleView>
 */
final readonly class FarkleEngine implements GameEngine
{
    /**
     * playerId of the computer's moves (session ids come from Randomiser::id(), never this)
     */
    public const string Computer = 'computer';

    public const int Goal = 10000;

    public const int OpeningPoints = 1000;

    public const int ComputerBanksAt = 300;

    public function __construct(
        private Randomizer $randomizer = new Randomizer(),
    ) {
    }

    public function key(): string
    {
        return 'farkle';
    }

    public function seats(): Seats
    {
        return new Seats(2, 2);
    }

    public function start(array $players): State
    {
        return new FarkleState($players);
    }

    public function decide(State $state, string $playerId, Move $move): array
    {
        if ('rematch' === $move->type) {
            return $this->rematch($state, $playerId);
        }

        if (! \in_array($move->type, ['roll', 'bank'], strict: true)) {
            throw new IllegalMove('farkle.unknownMove');
        }

        if ($this->isAbandoned($state, $playerId)) {
            // seated explicitly: the next present human (a spectator) is not pulled into the match
            $started = new Event('matchStarted', $playerId, [
                'seats' => [$playerId, self::Computer],
            ], $state->matchNumber + 1);

            return [$started, ...$this->decide($this->apply($state, $started), $playerId, $move)];
        }

        $event = $this->turnEvent($state, $playerId, $move->type, $move->payload['keep'] ?? null);
        $events = [$event];
        $state = $this->apply($state, $event);

        while (! $state->isOver() && self::Computer === $state->current()) {
            $events[] = $event = $this->computerEvent($state);
            $state = $this->apply($state, $event);
        }

        return $events;
    }

    public function apply(State $state, Event $event): State
    {
        $kept = array_values(array_map(intval(...), (array) ($event->payload['kept'] ?? [])));
        $dice = array_values(array_map(intval(...), (array) ($event->payload['dice'] ?? [])));

        return match ($event->type) {
            'rolled' => $state->withRoll($kept, $dice, $this->eventSeats($state, $event))
                ->withTurnRecord($state, (string) $event->playerId, $kept, $dice),
            'banked' => $state->withBank($kept)
                ->withTurnRecord($state, (string) $event->playerId, $kept, dice: null),
            'matchStarted' => $state->newMatch($event->matchNumber, isset($event->payload['seats']) ? $this->eventSeats($state, $event) : null),
            default => $state,
        };
    }

    public function view(State $state, string $viewerId): FarkleView
    {
        // the table stays stored for the one who left; the next roll starts a match against the computer
        if ($this->isAbandoned($state, $viewerId)) {
            return new FarkleView(myTurn: true, canRoll: true, myName: $state->username($viewerId), solo: true, waiting: true);
        }

        $seats = $this->seatsOf($state);
        $seated = \in_array($viewerId, $seats, strict: true);
        $me = $seated ? $viewerId : (string) $seats[0];
        $opponent = $seats[0] === $me ? $seats[1] : $seats[0];
        $myTurn = $seated && $this->mayMove($state, $viewerId);
        // the one who played the turn saw it live
        $previous = $viewerId === ($state->previousTurn['player'] ?? null) ? null : $state->previousTurn;

        return new FarkleView(
            dice: $state->dice,
            diceLeft: [] === $state->dice ? $state->diceLeft : \count($state->dice),
            turnPoints: $state->turnPoints,
            myTurn: $myTurn,
            canRoll: $myTurn,
            canBank: $myTurn && [] !== $state->dice,
            myScore: $state->score($me),
            theirScore: null === $opponent ? 0 : $state->score($opponent),
            myName: $state->username($me),
            theirName: null === $opponent ? null : $state->username($opponent),
            lastFarkle: null === $state->lastFarkle ? null : ($state->username($state->lastFarkle) ?? ''),
            myFarkle: null !== $state->lastFarkle && $state->lastFarkle === $viewerId,
            farkledDice: $state->farkledDice,
            outcome: $state->isOver() && $seated ? ($state->winner === $viewerId ? Result::Win : Result::Lose) : null,
            canRematch: $state->isOver() && $seated,
            solo: self::Computer === $opponent,
            spectator: ! $seated,
            waiting: [] === array_diff($state->humans(), [$viewerId]),
            previousPlayer: null === $previous ? null : ($state->username($previous['player']) ?? ''),
            previousRolls: $previous['rolls'] ?? [],
            previousBanked: $previous['banked'] ?? null,
            keepPoints: $myTurn ? $this->keepPoints($state->dice) : [],
        );
    }

    /**
     * the board's live turn counter looks the ticked dice up here: the rules stay on the server
     * @param list<int> $dice at most 6: 64 selections
     * @return list<int|null>
     */
    private function keepPoints(array $dice): array
    {
        if ([] === $dice) {
            return [];
        }

        return array_map(
            static fn (int $mask): ?int => FarkleScore::points(array_values(array_filter($dice, static fn (int $index): bool => 0 !== ($mask & (1 << $index)), ARRAY_FILTER_USE_KEY))),
            range(0, (1 << \count($dice)) - 1),
        );
    }

    public function isOver(State $state): bool
    {
        return $state->isOver();
    }

    /**
     * a roll or a bank by the player to play, validated
     */
    private function turnEvent(FarkleState $state, string $playerId, string $type, mixed $keep): Event
    {
        if ($state->isOver()) {
            throw new IllegalMove('farkle.over');
        }

        if (! \in_array($playerId, $this->seatsOf($state), strict: true)) {
            throw new IllegalMove('farkle.spectator');
        }

        if (! $this->mayMove($state, $playerId)) {
            throw new IllegalMove('farkle.notYourTurn');
        }

        $keep = $this->validKeep($state, $keep);
        if ([] !== $state->dice && [] === $keep || 'bank' === $type && [] === $state->dice) {
            throw new IllegalMove('farkle.keepRequired');
        }

        if (null === FarkleScore::points(array_map(static fn (int $index): int => $state->dice[$index], $keep))) {
            throw new IllegalMove('farkle.keepNotScoring');
        }

        if ('bank' === $type) {
            if (0 === $state->score($playerId) && self::OpeningPoints > $state->turnPoints + $state->keptPoints($keep)) {
                throw new IllegalMove('farkle.notOpened');
            }

            return new Event('banked', $playerId, [
                'kept' => $keep,
            ], $state->matchNumber);
        }

        return $this->rolled($state, $playerId, $keep);
    }

    /**
     * @param list<int> $keep
     */
    private function rolled(FarkleState $state, string $playerId, array $keep): Event
    {
        $dice = [];
        for ($i = $state->nextRollSize($keep); 0 < $i; $i--) {
            $dice[] = $this->randomizer->getInt(1, 6);
        }

        return new Event('rolled', $playerId, [
            'kept' => $keep,
            'dice' => $dice,
        ] + (null === $state->seats ? [
            'seats' => $this->seatsOf($state),
        ] : []), $state->matchNumber);
    }

    /**
     * distinct indices of the dice on the table (none before the first roll of a turn)
     * @return list<int>
     */
    private function validKeep(FarkleState $state, mixed $keep): array
    {
        if (! \is_array($keep) || ! array_is_list($keep) || \count(array_unique($keep, SORT_REGULAR)) !== \count($keep)) {
            throw new IllegalMove('farkle.invalidKeep');
        }

        foreach ($keep as $index) {
            if (! \is_int($index) || ! \array_key_exists($index, $state->dice)) {
                throw new IllegalMove('farkle.invalidKeep');
            }
        }

        return $keep;
    }

    /**
     * keeps every scoring die; banks at ComputerBanksAt (OpeningPoints to open), with 2 dice or fewer left, or on the goal
     */
    private function computerEvent(FarkleState $state): Event
    {
        if ([] === $state->dice) {
            return $this->rolled($state, self::Computer, []);
        }

        $keep = FarkleScore::scoringIndices($state->dice);
        $score = $state->score(self::Computer);
        $points = $state->turnPoints + $state->keptPoints($keep);
        $left = \count($state->dice) - \count($keep);
        $mayBank = 0 < $score || self::OpeningPoints <= $points;
        $wantsBank = (0 < $score ? self::ComputerBanksAt : self::OpeningPoints) <= $points
            || (0 < $left && 2 >= $left)
            || self::Goal === $score + $points;

        return $mayBank && $wantsBank
            ? new Event('banked', self::Computer, [
                'kept' => $keep,
            ], $state->matchNumber)
            : $this->rolled($state, self::Computer, $keep);
    }

    /**
     * @return list<Event>
     */
    private function rematch(FarkleState $state, string $playerId): array
    {
        $seated = null !== $state->seats && \in_array($playerId, $state->seats, strict: true);
        $arrivedDuringSolo = null !== $state->seats && self::Computer === $state->seats[1] && ! $seated && $state->isPresent($playerId);
        if ((! $state->isOver() || ! $seated) && ! $arrivedDuringSolo) {
            throw new IllegalMove('farkle.noRematch');
        }

        return [new Event('matchStarted', $playerId, [], $state->matchNumber + 1)];
    }

    /**
     * the seats of the match, or the ones its first roll will fix: the first two present humans, the computer for a missing second
     * @return array{string|null, string|null}
     */
    private function seatsOf(FarkleState $state): array
    {
        if (null !== $state->seats) {
            return $state->seats;
        }

        $humans = $state->humans();

        return [$humans[0] ?? null, $humans[1] ?? self::Computer];
    }

    private function mayMove(FarkleState $state, string $playerId): bool
    {
        if ($state->isOver()) {
            return false;
        }

        if (null !== $state->seats) {
            return $state->current() === $playerId;
        }

        $seats = $this->seatsOf($state);

        return null !== $seats[0] && $playerId === $seats[FarkleState::starter([$seats[0], (string) $seats[1]], $state->matchNumber)];
    }

    /**
     * the player's human opponent left during a match that has started and is not over
     */
    private function isAbandoned(FarkleState $state, string $playerId): bool
    {
        if (null === $state->seats || $state->isOver() || ! \in_array($playerId, $state->seats, strict: true)) {
            return false;
        }

        $opponent = $state->seats[0] === $playerId ? $state->seats[1] : $state->seats[0];

        return self::Computer !== $opponent && ! $state->isPresent($opponent);
    }

    /**
     * @return array{string, string}
     */
    private function eventSeats(FarkleState $state, Event $event): array
    {
        $seats = (array) ($event->payload['seats'] ?? $state->seats ?? []);

        return [(string) ($seats[0] ?? ''), (string) ($seats[1] ?? '')];
    }
}
