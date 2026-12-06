<?php

declare(strict_types=1);

namespace App\Model\Game\TicTacToe;

use App\Model\Game\Engine\State;
use App\Model\Game\Room\Value\Player;

final readonly class TicTacToeState implements State
{
    public const array Lines = [
        [0, 1, 2],
        [3, 4, 5],
        [6, 7, 8],
        [0, 3, 6],
        [1, 4, 7],
        [2, 5, 8],
        [0, 4, 8],
        [2, 4, 6],
    ];

    /**
     * @param list<Player> $players present in the room, in arrival order
     * @param array<int, string|null> $board cell 0..8 => userId (or the computer)
     * @param string|null $firstOfNextMatch O of the last finished match between two humans: starts the rematch
     * @param list<array{x: string, o: string, winner: string|null}> $results finished matches
     */
    public function __construct(
        public array $players,
        public int $matchNumber = 1,
        public array $board = [null, null, null, null, null, null, null, null, null],
        public ?string $x = null,
        public ?string $o = null,
        public ?string $firstOfNextMatch = null,
        public array $results = [],
    ) {
    }

    public function withMark(int $cell, string $playerId): self
    {
        $board = $this->board;
        $board[$cell] = $playerId;
        $x = $this->x ?? $playerId;
        $o = $this->o ?? ($playerId !== $x ? $playerId : null);
        $next = clone ($this, [
            'board' => $board,
            'x' => $x,
            'o' => $o,
        ]);

        if (! $next->isOver() || null === $o) {
            return $next;
        }

        return clone ($next, [
            'results' => [
                ...$this->results, [
                    'x' => $x,
                    'o' => $o,
                    'winner' => $next->winner(),
                ]],
            'firstOfNextMatch' => TicTacToeEngine::Computer === $o ? null : $o,
        ]);
    }

    public function newMatch(int $matchNumber): self
    {
        return new self(
            $this->players,
            $matchNumber,
            firstOfNextMatch: $this->isOver() ? $this->firstOfNextMatch : null, // an abandoned match decides nothing
            results: $this->results,
        );
    }

    /**
     * @return list<int> empty while nobody has three in a row
     */
    public function winningLine(): array
    {
        foreach (self::Lines as $line) {
            [$a, $b, $c] = $line;
            if (null !== $this->board[$a]
                && $this->board[$a] === $this->board[$b]
                && $this->board[$a] === $this->board[$c]
            ) {
                return $line;
            }
        }

        return [];
    }

    public function winner(): ?string
    {
        $line = $this->winningLine();

        return [] === $line ? null : $this->board[$line[0]];
    }

    public function isFull(): bool
    {
        return ! \in_array(needle: null, haystack: $this->board, strict: true);
    }

    public function isOver(): bool
    {
        return [] !== $this->winningLine() || $this->isFull();
    }

    public function marks(): int
    {
        return \count(array_filter($this->board, static fn (?string $cell): bool => null !== $cell));
    }

    public function isPresent(string $userId): bool
    {
        return [] !== array_filter($this->players, static fn (Player $player): bool => $player->userId === $userId);
    }

    /**
     * @return list<string> present user ids, in arrival order
     */
    public function humans(): array
    {
        return array_map(static fn (Player $player): string => $player->userId, $this->players);
    }

    public function username(string $userId): ?string
    {
        foreach ($this->players as $player) {
            if ($player->userId === $userId) {
                return $player->username;
            }
        }

        return null;
    }
}
