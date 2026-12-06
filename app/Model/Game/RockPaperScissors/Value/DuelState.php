<?php

declare(strict_types=1);

namespace App\Model\Game\RockPaperScissors\Value;

use App\Model\Game\Engine\Value\Result;

readonly class DuelState
{
    public function __construct(
        public ?string $opponent = null,
        public bool $opponentPlayed = false,
        public ?Hand $revealed = null, // opponent's hand in the last complete round
        public ?Hand $mine = null,     // my hand in that same round
        public int $myScore = 0,
        public int $theirScore = 0,
        public bool $solo = false,     // game against the computer, no cumulative score
    ) {
    }

    /**
     * my result in the last round; null = nothing revealed
     */
    public function outcome(): ?Result
    {
        return $this->mine instanceof Hand && $this->revealed instanceof Hand
            ? $this->mine->outcome($this->revealed)
            : null;
    }
}
