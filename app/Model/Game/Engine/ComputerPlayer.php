<?php

declare(strict_types=1);

namespace App\Model\Game\Engine;

use App\Model\Game\Engine\Value\Move;

/**
 * the computer's choice of move in one game: the engine keeps the rules and validates the move like a human's,
 * so the computer cannot play what a player could not
 * @template TState of State
 */
interface ComputerPlayer
{
    /**
     * @param TState $state the computer to play
     */
    public function move(State $state): Move;
}
