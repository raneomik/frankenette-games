<?php

declare(strict_types=1);

namespace App\Model\Game\Farkle;

use App\Model\Game\Engine\State;
use App\Model\Game\Farkle\Value\FarkleTurnLog;
use App\Model\Game\Room\Value\Player;

final readonly class FarkleState implements State
{
    /**
     * @param list<Player> $players present in the room, in arrival order
     * @param list<string>|null $seats the seats of the match, in playing order, fixed by its first roll
     * @param int $turn index in $seats of the player to play
     * @param array<string, int> $scores userId => banked points
     * @param list<int> $dice on the table, [] at the start of a turn
     * @param int $diceLeft dice the next roll throws when nothing is on the table
     * @param string|null $lastFarkle userId who just lost their turn
     * @param list<int> $farkledDice the roll that made $lastFarkle lose the turn ([] for a bank over the goal)
     * @param array{points: int, dice: int}|null $pickup the last bank, offered to the player to play until their first roll:
     *     the turn's points and the dice it left (1 to 5: a bank on hot dice offers nothing)
     * @param FarkleTurnLog $log the turns as played, for the recap only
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
        public array $farkledDice = [],
        public ?array $pickup = null,
        public FarkleTurnLog $log = new FarkleTurnLog(),
    ) {
    }

    /**
     * @param list<int> $kept indices in the dice on the table, all scoring
     * @param list<int> $dice
     * @param list<string> $seats used by the first roll of a match
     */
    public function withRoll(array $kept, array $dice, array $seats): self
    {
        $self = null === $this->seats ? clone ($this, [
            'seats' => $seats,
            'turn' => self::starter($seats, $this->matchNumber),
        ]) : $this;

        if (! FarkleScore::scores($dice)) {
            return $self->turnLost($dice);
        }

        return clone ($self, [
            'turnPoints' => $self->turnPoints + $self->keptPoints($kept),
            'dice' => $dice,
            'lastFarkle' => $self->keptFarkle(),
            'farkledDice' => null === $self->keptFarkle() ? [] : $self->farkledDice,
            'pickup' => null,
        ]);
    }

    /**
     * the player to play takes over the last bank: its points start their turn, its dice are the ones they roll (withRoll)
     */
    public function pickedUp(): self
    {
        return clone ($this, [
            'turnPoints' => $this->pickup['points'] ?? 0,
            'log' => $this->log->pickedUp($this->pickup),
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
        $left = \count($this->dice) - \count($kept);

        return clone ($this, [
            'scores' => $scores,
            'turnPoints' => 0,
            'dice' => [],
            'diceLeft' => 6,
            'lastFarkle' => $this->keptFarkle(),
            'farkledDice' => null === $this->keptFarkle() ? [] : $this->farkledDice,
            'winner' => $won ? $current : null,
            'turn' => $won ? $this->turn : $this->nextTurn(),
            'pickup' => ! $won && 0 < $left ? [
                'points' => $this->turnPoints + $this->keptPoints($kept),
                'dice' => $left,
            ] : null,
        ]);
    }

    /**
     * @param list<string>|null $seats null: the first roll fixes them
     */
    public function newMatch(int $matchNumber, ?array $seats = null): self
    {
        return new self($this->players, $matchNumber, $seats, null === $seats ? 0 : self::starter($seats, $matchNumber));
    }

    /**
     * the first seat starts, the next seat the next match, and so on; never the computer (nobody would trigger its turn)
     * @param list<string> $seats
     */
    public static function starter(array $seats, int $matchNumber): int
    {
        $turn = ($matchNumber - 1) % max(1, \count($seats));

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
        return array_column($this->players, 'userId');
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

    /**
     * records the move in the log: the turn in progress, then, once it ends, the finished turn
     * @param list<int> $kept
     * @param list<int>|null $dice null for a bank
     */
    public function withTurnRecord(self $before, string $playerId, array $kept, ?array $dice): self
    {
        $log = $this->log->played($kept, $dice);
        if ($this->current() !== $playerId || $this->isOver()) {
            $banked = $this->score($playerId) - $before->score($playerId);
            $log = $log->closed($playerId, 0 < $banked ? $banked : null);
        }

        return clone ($this, [
            'log' => $log,
        ]);
    }

    /**
     * @param list<int> $dice the roll that scored nothing, shown to everyone; none for a bank over the goal
     */
    private function turnLost(array $dice = []): self
    {
        $kept = $this->keptFarkle();

        return clone ($this, [
            'turnPoints' => 0,
            'dice' => [],
            'diceLeft' => 6,
            'lastFarkle' => $kept ?? $this->current(),
            'farkledDice' => null === $kept ? $dice : $this->farkledDice,
            'turn' => $this->nextTurn(),
            'pickup' => null,
        ]);
    }

    private function nextTurn(): int
    {
        return ($this->turn + 1) % \count((array) $this->seats);
    }

    /**
     * a seated player left the room during the match: out of the rotation, their turn in progress is dropped, their score stays
     */
    public function withoutSeat(string $userId): self
    {
        $index = array_search($userId, (array) $this->seats, strict: true);
        if (false === $index) {
            return $this;
        }

        $seats = array_values(array_diff((array) $this->seats, [$userId]));
        $wasCurrent = $index === $this->turn;
        $self = clone ($this, [
            'seats' => $seats,
            // the next seat slides into the leaver's index
            'turn' => ($index < $this->turn ? $this->turn - 1 : $this->turn) % max(1, \count($seats)),
        ]);

        return $wasCurrent ? clone ($self, [
            'turnPoints' => 0,
            'dice' => [],
            'diceLeft' => 6,
            'pickup' => null,
            'log' => new FarkleTurnLog(previous: $this->log->previous),
        ]) : $self;
    }
}
