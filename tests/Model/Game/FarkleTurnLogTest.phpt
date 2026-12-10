<?php

/**
 * TEST: farkle turn log, the recap's memory: rolls of the turn in progress, then the finished turn
 */

declare(strict_types=1);

use App\Model\Game\Farkle\Value\FarkleTurnLog;
use App\Model\Game\Farkle\Value\FinishedTurn;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';

test('each move fills the roll before it with the dice kept, then adds its own roll', function (): void {
    $log = new FarkleTurnLog()
        ->played([], [1, 5, 2, 3, 4, 6])
        ->played([0, 1], [2, 2, 2, 3]);

    Assert::same([
        ['dice' => [1, 5, 2, 3, 4, 6], 'kept' => [0, 1]],
        ['dice' => [2, 2, 2, 3], 'kept' => []],
    ], $log->rolls);

    Assert::same([
        ['dice' => [1, 5, 2, 3, 4, 6], 'kept' => [0, 1]],
        ['dice' => [2, 2, 2, 3], 'kept' => [0, 1, 2]],
    ], $log->played([0, 1, 2], dice: null)->rolls); // a bank adds no roll
});

test('a closed turn becomes the previous one, with its take-over, and the next turn starts empty', function (): void {
    $closed = new FarkleTurnLog()
        ->pickedUp(['points' => 1000, 'dice' => 3])
        ->played([], [5, 2, 3])
        ->played([0], null)
        ->closed('b', 1050);

    Assert::equal(new FinishedTurn('b', [['dice' => [5, 2, 3], 'kept' => [0]]], 1050, ['points' => 1000, 'dice' => 3]), $closed->previous);
    Assert::same([], $closed->rolls);
    Assert::null($closed->pickup);
});

test('the previous turn is shown to the others until the next first roll', function (): void {
    $closed = new FarkleTurnLog()->played([], [2, 3, 4])->closed('b', banked: null);

    Assert::null($closed->previousFor('b')); // seen live
    Assert::same('b', $closed->previousFor('a')?->player);
    Assert::null($closed->previous?->banked);
    Assert::null($closed->played([], [1, 1, 1, 2, 3, 4])->previousFor('a'));
});
