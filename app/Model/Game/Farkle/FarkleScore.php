<?php

declare(strict_types=1);

namespace App\Model\Game\Farkle;

/**
 * the scoring rules: 1 = 100, 5 = 50, three of a kind = face × 100 (three 1s = 1000), doubled by each die past three
 * (four 4s = 800, five = 1600, six = 3200), straight 1-6 = 1500, three pairs = 600 (three different faces, two each)
 */
final class FarkleScore
{
    public const int Straight = 1500;

    public const int ThreePairs = 600;

    /**
     * @param list<int> $dice
     * @return int|null null when one of the dice does not score
     */
    public static function points(array $dice): ?int
    {
        return \count(self::scoringIndices($dice)) === \count($dice) ? self::sum($dice) : null;
    }

    /**
     * the points of every selection of the dice, by bit mask (bit i = die i)
     * @param list<int> $dice at most 6: 64 selections
     * @return list<int|null> null: a die of the selection does not score
     */
    public static function selections(array $dice): array
    {
        return array_map(
            static fn (int $mask): ?int => self::points(array_values(array_filter($dice, static fn (int $index): bool => 0 !== ($mask & (1 << $index)), ARRAY_FILTER_USE_KEY))),
            range(0, (1 << \count($dice)) - 1),
        );
    }

    /**
     * @param list<int> $dice
     * @return list<int> ascending
     */
    public static function scoringIndices(array $dice): array
    {
        if (self::isStraight($dice) || self::isThreePairs($dice)) {
            return array_keys($dice);
        }

        $indices = [];
        foreach (self::byFace($dice) as $face => $at) {
            if (3 <= \count($at) || \in_array($face, [1, 5], strict: true)) {
                $indices = [...$indices, ...$at];
            }
        }
        sort($indices);

        return $indices;
    }

    /**
     * @param list<int> $dice
     */
    public static function scores(array $dice): bool
    {
        return [] !== self::scoringIndices($dice);
    }

    /**
     * @param list<int> $dice all scoring
     */
    private static function sum(array $dice): int
    {
        if (self::isStraight($dice)) {
            return self::Straight;
        }

        if (self::isThreePairs($dice)) {
            return self::ThreePairs;
        }

        $points = 0;
        foreach (self::byFace($dice) as $face => $at) {
            $count = \count($at);
            $points += 3 <= $count
                ? (1 === $face ? 1000 : $face * 100) * 2 ** ($count - 3)
                : $count * match ($face) {
                    1 => 100,
                    5 => 50,
                    default => 0,
                };
        }

        return $points;
    }

    /**
     * @param list<int> $dice
     */
    private static function isStraight(array $dice): bool
    {
        $sorted = $dice;
        sort($sorted);

        return [1, 2, 3, 4, 5, 6] === $sorted;
    }

    /**
     * three different faces, two dice each (four of a kind and a pair is not three pairs)
     * @param list<int> $dice
     */
    private static function isThreePairs(array $dice): bool
    {
        $counts = array_map(\count(...), self::byFace($dice));

        return 6 === \count($dice) && 3 === \count($counts) && [2] === array_values(array_unique($counts));
    }

    /**
     * @param list<int> $dice
     * @return array<int, list<int>> face => indices
     */
    private static function byFace(array $dice): array
    {
        $byFace = [];
        foreach ($dice as $index => $face) {
            $byFace[$face][] = $index;
        }

        return $byFace;
    }
}
