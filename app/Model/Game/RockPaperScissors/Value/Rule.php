<?php

declare(strict_types=1);

namespace App\Model\Game\RockPaperScissors\Value;

readonly class Rule
{
    public function __construct(
        public Hand $player,
        public Hand $opponent,
    ) {
    }

    public function isAWin(): bool
    {
        return $this->player->beats($this->opponent);
    }
}
