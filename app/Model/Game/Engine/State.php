<?php

declare(strict_types=1);

namespace App\Model\Game\Engine;

use App\Model\Game\Room\Value\Player;

/**
 * the state a GameEngine folds its events into
 */
interface State
{
    /**
     * @var list<Player> present in the room, in arrival order
     */
    public array $players {
        get;
    }
}
