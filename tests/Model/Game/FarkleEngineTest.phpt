<?php

/**
 * TEST: farkle engine; rules on hand-written events (fixed dice), moves through GamePlay (events stored in SQLite)
 */

declare(strict_types=1);

use App\Model\Game\Engine\EventStore;
use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\GamePlay;
use App\Model\Game\Engine\Value\Event;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Engine\Value\Result;
use App\Model\Game\Farkle\FarkleComputer;
use App\Model\Game\Farkle\FarkleEngine;
use App\Model\Game\Farkle\FarkleScore;
use App\Model\Game\Farkle\FarkleState;
use App\Model\Game\Room\RoomFacade;
use App\Model\Game\Room\Value\Player;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Tester\Assert;
use Tests\Support\TestDatabase;

require __DIR__ . '/../../bootstrap.php';

const Duo = ['a' => 'Alice', 'b' => 'Bob'];

/**
 * @param array<string, string> $players userId => username, in arrival order
 * @return array{GamePlay, EventStore, RoomFacade}
 */
function room(array $players): array
{
    $database = TestDatabase::create();
    $rooms = new RoomFacade($database);
    $joinedAt = 1000;
    foreach ($players as $userId => $username) {
        $rooms->join('r1', 'farkle', $userId, $username, "page-{$userId}");
        $database->table('room_players')->where('userId', $userId)->update(['joinedAt' => $joinedAt++]);
    }

    return [new GamePlay($database, $store = new EventStore($database), $rooms), $store, $rooms];
}

/**
 * @param callable(): mixed $move
 */
function refused(callable $move, string $key): void
{
    $e = Assert::exception($move, IllegalMove::class);
    Assert::same($key, $e?->translationKey);
}

function engine(int $seed = 1): FarkleEngine
{
    return new FarkleEngine(new Randomizer(new Xoshiro256StarStar($seed)));
}

/**
 * a duo state folded from hand-written events: [userId, type, payload], seats a then b
 * @param list<array{string, string, array<mixed>}> $events
 */
function folded(FarkleEngine $engine, array $events): FarkleState
{
    $state = $engine->start([new Player('a', 'Alice', 1), new Player('b', 'Bob', 2)]);
    foreach ($events as $i => [$userId, $type, $payload]) {
        if (0 === $i) {
            $payload += ['seats' => ['a', 'b']];
        }
        $state = $engine->apply($state, new Event($type, $userId, $payload));
    }

    return $state;
}

/**
 * rolled event shorthand
 * @param list<int> $kept
 * @param list<int> $dice
 * @return array{string, string, array<mixed>}
 */
function rolled(string $userId, array $kept, array $dice): array
{
    return [$userId, 'rolled', ['kept' => $kept, 'dice' => $dice]];
}

/**
 * @param list<int> $kept
 * @return array{string, string, array<mixed>}
 */
function banked(string $userId, array $kept): array
{
    return [$userId, 'banked', ['kept' => $kept]];
}

/**
 * @param list<int> $keep
 */
function roll(array $keep = []): Move
{
    return new Move('roll', ['keep' => $keep]);
}

/**
 * @param list<int> $keep
 */
function bank(array $keep): Move
{
    return new Move('bank', ['keep' => $keep]);
}

test('a roll stores 6 dice of 1..6 and replays them identically', function (): void {
    $engine = engine();
    [$gamePlay, $store] = room(Duo);
    $played = $gamePlay->play($engine, 'r1', 'a', roll());

    $events = $store->load('r1');
    Assert::same('rolled', $events[0]->type);
    $dice = $events[0]->payload['dice'];
    Assert::count(6, $dice);
    foreach ($dice as $face) {
        Assert::true(1 <= $face && $face <= 6);
    }
    Assert::equal($played, $gamePlay->state($engine, 'r1')); // replay draws nothing
});

test('kept dice add to the turn, hot dice gives 6 again', function (): void {
    $engine = engine();
    $state = folded($engine, [rolled('a', [], [1, 5, 2, 2, 3, 4]), rolled('a', [0, 1], [1, 5, 5, 5])]);
    $alice = $engine->view($state, 'a');
    Assert::same(150, $alice->turnPoints);
    Assert::same(4, $alice->diceLeft);
    Assert::same([1, 5, 5, 5], $alice->dice);

    $state = $engine->apply($state, new Event('rolled', 'a', ['kept' => [0, 1, 2, 3], 'dice' => [2, 2, 3, 3, 4, 6]]));
    // 2 2 3 3 4 6 does not score: farkle, the 750 are lost
    Assert::same(0, $engine->view($state, 'a')->turnPoints);

    $state = folded($engine, [rolled('a', [], [1, 5, 2, 2, 3, 4]), rolled('a', [0, 1], [1, 5, 5, 5]), rolled('a', [0, 1, 2, 3], [1, 2, 3, 4, 6, 6])]);
    $alice = $engine->view($state, 'a');
    Assert::same(750, $alice->turnPoints);
    Assert::same(6, $alice->diceLeft);
    Assert::true($alice->myTurn);
});

test('a roll with no scoring die loses the turn', function (): void {
    $engine = engine();
    $state = folded($engine, [rolled('a', [], [2, 3, 4, 6, 6, 2])]);

    $alice = $engine->view($state, 'a');
    Assert::false($alice->myTurn);
    Assert::same(0, $alice->turnPoints);
    Assert::same('Alice', $alice->lastFarkle);
    Assert::true($alice->myFarkle);
    $bob = $engine->view($state, 'b');
    Assert::true($bob->myTurn);
    Assert::false($bob->myFarkle); // Bob reads "Alice loses the turn", Alice reads "you lose your turn"
    Assert::same([2, 3, 4, 6, 6, 2], $alice->farkledDice); // the losing roll stays shown, to both
    Assert::same([2, 3, 4, 6, 6, 2], $bob->farkledDice);
    Assert::same([], $alice->dice);
});

test('a bank adds the turn to the score and passes the turn', function (): void {
    $engine = engine();
    $state = folded($engine, [rolled('a', [], [1, 1, 1, 2, 3, 4]), banked('a', [0, 1, 2])]);

    $alice = $engine->view($state, 'a');
    Assert::same(1000, $alice->myScore);
    Assert::false($alice->myTurn);
    $bob = $engine->view($state, 'b');
    Assert::same(1000, $bob->seats[1]['score']);
    Assert::true($bob->myTurn);
    Assert::same([], $bob->dice);
});

test('banking under 1000 before opening is refused', function (): void {
    $engine = engine();
    [$gamePlay, $store] = room(Duo);
    $store->append('r1', new Event('rolled', 'a', ['kept' => [], 'dice' => [1, 2, 3, 4, 6, 6], 'seats' => ['a', 'b']]));

    refused(fn () => $gamePlay->play($engine, 'r1', 'a', bank([0])), 'farkle.notOpened');
    Assert::count(1, $store->load('r1'));
});

/**
 * a at $score, b at 0, a to play with [1, 2, 3, 4, 6, 6] on the table (100 to keep)
 * @return list<array{string, string, array<mixed>}>
 */
function aAt(int $score): array
{
    $events = [];
    for ($i = 0; $i < intdiv($score, 1000); $i++) {
        $events[] = rolled('a', [], [1, 1, 1, 2, 3, 4]);
        $events[] = banked('a', [0, 1, 2]);
        $events[] = rolled('b', [], [2, 3, 4, 6, 6, 2]); // b farkles
    }
    // then 100s and a 50 (hand-written events: the opening rule is checked by decide, not here)
    foreach ([...array_fill(0, intdiv($score % 1000, 100), 1), ...(50 === $score % 100 ? [5] : [])] as $face) {
        $events[] = rolled('a', [], [$face, 2, 3, 4, 6, 6]);
        $events[] = banked('a', [0]);
        $events[] = rolled('b', [], [2, 3, 4, 6, 6, 2]);
    }
    $events[] = rolled('a', [], [1, 2, 3, 4, 6, 6]);

    return $events;
}

test('banking over 10000 loses the turn', function (): void {
    $engine = engine();
    $state = $engine->apply(folded($engine, aAt(9950)), new Event('banked', 'a', ['kept' => [0]]));

    $alice = $engine->view($state, 'a');
    Assert::same(9950, $alice->myScore);
    Assert::false($alice->myTurn);
    Assert::null($alice->outcome);
});

test('exactly 10000 wins', function (): void {
    $engine = engine();
    $state = $engine->apply(folded($engine, aAt(9900)), new Event('banked', 'a', ['kept' => [0]]));

    Assert::true($engine->isOver($state));
    $alice = $engine->view($state, 'a');
    Assert::same(10000, $alice->myScore);
    Assert::same(Result::Win, $alice->outcome);
    Assert::true($alice->canRematch);
    Assert::false($alice->myTurn);
    Assert::same(Result::Lose, $engine->view($state, 'b')->outcome);
});

test('forged keep is refused, nothing written', function (): void {
    $engine = engine();
    [$gamePlay, $store] = room(Duo);
    $store->append('r1', new Event('rolled', 'a', ['kept' => [], 'dice' => [1, 5, 1, 4, 6, 6], 'seats' => ['a', 'b']]));

    foreach ([[6], [-1], [0, 0], ['0'], ['x'], [0.0], 'a', null, [1 => 0]] as $keep) {
        refused(fn () => $gamePlay->play($engine, 'r1', 'a', new Move('roll', ['keep' => $keep])), 'farkle.invalidKeep');
        refused(fn () => $gamePlay->play($engine, 'r1', 'a', new Move('bank', ['keep' => $keep])), 'farkle.invalidKeep');
    }
    Assert::count(1, $store->load('r1'));
});

test('keeping a die that does not score is refused', function (): void {
    $engine = engine();
    [$gamePlay, $store] = room(Duo);
    $store->append('r1', new Event('rolled', 'a', ['kept' => [], 'dice' => [3, 1, 3, 3, 3, 6], 'seats' => ['a', 'b']]));

    refused(fn () => $gamePlay->play($engine, 'r1', 'a', roll([0])), 'farkle.keepNotScoring'); // a lone 3
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', roll([0, 2, 3, 4, 5])), 'farkle.keepNotScoring'); // four 3s score, the 6 does not
    Assert::count(1, $store->load('r1'));

    $gamePlay->play($engine, 'r1', 'a', roll([0, 2, 3, 4]));
    Assert::same(600, $engine->view($gamePlay->state($engine, 'r1'), 'a')->turnPoints); // four 3s: 300 doubled
});

test('dice on the table need a keep; the first roll takes none; no bank before rolling', function (): void {
    $engine = engine();
    [$gamePlay, $store] = room(Duo);
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', bank([])), 'farkle.keepRequired');
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', roll([0])), 'farkle.invalidKeep');

    $store->append('r1', new Event('rolled', 'a', ['kept' => [], 'dice' => [1, 5, 1, 4, 6, 6], 'seats' => ['a', 'b']]));
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', roll()), 'farkle.keepRequired');
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', bank([])), 'farkle.keepRequired');
});

test('not my turn, spectator, unknown move', function (): void {
    $engine = engine();
    [$gamePlay, $store] = room(Duo + ['c' => 'Carol']);
    $store->append('r1', new Event('rolled', 'a', ['kept' => [], 'dice' => [2, 3, 4, 6, 6, 2], 'seats' => ['a', 'b']])); // Carol arrived after the first roll
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', roll()), 'farkle.notYourTurn');
    refused(fn () => $gamePlay->play($engine, 'r1', 'c', roll()), 'farkle.spectator');
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', new Move('cheat')), 'farkle.unknownMove');
    Assert::true($engine->view($gamePlay->state($engine, 'r1'), 'c')->spectator);
});

test('solo: the computer plays its whole turn, the turn comes back', function (): void {
    foreach ([1, 2, 3, 4, 5] as $seed) {
        $engine = engine($seed);
        [$gamePlay, $store] = room(['a' => 'Alice']);
        for ($i = 0; $i < 60; $i++) {
            $alice = $engine->view($gamePlay->state($engine, 'r1'), 'a');
            if (null !== $alice->outcome) {
                break;
            }
            Assert::true($alice->myTurn);
            Assert::true($alice->solo);
            $keep = [] === $alice->dice ? [] : FarkleScore::scoringIndices($alice->dice);
            $points = $alice->turnPoints + (FarkleScore::points(array_map(fn (int $i): int => $alice->dice[$i], $keep)) ?? 0);
            $move = [] !== $keep && ($alice->myScore > 0 || $points >= FarkleEngine::OpeningPoints) ? bank($keep) : roll($keep);
            $gamePlay->play($engine, 'r1', 'a', $move);
        }
        Assert::contains(FarkleEngine::Computer, array_map(fn (Event $event) => $event->playerId, $store->load('r1')));
    }
});

test('rematch only when over, the other seat starts', function (): void {
    $engine = engine();
    [$gamePlay, $store] = room(Duo);
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', new Move('rematch')), 'farkle.noRematch');

    $events = aAt(9900);
    foreach ($events as $i => [$userId, $type, $payload]) {
        $store->append('r1', new Event($type, $userId, $payload + (0 === $i ? ['seats' => ['a', 'b']] : [])));
    }
    $gamePlay->play($engine, 'r1', 'a', bank([0]));
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', roll()), 'farkle.over');

    $gamePlay->play($engine, 'r1', 'b', new Move('rematch'));
    $bob = $engine->view($gamePlay->state($engine, 'r1'), 'b');
    Assert::true($bob->myTurn);
    Assert::same(0, $bob->seats[1]['score']);
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', roll()), 'farkle.notYourTurn');
});

test('opponent left: the one who stays plays a new match against the computer', function (): void {
    $engine = engine();
    [$gamePlay, $store, $rooms] = room(Duo);
    $store->append('r1', new Event('rolled', 'a', ['kept' => [], 'dice' => [2, 3, 4, 6, 6, 2], 'seats' => ['a', 'b']])); // a farkles, b to play
    $rooms->leave('r1', 'b', 'page-b');

    $alice = $engine->view($gamePlay->state($engine, 'r1'), 'a');
    Assert::true($alice->waiting);
    Assert::true($alice->myTurn);

    $gamePlay->play($engine, 'r1', 'a', roll());
    $events = $store->load('r1');
    Assert::same(['matchStarted', 'rolled'], [$events[1]->type, $events[2]->type]);
    Assert::same(['a', FarkleEngine::Computer], $events[1]->payload['seats']);
});

test('opponent left with a spectator present: the one who stays plays the computer, the spectator stays out', function (): void {
    $engine = engine();
    [$gamePlay, $store, $rooms] = room(Duo + ['c' => 'Carol']);
    $store->append('r1', new Event('rolled', 'a', ['kept' => [], 'dice' => [1, 5, 1, 4, 6, 6], 'seats' => ['a', 'b']]));
    $store->append('r1', new Event('banked', 'a', ['kept' => [0, 1, 2]])); // 250: refused live, fine in the log; b to play
    $store->append('r1', new Event('rolled', 'b', ['kept' => [], 'dice' => [2, 3, 4, 6, 6, 2]])); // b farkles, a to play
    $rooms->leave('r1', 'b', 'page-b');

    $gamePlay->play($engine, 'r1', 'a', roll());
    $events = $store->load('r1');
    Assert::same('matchStarted', $events[3]->type);
    $state = $gamePlay->state($engine, 'r1');
    Assert::same(['a', FarkleEngine::Computer], $state->seats);
    Assert::true($engine->view($state, 'c')->spectator);
});

test('solo: my farkle stays shown after the computer played its turn', function (): void {
    $engine = engine();
    $state = folded($engine, [
        ['a', 'rolled', ['kept' => [], 'dice' => [2, 3, 4, 6, 6, 2], 'seats' => ['a', FarkleEngine::Computer]]],
        rolled(FarkleEngine::Computer, [], [1, 1, 1, 2, 3, 4]),
        banked(FarkleEngine::Computer, [0, 1, 2]),
    ]);

    $alice = $engine->view($state, 'a');
    Assert::true($alice->myTurn);
    Assert::same('Alice', $alice->lastFarkle);
    Assert::same([2, 3, 4, 6, 6, 2], $alice->farkledDice); // still mine after the computer's turn
    Assert::same(1000, $alice->seats[1]['score']);

    $state = $engine->apply($state, new Event('rolled', 'a', ['kept' => [], 'dice' => [1, 2, 3, 4, 6, 6]]));
    Assert::null($engine->view($state, 'a')->lastFarkle); // my next roll clears it
    Assert::same([], $engine->view($state, 'a')->farkledDice);
});

test('solo: the view replays the computer turn, roll by roll, with the dice it kept and what it banked', function (): void {
    $engine = engine();
    $state = folded($engine, [
        ['a', 'rolled', ['kept' => [], 'dice' => [2, 3, 4, 6, 6, 2], 'seats' => ['a', FarkleEngine::Computer]]],
        rolled(FarkleEngine::Computer, [], [1, 1, 1, 2, 3, 4]),
        rolled(FarkleEngine::Computer, [0, 1, 2], [5, 2, 3]),
        banked(FarkleEngine::Computer, [0]),
    ]);

    $alice = $engine->view($state, 'a');
    Assert::same([['dice' => [1, 1, 1, 2, 3, 4], 'kept' => [0, 1, 2]], ['dice' => [5, 2, 3], 'kept' => [0]]], $alice->previousRolls);
    Assert::same(1050, $alice->previousBanked);

    $state = $engine->apply($state, new Event('rolled', 'a', ['kept' => [], 'dice' => [1, 2, 3, 4, 6, 6]]));
    Assert::same([], $engine->view($state, 'a')->previousRolls); // my next roll clears it

    $farkled = folded($engine, [
        ['a', 'rolled', ['kept' => [], 'dice' => [2, 3, 4, 6, 6, 2], 'seats' => ['a', FarkleEngine::Computer]]],
        rolled(FarkleEngine::Computer, [], [2, 3, 4, 6, 6, 2]),
    ]);
    $alice = $engine->view($farkled, 'a');
    Assert::same([['dice' => [2, 3, 4, 6, 6, 2], 'kept' => []]], $alice->previousRolls);
    Assert::null($alice->previousBanked);
});

test('duo: the next player sees the previous turn, roll by roll, until their first roll', function (): void {
    $engine = engine();
    $state = folded($engine, [
        rolled('a', [], [1, 1, 1, 2, 3, 4]),
        rolled('a', [0, 1, 2], [5, 2, 3]),
        banked('a', [0]),
    ]);

    $bob = $engine->view($state, 'b');
    Assert::same('Alice', $bob->previousPlayer);
    Assert::same([['dice' => [1, 1, 1, 2, 3, 4], 'kept' => [0, 1, 2]], ['dice' => [5, 2, 3], 'kept' => [0]]], $bob->previousRolls);
    Assert::same(1050, $bob->previousBanked);
    Assert::same([], $engine->view($state, 'a')->previousRolls); // Alice played it, no recap for her
    Assert::same('Alice', $engine->view($state, 'c')->previousPlayer); // a spectator sees it

    $state = $engine->apply($state, new Event('rolled', 'b', ['kept' => [], 'dice' => [1, 2, 3, 4, 6, 6]]));
    Assert::same([], $engine->view($state, 'b')->previousRolls); // Bob's first roll clears it

    $state = $engine->apply($state, new Event('rolled', 'b', ['kept' => [0], 'dice' => [2, 3, 4, 6, 6]]));
    $alice = $engine->view($state, 'a');
    Assert::same('Bob', $alice->previousPlayer);
    Assert::same([['dice' => [1, 2, 3, 4, 6, 6], 'kept' => [0]], ['dice' => [2, 3, 4, 6, 6], 'kept' => []]], $alice->previousRolls);
    Assert::null($alice->previousBanked); // Bob lost his turn
});

test('keepPoints: the points of every selection of the dice on the table, by bit mask (bit i = die i)', function (): void {
    $engine = engine();
    $alice = $engine->view(folded($engine, [rolled('a', [], [1, 5, 3, 3, 3, 6])]), 'a');

    Assert::count(64, $alice->keepPoints);
    Assert::same(0, $alice->keepPoints[0]);
    Assert::same(100, $alice->keepPoints[0b000001]);
    Assert::same(150, $alice->keepPoints[0b000011]);
    Assert::null($alice->keepPoints[0b000100]); // a lone 3
    Assert::same(300, $alice->keepPoints[0b011100]);
    Assert::same(450, $alice->keepPoints[0b011111]);
    Assert::null($alice->keepPoints[0b111111]); // the 6 does not score
    Assert::same([], $engine->view(folded($engine, [rolled('a', [], [1, 5, 3, 3, 3, 6])]), 'b')->keepPoints); // not my turn
});

test('a bank with dice left offers them, with its points, to the next player only', function (): void {
    $engine = engine();
    $state = folded($engine, [rolled('a', [], [1, 1, 1, 2, 3, 4]), banked('a', [0, 1, 2])]);

    $bob = $engine->view($state, 'b');
    Assert::true($bob->canPickup);
    Assert::same(1000, $bob->pickupPoints);
    Assert::same(3, $bob->pickupDice);
    Assert::false($engine->view($state, 'a')->canPickup); // not my turn
    Assert::false($engine->view($state, 'c')->canPickup); // spectator

    $state = $engine->apply($state, new Event('rolled', 'b', ['kept' => [], 'dice' => [1, 2, 3, 4, 6, 6]]));
    Assert::false($engine->view($state, 'b')->canPickup); // a fresh roll gives it up
    Assert::same(0, $engine->view($state, 'b')->turnPoints);
});

test('a bank on hot dice offers nothing to take over', function (): void {
    $engine = engine();
    $state = folded($engine, [rolled('a', [], [1, 1, 1, 5, 5, 1]), banked('a', [0, 1, 2, 3, 4, 5])]);

    Assert::false($engine->view($state, 'b')->canPickup);
});

test('taking over: the bank points start the turn, its dice are rolled; scoring keeps them, a farkle loses all', function (): void {
    $engine = engine();
    $state = folded($engine, [rolled('a', [], [1, 1, 1, 2, 3, 4]), banked('a', [0, 1, 2])]);

    $taken = $engine->apply($state, new Event('rolled', 'b', ['kept' => [], 'dice' => [5, 2, 3], 'pickup' => true]));
    $bob = $engine->view($taken, 'b');
    Assert::same(1000, $bob->turnPoints);
    Assert::same([5, 2, 3], $bob->dice);
    Assert::false($bob->canPickup);

    $banked = $engine->apply($taken, new Event('banked', 'b', ['kept' => [0]]));
    Assert::same(1050, $engine->view($banked, 'b')->myScore); // opened with the points taken over
    Assert::same(1000, $engine->view($banked, 'a')->myScore); // Alice keeps hers
    Assert::same(1050, $engine->view($banked, 'a')->pickupPoints); // and may take over Bob's bank in turn
    Assert::same(2, $engine->view($banked, 'a')->pickupDice);

    $lost = $engine->apply($state, new Event('rolled', 'b', ['kept' => [], 'dice' => [2, 3, 4], 'pickup' => true]));
    $alice = $engine->view($lost, 'a');
    Assert::same('Bob', $alice->lastFarkle);
    Assert::same(0, $alice->seats[1]['score']);
    Assert::same(1000, $alice->myScore);
    Assert::true($alice->myTurn);
    Assert::false($alice->canPickup); // nothing to take over after a farkle
});

test('the take-over move rolls the dice left; refused with nothing to take over', function (): void {
    $engine = engine();
    [$gamePlay, $store] = room(Duo);

    refused(fn () => $gamePlay->play($engine, 'r1', 'a', new Move('pickup')), 'farkle.noPickup');

    $store->append('r1', new Event('rolled', 'a', ['kept' => [], 'dice' => [1, 1, 1, 2, 3, 4], 'seats' => ['a', 'b']]));
    $store->append('r1', new Event('banked', 'a', ['kept' => [0, 1, 2]]));
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', new Move('pickup')), 'farkle.notYourTurn');

    $gamePlay->play($engine, 'r1', 'b', new Move('pickup'));
    $events = $store->load('r1');
    $last = $events[\count($events) - 1];
    Assert::same('b', $last->playerId);
    Assert::true($last->payload['pickup']);
    Assert::count(3, $last->payload['dice']);
});

test('solo: the computer takes over a bank worth it', function (): void {
    $engine = new FarkleEngine(new Randomizer(new Xoshiro256StarStar(1)), new FarkleComputer(new Randomizer(new Xoshiro256StarStar(1)), mistakeOneIn: 0));
    [$gamePlay, $store] = room(['a' => 'Alice']);
    $store->append('r1', new Event('rolled', 'a', ['kept' => [], 'dice' => [1, 1, 1, 2, 3, 4], 'seats' => ['a', FarkleEngine::Computer]]));

    $gamePlay->play($engine, 'r1', 'a', bank([0, 1, 2]));

    $events = $store->load('r1');
    Assert::same(FarkleEngine::Computer, $events[2]->playerId);
    Assert::true($events[2]->payload['pickup'] ?? false); // 3 dice left: worth it
    Assert::count(3, $events[2]->payload['dice']);
});

test('the recap of a turn taken over says so: the points taken, then the rolls, then what came of it', function (): void {
    $engine = engine();
    $taken = folded($engine, [
        rolled('a', [], [1, 1, 1, 2, 3, 4]),
        banked('a', [0, 1, 2]),
        ['b', 'rolled', ['kept' => [], 'dice' => [5, 2, 3], 'pickup' => true]],
    ]);

    $banked = $engine->apply($taken, new Event('banked', 'b', ['kept' => [0]]));
    $alice = $engine->view($banked, 'a');
    Assert::same('Bob', $alice->previousPlayer);
    Assert::same(1000, $alice->previousPickup);
    Assert::same(3, $alice->previousPickupDice);
    Assert::same([['dice' => [5, 2, 3], 'kept' => [0]]], $alice->previousRolls);
    Assert::same(1050, $alice->previousBanked); // the points taken over included

    $offered = folded($engine, [rolled('a', [], [1, 1, 1, 2, 3, 4]), banked('a', [0, 1, 2])]);
    $lost = $engine->apply($offered, new Event('rolled', 'b', ['kept' => [], 'dice' => [2, 3, 4], 'pickup' => true]));
    $recap = $engine->view($lost, 'a');
    Assert::same(1000, $recap->previousPickup);
    Assert::null($recap->previousBanked); // lost, the points taken over with it

    $next = $engine->apply($lost, new Event('rolled', 'a', ['kept' => [], 'dice' => [1, 2, 3, 4, 6, 6]]));
    Assert::null($engine->view($next, 'b')->previousPickup); // Alice's turn in progress: no recap

    Assert::null($engine->view($offered, 'b')->previousPickup); // Alice's own turn was an ordinary one
});

test('three in the room before the first roll: all seated, the turn goes round', function (): void {
    $engine = engine();
    [$gamePlay, $store] = room(Duo + ['c' => 'Carol']);
    $farkle = [2, 3, 4, 6, 6, 2];
    $store->append('r1', new Event('rolled', 'a', ['kept' => [], 'dice' => $farkle, 'seats' => ['a', 'b', 'c']]));
    $store->append('r1', new Event('rolled', 'b', ['kept' => [], 'dice' => $farkle]));

    $state = $gamePlay->state($engine, 'r1');
    Assert::same('c', $state->current());
    $alice = $engine->view($state, 'a');
    Assert::false($alice->solo);
    Assert::same('Carol', $alice->currentName);
    Assert::same([['Alice', true, false], ['Bob', false, false], ['Carol', false, true]], array_map(fn (array $seat): array => [$seat['name'], $seat['me'], $seat['current']], $alice->seats));
    Assert::same(['Bob', 'Carol', 'Alice'], array_column($engine->view($state, 'b')->seats, 'name')); // from Bob on, in playing order

    $store->append('r1', new Event('rolled', 'c', ['kept' => [], 'dice' => $farkle]));
    Assert::same('a', $gamePlay->state($engine, 'r1')->current());
});

test('first roll seats the present humans, MaxSeats at most; the others watch', function (): void {
    $engine = engine();
    $players = [];
    foreach (range(1, FarkleEngine::MaxSeats + 1) as $i) {
        $players["p{$i}"] = "Player {$i}";
    }
    [$gamePlay] = room($players);
    $state = $gamePlay->play($engine, 'r1', 'p1', roll());
    Assert::same(array_slice(array_keys($players), 0, FarkleEngine::MaxSeats), $state->seats);
    Assert::true($engine->view($state, 'p' . (FarkleEngine::MaxSeats + 1))->spectator);
});

test('a seated player leaves on their turn: their seat is out, the next one plays, scores stay', function (): void {
    $engine = engine();
    [$gamePlay, $store, $rooms] = room(Duo + ['c' => 'Carol']);
    $store->append('r1', new Event('rolled', 'a', ['kept' => [], 'dice' => [1, 1, 1, 2, 3, 4], 'seats' => ['a', 'b', 'c']]));
    $store->append('r1', new Event('banked', 'a', ['kept' => [0, 1, 2]])); // 1000, b to play
    $store->append('r1', new Event('rolled', 'b', ['kept' => [], 'dice' => [1, 5, 2, 3, 4, 6]])); // b mid-turn
    $rooms->leave('r1', 'b', 'page-b');

    $carol = $engine->view($gamePlay->state($engine, 'r1'), 'c');
    Assert::true($carol->myTurn);
    Assert::same([], $carol->dice);
    Assert::same(['Carol', 'Alice'], array_column($carol->seats, 'name')); // from Carol on

    $state = $gamePlay->play($engine, 'r1', 'c', roll());
    Assert::same(['a', 'c'], $state->seats);
    Assert::same(1000, $state->score('a'));
    Assert::same(['rolled', 'banked', 'rolled', 'seatLeft', 'rolled'], array_map(fn (Event $event): string => $event->type, $store->load('r1')));
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', roll()), 'farkle.notYourTurn');
});

test('a seated player leaves off their turn: the rotation skips them', function (): void {
    $farkle = [2, 3, 4, 6, 6, 2];
    $state = engine()->apply(folded(engine(), []), new Event('rolled', 'a', ['kept' => [], 'dice' => $farkle, 'seats' => ['a', 'b', 'c']])); // b to play
    $state = engine()->apply($state, new Event('seatLeft', null, ['player' => 'a']));
    Assert::same(['b', 'c'], $state->seats);
    Assert::same('b', $state->current());
    $state = engine()->apply($state, new Event('rolled', 'b', ['kept' => [], 'dice' => $farkle]));
    Assert::same('c', $state->current());
    $state = engine()->apply($state, new Event('rolled', 'c', ['kept' => [], 'dice' => $farkle]));
    Assert::same('b', $state->current());
});

test('three players: each rematch starts on the next seat', function (): void {
    Assert::same([0, 1, 2, 0], array_map(fn (int $match): int => FarkleState::starter(['a', 'b', 'c'], $match), [1, 2, 3, 4]));
    Assert::same(0, FarkleState::starter(['a', FarkleEngine::Computer], 2));
});
