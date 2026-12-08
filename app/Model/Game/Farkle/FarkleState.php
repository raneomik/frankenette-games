<?php

declare(strict_types=1);

namespace App\Model\Game\Farkle;

use App\Model\Game\Engine\State;
use App\Model\Game\Room\Value\Player;

final readonly class FarkleState implements State
{
    /**
     * @param list<Player> $players present in the room, in arrival order
     * @param array{string, string}|null $seats the two seats of the match, fixed by its first roll
     * @param int $turn 0 or 1: index in $seats of the player to play
     * @param array<string, int> $scores userId => banked points
     * @param list<int> $dice on the table, [] at the start of a turn
     * @param int $diceLeft dice the next roll throws when nothing is on the table
     * @param string|null $lastFarkle userId who just lost their turn
     */
    public function __construct(
        public array $players,
        public int $matchNumber = 1,
        public ?array $seats = null,
        public int $turn = 0,
        public array $scores = [],
        public int $turnPoints = 0,
        public array $dice = [],
        public int $diceLeft = 6,
        public ?string $lastFarkle = null,
        public ?string $winner = null,
    ) {
    }

    /**
     * @param list<int> $kept indices in the dice on the table, all scoring
     * @param list<int> $dice
     * @param array{string, string} $seats used by the first roll of a match
     */
    public function withRoll(array $kept, array $dice, array $seats): self
    {
        $self = null === $this->seats ? clone ($this, [
            'seats' => $seats,
            'turn' => self::starter($seats, $this->matchNumber),
        ]) : $this;

        if (! FarkleScore::scores($dice)) {
            return $self->turnLost();
        }

        return clone ($self, [
            'turnPoints' => $self->turnPoints + $self->keptPoints($kept),
            'dice' => $dice,
            'lastFarkle' => $self->keptFarkle(),
        ]);
    }

    /**
     * @param list<int> $kept
     */
    public function withBank(array $kept): self
    {
        $current = (string) $this->current();
        $score = $this->score($current) + $this->turnPoints + $this->keptPoints($kept);
        if (FarkleEngine::Goal < $score) {
            return $this->turnLost();
        }

        $scores = $this->scores;
        $scores[$current] = $score;
        $won = FarkleEngine::Goal === $score;

        return clone ($this, [
            'scores' => $scores,
            'turnPoints' => 0,
            'dice' => [],
            'diceLeft' => 6,
            'lastFarkle' => $this->keptFarkle(),
            'winner' => $won ? $current : null,
            'turn' => $won ? $this->turn : 1 - $this->turn,
        ]);
    }

    /**
     * @param array{string, string}|null $seats null: the first roll fixes them
     */
    public function newMatch(int $matchNumber, ?array $seats = null): self
    {
        return new self($this->players, $matchNumber, $seats, null === $seats ? 0 : self::starter($seats, $matchNumber));
    }

    /**
     * the first seat starts, the second seat the next match; never the computer (nobody would trigger its turn)
     * @param array{string, string} $seats
     */
    public static function starter(array $seats, int $matchNumber): int
    {
        $turn = ($matchNumber - 1) % 2;

        return FarkleEngine::Computer === $seats[$turn] ? 0 : $turn;
    }

    public function current(): ?string
    {
        return $this->seats[$this->turn] ?? null;
    }

    public function score(string $userId): int
    {
        return $this->scores[$userId] ?? 0;
    }

    public function isOver(): bool
    {
        return null !== $this->winner;
    }

    /**
     * @param list<int> $kept
     */
    public function keptPoints(array $kept): int
    {
        return FarkleScore::points(array_map(fn (int $index): int => $this->dice[$index], $kept)) ?? 0;
    }

    /**
     * dice the next roll throws after $kept are set aside: all 6 again once every die has scored
     * @param list<int> $kept
     */
    public function nextRollSize(array $kept): int
    {
        if ([] === $this->dice) {
            return $this->diceLeft;
        }

        return \count($this->dice) - \count($kept) ?: 6;
    }

    public function isPresent(string $userId): bool
    {
        return \in_array($userId, $this->humans(), strict: true);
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

    /**
     * a human's move clears the last farkle; the computer's turn, played in the same request, keeps the human's
     */
    private function keptFarkle(): ?string
    {
        return FarkleEngine::Computer === $this->current() && FarkleEngine::Computer !== $this->lastFarkle ? $this->lastFarkle : null;
    }

    private function turnLost(): self
    {
        return clone ($this, [
            'turnPoints' => 0,
            'dice' => [],
            'diceLeft' => 6,
            'lastFarkle' => $this->keptFarkle() ?? $this->current(),
            'turn' => 1 - $this->turn,
        ]);
    }
}
