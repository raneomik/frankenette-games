<?php

declare(strict_types=1);

use App\Model\Game\Engine\EventStore;
use App\Model\Game\Engine\GamePlay;
use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Room\RoomFacade;
use Tester\Assert;
use Tests\Support\CounterEngine;
use Tests\Support\CounterState;
use Tests\Support\TestDatabase;

require __DIR__ . '/../../bootstrap.php';

/**
 * @return array{GamePlay, EventStore}
 */
function gamePlay(): array
{
    $database = TestDatabase::create();
    $rooms = new RoomFacade($database);
    $rooms->join('r1', 'counter', 'a', 'Alice', 'p1');
    $store = new EventStore($database);

    return [new GamePlay($database, $store, $rooms), $store];
}

test('play appends one event and returns the new state', function (): void {
    [$gamePlay, $store] = gamePlay();
    $state = $gamePlay->play(new CounterEngine(), 'r1', 'a', new Move('add', ['n' => 3]));
    Assert::same(3, $state->total);
    Assert::count(1, $store->load('r1'));
});

test('state is replayed from the stored events', function (): void {
    [$gamePlay] = gamePlay();
    $engine = new CounterEngine();
    $gamePlay->play($engine, 'r1', 'a', new Move('add', ['n' => 3]));
    $gamePlay->play($engine, 'r1', 'a', new Move('add', ['n' => 2]));
    Assert::same(5, $gamePlay->state($engine, 'r1')->total);
});

test('an illegal move writes nothing', function (): void {
    [$gamePlay, $store] = gamePlay();
    $e = Assert::exception(
        fn () => $gamePlay->play(new CounterEngine(), 'r1', 'a', new Move('add', ['n' => 0])),
        IllegalMove::class,
    );
    Assert::same('counter.positive', $e?->translationKey);
    Assert::same([], $store->load('r1'));
});

test('payload survives the JSON round trip', function (): void {
    [$gamePlay] = gamePlay();
    $engine = new CounterEngine();
    $payload = ['n' => 1, 'nested' => ['dice' => [1, 5, 5], 'kept' => true]];
    $gamePlay->play($engine, 'r1', 'a', new Move('add', $payload));
    Assert::equal(new CounterState(1, $payload), $gamePlay->state($engine, 'r1'));
});

test('events keep their order, player and match number', function (): void {
    [$gamePlay, $store] = gamePlay();
    $engine = new CounterEngine();
    $gamePlay->play($engine, 'r1', 'a', new Move('add', ['n' => 1]));
    $gamePlay->play($engine, 'r1', 'b', new Move('add', ['n' => 2]));
    $events = $store->load('r1');
    Assert::same([['a', 1, 1], ['b', 2, 1]], array_map(fn ($e) => [$e->playerId, $e->payload['n'], $e->matchNumber], $events));
});
