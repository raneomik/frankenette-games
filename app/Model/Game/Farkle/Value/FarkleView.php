<?php

declare(strict_types=1);

namespace App\Model\Game\Farkle\Value;

use App\Model\Game\Engine\Value\Result;
use App\Model\Game\Engine\Value\TurnView;

/**
 * the table as seen by one viewer (player or spectator: from the first seat)
 */
final readonly class FarkleView implements TurnView
{
    /**
     * @param list<int> $dice on the table
     * @param list<array{name: string|null, score: int, me: bool, current: bool}> $seats in playing order from the viewer's (from the first seat for a spectator), name null: the computer
     * @param list<int> $farkledDice
     * @param list<array{dice: list<int>, kept: list<int>}> $previousRolls the previous player's turn, roll by roll
     * @param list<int|null> $keepPoints points of each selection of the dice, by bit mask (bit i = die i), null: a die does not score; [] when not my turn
     */
    public function __construct(
        public array $dice = [],
        public int $diceLeft = 6,
        public int $turnPoints = 0,
        public bool $myTurn = false,
        public bool $canRoll = false,
        public bool $canBank = false,
        public int $myScore = 0,
        public ?string $myName = null,
        public array $seats = [],
        public ?string $currentName = null, // the player to play, null: the computer (or nobody yet)
        public ?string $lastFarkle = null, // username, '' for the computer
        public bool $myFarkle = false, // the last farkle is the viewer's own: "you lose your turn"
        public array $farkledDice = [], // the roll that lost the turn
        public ?Result $outcome = null,
        public bool $canRematch = false,
        public bool $solo = false,
        public bool $spectator = false,
        public bool $waiting = false,
        public ?string $previousPlayer = null, // username, '' for the computer
        public array $previousRolls = [],
        public ?int $previousBanked = null, // null: the turn was lost
        public array $keepPoints = [],
        public bool $canPickup = false, // my turn starts and the previous bank left dice: roll them, its points first
        public int $pickupPoints = 0,
        public int $pickupDice = 0,
        public ?int $previousPickup = null, // the previous turn started by taking over a bank: its points
        public int $previousPickupDice = 0,
    ) {
    }
}
