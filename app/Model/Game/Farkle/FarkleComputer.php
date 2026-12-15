<?php

declare(strict_types=1);

namespace App\Model\Game\Farkle;

use App\Model\Game\Engine\ComputerPlayer;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Move;
use Random\Randomizer;

/**
 * keeps every scoring die, but near the goal the most points that do not pass it; banks at BanksAt (FarkleEngine::OpeningPoints to open), with 2 dice or fewer left, or on
 * the goal; every die scored, it rolls on but on the goal; takes over the previous bank with 3 dice or more, or 2 for PickUpWorthWith points; 1 time in
 * $mistakeOneIn, it gets that take-over choice wrong: beatable, not silly
 * @implements ComputerPlayer<FarkleState>
 */
final readonly class FarkleComputer implements ComputerPlayer
{
    public const int BanksAt = 300;

    public const int PickUpWorthWith = 1000;

    /**
     * @param int $mistakeOneIn 0: never wrong (tests), 1: always
     */
    public function __construct(
        private Randomizer $randomizer = new Randomizer(),
        private int $mistakeOneIn = 10,
    ) {
    }

    /**
     * @param FarkleState $state
     */
    public function move(State $state): Move
    {
        if ([] === $state->dice) {
            return null !== $state->pickup && $this->picksUp($state, $state->pickup)
                ? new Move('pickup')
                : new Move('roll', [
                    'keep' => [],
                ])
            ;
        }

        $keep = FarkleScore::scoringIndices($state->dice);
        $score = $state->score(FarkleEngine::Computer);
        $remaining = FarkleEngine::Goal - $score - $state->turnPoints;
        if ($state->keptPoints($keep) > $remaining) {
            $keep = $this->towardGoal($state->dice, $remaining) ?? $keep; // every selection passes the goal: the turn is lost anyway
        }
        $points = $state->turnPoints + $state->keptPoints($keep);
        $left = \count($state->dice) - \count($keep);
        $mayBank = 0 < $score || FarkleEngine::OpeningPoints <= $points;
        // every die scored: 6 fresh dice almost never farkle, roll on unless it wins
        $wantsBank = FarkleEngine::Goal === $score + $points;
        $wantsBank = $wantsBank || (
            0 < $left
            && (
                2 >= $left
                || (
                    0 < $score
                        ? self::BanksAt
                        : FarkleEngine::OpeningPoints
                ) <= $points
            )
        );

        return new Move($mayBank && $wantsBank ? 'bank' : 'roll', [
            'keep' => $keep,
        ]);
    }

    /**
     * keeping every scoring die would pass the goal: the most points that do not (null: every selection does)
     * @param list<int> $dice
     * @return list<int>|null
     */
    private function towardGoal(array $dice, int $remaining): ?array
    {
        $selections = FarkleScore::selections($dice);
        $best = 0; // mask 0: nothing kept, 0 points
        foreach ($selections as $mask => $points) {
            if (null !== $points && $points <= $remaining && $points > $selections[$best]) {
                $best = $mask;
            }
        }

        return 0 === $best ? null : array_keys(
            array_filter(
                $dice,
                static fn (int $index): bool => 0 !== ($best & (1 << $index)),
                ARRAY_FILTER_USE_KEY,
            )
        )
        ;
    }

    /**
     * @param array{points: int, dice: int} $pickup
     */
    private function picksUp(FarkleState $state, array $pickup): bool
    {
        // past the goal, any bank would lose the turn: never worth it, mistake or not
        if (FarkleEngine::Goal < $state->score(FarkleEngine::Computer) + $pickup['points']) {
            return false;
        }

        $worth = 3 <= $pickup['dice']
            || (
                2 === $pickup['dice'] && self::PickUpWorthWith <= $pickup['points']
            );
        $mistake = 0 < $this->mistakeOneIn && 1 === $this->randomizer->getInt(1, $this->mistakeOneIn);

        return $mistake ? ! $worth : $worth;
    }
}
