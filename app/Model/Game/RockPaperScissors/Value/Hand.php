<?php

declare(strict_types=1);

namespace App\Model\Game\RockPaperScissors\Value;

use App\Model\Game\Engine\Value\Result;

enum Hand: string
{
    case Rock = 'rock';
    case Paper = 'paper';
    case Scissors = 'scissors';
    case Lizard = 'lizard';
    case Spock = 'spock';

    public function beats(self $opponent): bool
    {
        return in_array($opponent, match ($this) {
            self::Rock => [self::Scissors, self::Lizard],
            self::Paper => [self::Rock, self::Spock],
            self::Scissors => [self::Paper, self::Lizard],
            self::Lizard => [self::Paper, self::Spock],
            self::Spock => [self::Scissors, self::Rock],
        }, strict: true);
    }

    public function emoji(): string
    {
        return match ($this) {
            self::Rock => '👊',
            self::Paper => '✋',
            self::Scissors => '✌️',
            self::Lizard => '🤏',
            self::Spock => '🖖',
        };
    }

    public function outcome(self $opponent): Result
    {
        return match (true) {
            $this->beats($opponent) => Result::Win,
            $opponent->beats($this) => Result::Lose,
            default => Result::Draw,
        };
    }
}
