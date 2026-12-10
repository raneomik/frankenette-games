<?php

declare(strict_types=1);

namespace App\Model\Game\TicTacToe\Value;

use App\Model\Game\Engine\Value\Result;
use App\Model\Game\Engine\Value\TurnView;

/**
 * the board as seen by one viewer (player or spectator)
 */
final readonly class TicTacToeView implements TurnView
{
    /**
     * @param list<'X'|'O'|null> $cells
     * @param list<int> $winningLine
     */
    public function __construct(
        public array $cells = [null, null, null, null, null, null, null, null, null],
        public ?string $mySymbol = null,
        public bool $myTurn = false,
        public ?string $xName = null, // null: the computer (or nobody yet)
        public ?string $oName = null,
        public ?Result $outcome = null,
        public array $winningLine = [],
        public int $myScore = 0,
        public int $theirScore = 0,
        public bool $canRematch = false,
        public bool $solo = false,
        public bool $spectator = false,
        public bool $waiting = false,
    ) {
    }
}
