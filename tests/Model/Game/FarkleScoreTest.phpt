<?php

/**
 * TEST: farkle scoring rules
 */

declare(strict_types=1);

use App\Model\Game\Farkle\FarkleScore;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';

test('points: every die must score', function (): void {
    Assert::same(100, FarkleScore::points([1]));
    Assert::same(50, FarkleScore::points([5]));
    Assert::same(1000, FarkleScore::points([1, 1, 1]));
    Assert::same(2000, FarkleScore::points([1, 1, 1, 1])); // each die past three doubles
    Assert::same(8000, FarkleScore::points([1, 1, 1, 1, 1, 1]));
    Assert::same(800, FarkleScore::points([4, 4, 4, 4]));
    Assert::same(1600, FarkleScore::points([4, 4, 4, 4, 4]));
    Assert::same(1000, FarkleScore::points([5, 5, 5, 5]));
    Assert::same(300, FarkleScore::points([3, 3, 3]));
    Assert::same(1600, FarkleScore::points([2, 2, 2, 2, 2, 2]));
    Assert::same(750, FarkleScore::points([3, 3, 3, 3, 1, 5])); // 600 + 100 + 50
    Assert::same(1500, FarkleScore::points([4, 2, 6, 1, 3, 5]));
    Assert::same(600, FarkleScore::points([2, 4, 2, 6, 4, 6])); // three pairs
    Assert::same(600, FarkleScore::points([1, 1, 5, 5, 3, 3])); // three pairs, not 1s and 5s alone (the 3s would not score)
    Assert::null(FarkleScore::points([2, 2, 2, 2, 3, 3])); // four of a kind and a pair: not three pairs
    Assert::same(2100, FarkleScore::points([1, 1, 1, 1, 5, 5])); // nor here: 2000 + 50 + 50
    Assert::null(FarkleScore::points([2, 2, 4, 4])); // two pairs
    Assert::same(450, FarkleScore::points([4, 4, 4, 5]));
    Assert::same(0, FarkleScore::points([]));
    Assert::null(FarkleScore::points([3]));
    Assert::same(600, FarkleScore::points([3, 3, 3, 3]));
    Assert::null(FarkleScore::points([3, 3]));
    Assert::null(FarkleScore::points([1, 2]));
});

test('scoringIndices: the dice worth keeping', function (): void {
    Assert::same([0, 1, 2, 3, 4, 5], FarkleScore::scoringIndices([6, 5, 4, 3, 2, 1]));
    Assert::same([0, 2, 3, 4], FarkleScore::scoringIndices([1, 6, 3, 3, 3, 2]));
    Assert::same([0, 1, 2, 3, 4], FarkleScore::scoringIndices([3, 3, 3, 3, 5]));
    Assert::same([0, 1, 3], FarkleScore::scoringIndices([1, 5, 3, 1, 3, 6]));
    Assert::same([0, 1, 2, 3, 4, 5], FarkleScore::scoringIndices([3, 6, 3, 2, 6, 2])); // three pairs
});

test('scores: at least one die scores', function (): void {
    Assert::false(FarkleScore::scores([2, 3, 4, 6, 6, 2]));
    Assert::true(FarkleScore::scores([2, 2, 2]));
    Assert::true(FarkleScore::scores([2, 5]));
});
