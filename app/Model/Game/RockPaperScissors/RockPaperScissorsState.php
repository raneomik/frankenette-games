<?php

declare(strict_types=1);

namespace App\Model\Game\RockPaperScissors;

use App\Model\Game\Engine\State;
use App\Model\Game\RockPaperScissors\Value\Hand;
use App\Model\Game\Room\Value\Player;

final readonly class RockPaperScissorsState implements State
{
    /**
     * @param list<Player> $players in arrival order
     * @param array<int, array<string, Hand>> $rounds round => userId => hand
     */
    public function __construct(
        public array $players,
        public array $rounds = [],
    ) {
    }

    /**
     * shortcut: opponent = last other player who entered the room; 3+ players are not handled — switch to stable seats with the turn-based games
     */
    public function opponent(string $userId): ?Player
    {
        $others = array_filter($this->players, static fn (Player $player): bool => $player->userId !== $userId);

        return [] === $others ? null : end($others);
    }

    /**
     * last round played by this player (0 if they have not played yet)
     */
    public function round(string $userId): int
    {
        $played = array_keys(array_filter($this->rounds, static fn (array $hands): bool => isset($hands[$userId])));

        return [] === $played ? 0 : max($played);
    }
}
