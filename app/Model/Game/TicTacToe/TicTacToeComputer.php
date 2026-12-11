<?php

declare(strict_types=1);

namespace App\Model\Game\TicTacToe;

use App\Model\Game\Engine\ComputerPlayer;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Move;
use Random\Randomizer;

/**
 * minimax as O; 1 time in $mistakeOneIn it plays its second-best cell (never when it can win at once or must block):
 * beatable, not silly
 * @implements ComputerPlayer<TicTacToeState>
 */
final readonly class TicTacToeComputer implements ComputerPlayer
{
    public const int MistakeOneIn = 10;

    /**
     * @param int $mistakeOneIn 0: never wrong (tests), 1: always (but where a mistake would be obvious)
     */
    public function __construct(
        private Randomizer $randomizer = new Randomizer(),
        private int $mistakeOneIn = self::MistakeOneIn,
    ) {
    }

    /**
     * @param TicTacToeState $state
     */
    public function move(State $state): Move
    {
        $mistake = 0 < $this->mistakeOneIn && 1 === $this->randomizer->getInt(1, $this->mistakeOneIn);

        return new Move('mark', [
            'cell' => $mistake ? $this->mistake($state) : $this->bestCell($state),
        ]);
    }

    /**
     * minimax score of each free cell for the computer (O) to move: the higher, the better for it
     * @return array<int, int> cell => score
     */
    public function scores(TicTacToeState $state): array
    {
        $human = array_map(static fn (?string $owner): ?string => null === $owner || TicTacToeEngine::Computer === $owner ? $owner : 'human', $state->board);
        $scores = [];
        foreach ($human as $cell => $owner) {
            if (null === $owner) {
                $board = $human;
                $board[$cell] = TicTacToeEngine::Computer;
                $scores[$cell] = self::minimax($board, computerToPlay: false);
            }
        }

        return $scores;
    }

    /**
     * minimax for the computer (O) to move; between equal cells, the smallest
     */
    public function bestCell(TicTacToeState $state): int
    {
        $scores = $this->scores($state);

        return [] === $scores ? throw new \LogicException('No free cell') : array_keys($scores, max($scores), strict: true)[0];
    }

    /**
     * a cell with the next best score; the best one when the mistake would be obvious (a win at once missed, a threat not blocked)
     * or when every cell is worth the same
     */
    private function mistake(TicTacToeState $state): int
    {
        $scores = $this->scores($state);
        if ([] === $scores) {
            return $this->bestCell($state);
        }

        $best = max($scores);
        $worse = array_filter($scores, static fn (int $score): bool => $score < $best);
        if ([] === $worse || $this->completesLine($state, TicTacToeEngine::Computer) || $this->completesLine($state, (string) $state->x)) {
            return $this->bestCell($state);
        }

        $secondBest = array_keys($worse, max($worse), strict: true);

        return $secondBest[$this->randomizer->getInt(0, \count($secondBest) - 1)];
    }

    /**
     * one free cell gives $owner three in a row
     */
    private function completesLine(TicTacToeState $state, string $owner): bool
    {
        foreach ($state->board as $cell => $current) {
            if (null === $current) {
                $board = $state->board;
                $board[$cell] = $owner;
                if ($owner === new TicTacToeState([], board: $board)->winner()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<int, string|null> $board
     * @return int > 0 the computer wins, < 0 it loses, 0 draw (perfect play from here); the sooner the result, the larger |score|
     */
    private static function minimax(array $board, bool $computerToPlay): int
    {
        static $known = []; // at most 3^9 boards
        $key = implode(
            ',',
            array_map(
                static fn (?string $owner): string => null === $owner
                    ? '.'
                    : (TicTacToeEngine::Computer === $owner ? 'o' : 'x'),
                $board
            )
        ) . (int) $computerToPlay;

        if (isset($known[$key])) {
            return $known[$key];
        }

        $position = new TicTacToeState([], board: $board);
        $winner = $position->winner();
        if (null !== $winner || $position->isFull()) {
            $sooner = 10 - $position->marks();

            return $known[$key] = null === $winner ? 0 : (TicTacToeEngine::Computer === $winner ? $sooner : -$sooner);
        }

        $best = $computerToPlay ? \PHP_INT_MIN : \PHP_INT_MAX;
        foreach ($board as $cell => $owner) {
            if (null !== $owner) {
                continue;
            }

            $next = $board;
            $next[$cell] = $computerToPlay ? TicTacToeEngine::Computer : 'human';
            $score = self::minimax($next, ! $computerToPlay);
            $best = $computerToPlay ? max($best, $score) : min($best, $score);
        }

        return $known[$key] = $best;
    }
}
