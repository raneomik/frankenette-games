<?php

declare(strict_types=1);

namespace App\Model\Game\Farkle\Value;

/**
 * a turn once over, for the recap the other player sees until their first roll
 */
final readonly class FinishedTurn
{
    /**
     * @param list<array{dice: list<int>, kept: list<int>}> $rolls roll by roll
     * @param int|null $banked null: the turn was lost
     * @param array{points: int, dice: int}|null $pickup the bank it started by taking over
     */
    public function __construct(
        public string $player,
        public array $rolls,
        public ?int $banked = null,
        public ?array $pickup = null,
    ) {
    }
}
