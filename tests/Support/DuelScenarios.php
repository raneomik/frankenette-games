<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Model\Game\RockPaperScissors\Value\DuelState;
use App\Model\Game\RockPaperScissors\Value\Hand;

final class DuelScenarios
{
    /**
     * players in arrival order (userId => username), moves [userId, hand, round], viewer, expected state
     * @return array<string, array{players: array<string, string>, moves: list<array{string, string, int}>, viewer: string, expected: DuelState}>
     */
    public static function all(): array
    {
        $ab = [
            'a' => 'Alice',
            'b' => 'Bob',
        ];

        return [
            'a played, seen by a' => [
                'players' => $ab,
                'moves' => [['a', 'rock', 1]],
                'viewer' => 'a',
                'expected' => new DuelState('Bob'),
            ],
            'a played, seen by b' => [
                'players' => $ab,
                'moves' => [['a', 'rock', 1]],
                'viewer' => 'b',
                'expected' => new DuelState('Alice', opponentPlayed: true),
            ],
            'round complete' => [
                'players' => $ab,
                'moves' => [['a', 'rock', 1], ['b', 'scissors', 1]],
                'viewer' => 'a',
                'expected' => new DuelState('Bob', revealed: Hand::Scissors, mine: Hand::Rock, myScore: 1),
            ],
            'two rounds' => [
                'players' => $ab,
                'moves' => [['a', 'rock', 1], ['b', 'scissors', 1], ['a', 'paper', 2], ['b', 'scissors', 2]],
                'viewer' => 'a',
                'expected' => new DuelState('Bob', revealed: Hand::Scissors, mine: Hand::Paper, myScore: 1, theirScore: 1),
            ],
            'third player replaces the opponent' => [
                'players' => $ab + [
                    'c' => 'Carol',
                ],
                'moves' => [['a', 'rock', 1], ['b', 'paper', 1]],
                'viewer' => 'a',
                'expected' => new DuelState('Carol'),
            ],
            'alone' => [
                'players' => [
                    'a' => 'Alice',
                ],
                'moves' => [],
                'viewer' => 'a',
                'expected' => new DuelState(),
            ],
        ];
    }
}
