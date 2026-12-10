<?php

declare(strict_types=1);

namespace App\Model\Game\Farkle\Value;

/**
 * what the turns looked like, for display only: no rule reads it (FarkleState keeps what decides the moves)
 */
final readonly class FarkleTurnLog
{
    /**
     * @param list<array{dice: list<int>, kept: list<int>}> $rolls the turn in progress, roll by roll
     * @param array{points: int, dice: int}|null $pickup the bank the turn in progress started by taking over
     * @param FinishedTurn|null $previous the last finished turn, kept until the next player's first roll
     */
    public function __construct(
        public array $rolls = [],
        public ?array $pickup = null,
        public ?FinishedTurn $previous = null,
    ) {
    }

    /**
     * @param array{points: int, dice: int}|null $pickup
     */
    public function pickedUp(?array $pickup): self
    {
        return clone ($this, [
            'pickup' => $pickup,
        ]);
    }

    /**
     * the dice kept from the last roll, then the new roll if any
     * @param list<int> $kept
     * @param list<int>|null $dice null for a bank
     */
    public function played(array $kept, ?array $dice): self
    {
        $rolls = $this->rolls;
        $last = array_pop($rolls);
        if (null !== $last) {
            $rolls[] = [
                'dice' => $last['dice'],
                'kept' => $kept,
            ];
        }

        if (null !== $dice) {
            $rolls[] = [
                'dice' => $dice,
                'kept' => [],
            ];
        }

        return clone ($this, [
            'rolls' => $rolls,
            // the first roll of a turn ends the recap of the one before
            'previous' => [] === $this->rolls ? null : $this->previous,
        ]);
    }

    /**
     * @param int|null $banked null: the turn was lost
     */
    public function closed(string $player, ?int $banked): self
    {
        return new self(previous: new FinishedTurn($player, $this->rolls, $banked, $this->pickup));
    }

    /**
     * the one who played the turn saw it live
     */
    public function previousFor(string $viewerId): ?FinishedTurn
    {
        return $viewerId === $this->previous?->player ? null : $this->previous;
    }
}
