<?php

declare(strict_types=1);

namespace App\Model\Game\Farkle;

use App\Model\Game\Engine\ComputerPlayer;
use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\GameEngine;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Event;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Engine\Value\Result;
use App\Model\Game\Engine\Value\Seats;
use App\Model\Game\Farkle\Value\FarkleView;
use App\Model\Game\Farkle\Value\FinishedTurn;
use Random\Randomizer;

/**
 * Farkle (10000): roll, set scoring dice aside, roll again or bank, or start the turn by taking over the previous bank
 * (its points, its dice left); the dice drawn are stored in the events
 * @implements GameEngine<FarkleState, FarkleView>
 */
final readonly class FarkleEngine implements GameEngine
{
    public const int Goal = 10000;

    public const int OpeningPoints = 1000;

    public const int MaxSeats = 6;

    /**
     * @var ComputerPlayer<FarkleState>
     */
    private ComputerPlayer $computer;

    /**
     * @param ComputerPlayer<FarkleState>|null $computer default: FarkleComputer, drawing from the same randomizer
     */
    public function __construct(
        private Randomizer $randomizer = new Randomizer(),
        ?ComputerPlayer $computer = null,
    ) {
        $this->computer = $computer ?? new FarkleComputer($randomizer);
    }

    public function key(): string
    {
        return 'farkle';
    }

    public function seats(): Seats
    {
        return new Seats(2, self::MaxSeats);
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

        if (! \in_array($move->type, ['roll', 'bank', 'pickup'], strict: true)) {
            throw new IllegalMove('farkle.unknownMove');
        }

        if ($this->isAbandoned($state, $playerId)) {
            // seated explicitly: the next present human (a spectator) is not pulled into the match
            $started = new Event('matchStarted', $playerId, [
                'seats' => [$playerId, self::Computer],
            ], $state->matchNumber + 1);

            return [$started, ...$this->decide($this->apply($state, $started), $playerId, $move)];
        }

        $events = $this->leavers($state);
        $state = $this->fold($state, $events);
        $events[] = $event = $this->turnEvent($state, $playerId, $move->type, $move->payload['keep'] ?? null);
        $state = $this->apply($state, $event);

        while (! $state->isOver() && self::Computer === $state->current()) {
            $computerMove = $this->computer->move($state);
            $events[] = $event = $this->turnEvent($state, self::Computer, $computerMove->type, $computerMove->payload['keep'] ?? null);
            $state = $this->apply($state, $event);
        }

        return $events;
    }

    public function apply(State $state, Event $event): State
    {
        $kept = array_values(array_map(intval(...), (array) ($event->payload['kept'] ?? [])));
        $dice = array_values(array_map(intval(...), (array) ($event->payload['dice'] ?? [])));

        return match ($event->type) {
            'rolled' => (true === ($event->payload['pickup'] ?? false) ? $state->pickedUp() : $state)
                ->withRoll($kept, $dice, $this->eventSeats($state, $event))
                ->withTurnRecord($state, (string) $event->playerId, $kept, $dice),
            'banked' => $state->withBank($kept)
                ->withTurnRecord($state, (string) $event->playerId, $kept, dice: null),
            'seatLeft' => $state->withoutSeat((string) ($event->payload['player'] ?? '')),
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

        // as the next move will see it: the seats of those who left are out
        $state = $this->fold($state, $this->leavers($state));
        $seats = $this->seatsOf($state);
        $seated = \in_array($viewerId, $seats, strict: true);
        $me = $seated ? $viewerId : (string) ($seats[0] ?? '');
        $current = $state->current() ?? $seats[FarkleState::starter($seats, $state->matchNumber)] ?? null;
        // from me on, in playing order: I keep the left, the others follow as they will play after me
        $mine = (int) array_search($me, $seats, strict: true);
        $fromMe = [...\array_slice($seats, $mine), ...\array_slice($seats, 0, $mine)];
        $myTurn = $seated && $this->mayMove($state, $viewerId);
        $previous = $state->log->previousFor($viewerId);
        // offered at the start of my turn only: my first roll, a take-over or not, ends it
        $pickup = $myTurn && [] === $state->dice ? $state->pickup : null;

        return new FarkleView(
            dice: $state->dice,
            diceLeft: [] === $state->dice ? $state->diceLeft : \count($state->dice),
            turnPoints: $state->turnPoints,
            myTurn: $myTurn,
            canRoll: $myTurn,
            canBank: $myTurn && [] !== $state->dice,
            myScore: $state->score($me),
            myName: $state->username($me),
            seats: array_map(static fn (string $seat): array => [
                'name' => $state->username($seat),
                'score' => $state->score($seat),
                'me' => $seat === $me,
                'current' => $seat === $current,
            ], $fromMe),
            currentName: null === $current ? null : $state->username($current),
            lastFarkle: null === $state->lastFarkle ? null : ($state->username($state->lastFarkle) ?? ''),
            myFarkle: null !== $state->lastFarkle && $state->lastFarkle === $viewerId,
            farkledDice: $state->farkledDice,
            outcome: $state->isOver() && $seated ? ($state->winner === $viewerId ? Result::Win : Result::Lose) : null,
            canRematch: $state->isOver() && $seated,
            solo: \in_array(self::Computer, $seats, strict: true),
            spectator: ! $seated,
            waiting: [] === array_diff($state->humans(), [$viewerId]),
            previousPlayer: $previous instanceof FinishedTurn ? ($state->username($previous->player) ?? '') : null,
            previousRolls: $previous->rolls ?? [],
            previousBanked: $previous?->banked,
            keepPoints: $myTurn && [] !== $state->dice ? FarkleScore::selections($state->dice) : [], // the board's live turn counter looks the ticked dice up here: the rules stay on the server
            canPickup: null !== $pickup,
            pickupPoints: $pickup['points'] ?? 0,
            pickupDice: $pickup['dice'] ?? 0,
            previousPickup: $previous?->pickup['points'] ?? null,
            previousPickupDice: $previous?->pickup['dice'] ?? 0,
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

        if ('pickup' === $type) {
            if ([] !== $state->dice || null === $state->pickup) {
                throw new IllegalMove('farkle.noPickup');
            }

            return $this->rolled($state, $playerId, [], pickup: true);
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
     * @param bool $pickup the first roll of a turn taking over the last bank: its dice left, its points (FarkleState::pickedUp)
     */
    private function rolled(FarkleState $state, string $playerId, array $keep, bool $pickup = false): Event
    {
        $dice = [];
        for ($i = $pickup ? $state->pickup['dice'] ?? 0 : $state->nextRollSize($keep); 0 < $i; $i--) {
            $dice[] = $this->randomizer->getInt(1, 6);
        }

        return new Event('rolled', $playerId, [
            'kept' => $keep,
            'dice' => $dice,
        ] + ($pickup ? [
            'pickup' => true,
        ] : []) + (null === $state->seats ? [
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
     * @return list<Event>
     */
    private function rematch(FarkleState $state, string $playerId): array
    {
        $seated = null !== $state->seats && \in_array($playerId, $state->seats, strict: true);
        $arrivedDuringSolo = null !== $state->seats && \in_array(self::Computer, $state->seats, strict: true) && ! $seated && $state->isPresent($playerId);
        if ((! $state->isOver() || ! $seated) && ! $arrivedDuringSolo) {
            throw new IllegalMove('farkle.noRematch');
        }

        return [new Event('matchStarted', $playerId, [], $state->matchNumber + 1)];
    }

    /**
     * the seats of the match, or the ones its first roll will fix: the present humans (MaxSeats at most), the computer
     * with a lone human, none in an empty room
     * @return list<string>
     */
    private function seatsOf(FarkleState $state): array
    {
        if (null !== $state->seats) {
            return $state->seats;
        }

        $humans = \array_slice($state->humans(), 0, self::MaxSeats);

        return 1 === \count($humans) ? [$humans[0], self::Computer] : $humans;
    }

    /**
     * a seatLeft for each seated human no longer in the room: the rotation skips them
     * (presence is not replayed, the events are: once written, the seat stays out even if they come back)
     * @return list<Event>
     */
    private function leavers(FarkleState $state): array
    {
        if (null === $state->seats || $state->isOver()) {
            return [];
        }

        return array_values(array_map(
            static fn (string $seat): Event => new Event('seatLeft', playerId: null, payload: [
                'player' => $seat,
            ], matchNumber: $state->matchNumber),
            array_filter($state->seats, static fn (string $seat): bool => self::Computer !== $seat && ! $state->isPresent($seat)),
        ));
    }

    /**
     * @param list<Event> $events
     */
    private function fold(FarkleState $state, array $events): FarkleState
    {
        foreach ($events as $event) {
            $state = $this->apply($state, $event);
        }

        return $state;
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

        return [] !== $seats && $playerId === $seats[FarkleState::starter($seats, $state->matchNumber)];
    }

    /**
     * every other seat of a match between humans, started and not over, has left the room: the player is alone
     */
    private function isAbandoned(FarkleState $state, string $playerId): bool
    {
        if (null === $state->seats || $state->isOver() || ! \in_array($playerId, $state->seats, strict: true)) {
            return false;
        }

        $others = array_diff($state->seats, [$playerId]);

        return ! \in_array(self::Computer, $others, strict: true) && [] === array_filter($others, $state->isPresent(...));
    }

    /**
     * @return list<string>
     */
    private function eventSeats(FarkleState $state, Event $event): array
    {
        return array_values(array_map(strval(...), (array) ($event->payload['seats'] ?? $state->seats ?? [])));
    }
}
