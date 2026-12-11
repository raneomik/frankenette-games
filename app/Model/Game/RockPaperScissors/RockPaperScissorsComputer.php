<?php

declare(strict_types=1);

namespace App\Model\Game\RockPaperScissors;

use App\Model\Game\Engine\ComputerPlayer;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\RockPaperScissors\Value\Hand;
use Random\Randomizer;

/**
 * a hand drawn at random: with five hands each beating two, no choice does better against a human, and none can be read
 * @implements ComputerPlayer<RockPaperScissorsState>
 */
final readonly class RockPaperScissorsComputer implements ComputerPlayer
{
    public function __construct(
        private Randomizer $randomizer = new Randomizer(),
    ) {
    }

    /**
     * @param RockPaperScissorsState $state
     */
    public function move(State $state): Move
    {
        $hands = Hand::cases();

        return new Move('hand', [
            'hand' => $hands[$this->randomizer->getInt(0, \count($hands) - 1)]->value,
        ]);
    }
}
