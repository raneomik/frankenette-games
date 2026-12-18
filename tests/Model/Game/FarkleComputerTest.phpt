<?php

/**
 * TEST: farkle computer: the move it asks for, the engine validates it
 */

declare(strict_types=1);

use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Farkle\FarkleComputer;
use App\Model\Game\Farkle\FarkleEngine;
use App\Model\Game\Farkle\FarkleState;
use App\Model\Game\Room\Value\Player;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';

/**
 * the computer to play the start of its turn, after Alice banked $points leaving $dice
 */
function offered(int $dice, int $points, int $computerScore = 0): FarkleState
{
    return new FarkleState(
        [new Player('a', 'Alice', 1)],
        seats: ['a', FarkleEngine::Computer],
        turn: 1,
        scores: [FarkleEngine::Computer => $computerScore],
        pickup: ['points' => $points, 'dice' => $dice],
    );
}

/**
 * @param list<int> $dice
 */
function near(int $score, array $dice, int $turnPoints = 0): FarkleState
{
    return new FarkleState([new Player('a', 'Alice', 1)], seats: ['a', FarkleEngine::Computer], turn: 1, scores: [FarkleEngine::Computer => $score], turnPoints: $turnPoints, dice: $dice);
}

function computer(int $mistakeOneIn): FarkleComputer
{
    return new FarkleComputer(new Randomizer(new Xoshiro256StarStar(1)), $mistakeOneIn);
}

function picksUp(FarkleComputer $computer, FarkleState $state): bool
{
    return 'pickup' === $computer->move($state)->type;
}

test('takes over with 3 dice or more, or 2 for a big enough bank', function (): void {
    $computer = computer(mistakeOneIn: 0);
    Assert::true(picksUp($computer, offered(dice: 3, points: 300)));
    Assert::true(picksUp($computer, offered(dice: 5, points: 50)));
    Assert::true(picksUp($computer, offered(dice: 2, points: FarkleComputer::PickUpWorthWith)));
    Assert::false(picksUp($computer, offered(dice: 2, points: FarkleComputer::PickUpWorthWith - 50)));
    Assert::false(picksUp($computer, offered(dice: 1, points: 5000)));
});

test('a mistake flips the choice, never past the goal', function (): void {
    $computer = computer(mistakeOneIn: 1); // always wrong
    Assert::false(picksUp($computer, offered(dice: 3, points: 300)));
    Assert::true(picksUp($computer, offered(dice: 1, points: 300)));
    Assert::false(picksUp($computer, offered(dice: 5, points: 1000, computerScore: 9500))); // 10500: any bank loses the turn
    Assert::false(picksUp(computer(mistakeOneIn: 0), offered(dice: 5, points: 1000, computerScore: 9500)));
});

test('nothing to take over: a fresh roll; dice on the table: keeps every scoring die', function (): void {
    $computer = computer(mistakeOneIn: 0);
    $start = new FarkleState([new Player('a', 'Alice', 1)], seats: ['a', FarkleEngine::Computer], turn: 1);
    Assert::equal(new Move('roll', ['keep' => []]), $computer->move($start));

    $rolled = new FarkleState([new Player('a', 'Alice', 1)], seats: ['a', FarkleEngine::Computer], turn: 1, dice: [1, 2, 3, 4, 6, 6]);
    Assert::equal(new Move('roll', ['keep' => [0]]), $computer->move($rolled)); // 100: far from opening

    $opened = new FarkleState([new Player('a', 'Alice', 1)], seats: ['a', FarkleEngine::Computer], turn: 1, scores: [FarkleEngine::Computer => 1000], turnPoints: 250, dice: [1, 2, 3, 4, 6, 6]);
    Assert::equal(new Move('bank', ['keep' => [0]]), $computer->move($opened)); // 350: past BanksAt once opened

    $hot = new FarkleState([new Player('a', 'Alice', 1)], seats: ['a', FarkleEngine::Computer], turn: 1, scores: [FarkleEngine::Computer => 1000], turnPoints: 250, dice: [1, 5]);
    Assert::equal(new Move('roll', ['keep' => [0, 1]]), $computer->move($hot)); // 400 but every die scored: rolls 6 fresh dice
});

test('near the goal: keeps the dice that land on it and banks, else gets closer without passing it', function (): void {
    $computer = computer(mistakeOneIn: 0);

    Assert::equal(new Move('bank', ['keep' => [0, 1]]), $computer->move(near(9800, [1, 1, 5, 2, 3, 4]))); // 1+1 = 200, not 250
    Assert::equal(new Move('bank', ['keep' => [0]]), $computer->move(near(9900, [1, 5, 5, 2, 3, 4]))); // 100 with one die, not 5+5
    Assert::equal(new Move('bank', ['keep' => [2]]), $computer->move(near(9800, [1, 1, 5, 2, 3, 4], turnPoints: 150))); // 50 left: the 5
    Assert::equal(new Move('roll', ['keep' => [0]]), $computer->move(near(9850, [1, 1, 2, 3, 4, 6]))); // 150 left: 100 for now, rolls on
});
