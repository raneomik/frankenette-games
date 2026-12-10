<?php

declare(strict_types=1);

namespace App\Model\Game\Engine\Value;

/**
 * what a turn-based game's view tells about its viewer, whatever the game: their turn, or only watching
 */
interface TurnView
{
    public bool $myTurn {
        get;
    }

    public bool $spectator {
        get;
    }
}
