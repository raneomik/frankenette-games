<?php

declare(strict_types=1);

namespace App\Model\Game\RockPaperScissors;

use App\Model\Game\Engine\ComputerPlayer;
use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\GameEngine;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Event;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Engine\Value\Result;
use App\Model\Game\Engine\Value\Seats;
use App\Model\Game\RockPaperScissors\Value\DuelState;
use App\Model\Game\RockPaperScissors\Value\Hand;
use Random\Randomizer;

/**
 * simultaneous rounds: both players choose a hand, it is revealed once both have played
 * @implements GameEngine<RockPaperScissorsState, DuelState>
 */
final readonly class RockPaperScissorsEngine implements GameEngine
{
    /**
     * @var ComputerPlayer<RockPaperScissorsState>
     */
    private ComputerPlayer $computer;

    /**
     * @param ComputerPlayer<RockPaperScissorsState>|null $computer default: RockPaperScissorsComputer, drawing from the same randomizer
     */
    public function __construct(
        Randomizer $randomizer = new Randomizer(),
        ?ComputerPlayer $computer = null,
    ) {
        $this->computer = $computer ?? new RockPaperScissorsComputer($randomizer);
    }

    public function key(): string
    {
        return 'rps';
    }

    public function seats(): Seats
    {
        return new Seats(2, 2);
    }

    public function start(array $players): State
    {
        return new RockPaperScissorsState($players);
    }

    public function decide(State $state, string $playerId, Move $move): array
    {
        $hand = Hand::tryFrom((string) ($move->payload['hand'] ?? '')) ?? throw new IllegalMove('rps.unknownHand');
        $opponent = $state->opponent($playerId) ?? throw new IllegalMove('rps.noOpponent');

        // one move per round: wait until the opponent has played the current round
        $myRound = $state->round($playerId);
        if ($myRound > $state->round($opponent->userId)) {
            throw new IllegalMove('rps.notYet');
        }

        return [new Event('handChosen', $playerId, [
            'hand' => $hand->value,
            'round' => $myRound + 1,
        ])];
    }

    public function apply(State $state, Event $event): State
    {
        if ('handChosen' !== $event->type || null === $event->playerId) {
            return $state;
        }

        $rounds = $state->rounds;
        $rounds[(int) $event->payload['round']][$event->playerId] = Hand::from((string) $event->payload['hand']);

        return new RockPaperScissorsState($state->players, $rounds);
    }

    /**
     * Duel state as seen by $viewerId: the opponent, whether they already played the current round, and their hand once the round is complete.
     */
    public function view(State $state, string $viewerId): DuelState
    {
        $opponent = $state->opponent($viewerId);
        if (null === $opponent) {
            return new DuelState();
        }

        $me = $viewerId;
        $them = $opponent->userId;

        // score on complete rounds between us two only
        $myScore = $theirScore = 0;
        foreach ($state->rounds as $hands) {
            if (isset($hands[$me], $hands[$them])) {
                match ($hands[$me]->outcome($hands[$them])) {
                    Result::Win => $myScore++,
                    Result::Lose => $theirScore++,
                    Result::Draw => null,
                };
            }
        }

        $myRound = $state->round($me);
        $theirRound = $state->round($them);
        $complete = 0 < $myRound && $myRound === $theirRound;

        return new DuelState(
            $opponent->username,
            $theirRound > $myRound,
            $complete ? $state->rounds[$myRound][$them] : null,
            $complete ? $state->rounds[$myRound][$me] : null,
            $myScore,
            $theirScore,
        );
    }

    public function isOver(State $state): bool
    {
        return false;
    }

    /**
     * while waiting for an opponent: the computer draws a hand, nothing is stored (no rounds or score to mix with the future duel)
     */
    public function solo(Hand $mine, string $computerName): DuelState
    {
        // nothing stored: the computer plays against a table with no rounds
        $hand = Hand::tryFrom((string) ($this->computer->move(new RockPaperScissorsState([]))->payload['hand'] ?? ''))
            ?? throw new \LogicException('The computer chose no hand');

        return new DuelState($computerName, revealed: $hand, mine: $mine, solo: true);
    }
}
