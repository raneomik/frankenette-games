<?php

/**
 * TEST: tic-tac-toe engine through GamePlay (events stored in SQLite)
 */

declare(strict_types=1);

use App\Model\Game\Engine\ComputerPlayer;
use App\Model\Game\Engine\EventStore;
use App\Model\Game\Engine\GamePlay;
use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Engine\Value\Result;
use App\Model\Game\Room\Value\Player;
use App\Model\Game\Room\RoomFacade;
use App\Model\Game\TicTacToe\TicTacToeComputer;
use App\Model\Game\TicTacToe\TicTacToeEngine;
use App\Model\Game\TicTacToe\TicTacToeState;
use App\Model\Game\TicTacToe\Value\TicTacToeView;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Tester\Assert;
use Tests\Support\TestDatabase;

require __DIR__ . '/../../bootstrap.php';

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
        $rooms->join('r1', 'tic-tac-toe', $userId, $username, "page-{$userId}");
        $database->table('room_players')->where('userId', $userId)->update(['joinedAt' => $joinedAt++]);
    }

    return [new GamePlay($database, $store = new EventStore($database), $rooms), $store, $rooms];
}

function mark(int $cell): Move
{
    return new Move('mark', ['cell' => $cell]);
}

/**
 * @param callable(): mixed $move
 */
function refused(callable $move, string $key): void
{
    $e = Assert::exception($move, IllegalMove::class);
    Assert::same($key, $e?->translationKey);
}

/**
 * plays [[userId, cell], ...] in order
 * @param list<array{string, int}> $moves
 */
function play(GamePlay $gamePlay, TicTacToeEngine $engine, array $moves): void
{
    foreach ($moves as [$userId, $cell]) {
        $gamePlay->play($engine, 'r1', $userId, mark($cell));
    }
}

function viewOf(GamePlay $gamePlay, TicTacToeEngine $engine, string $viewerId): TicTacToeView
{
    return $engine->view($gamePlay->state($engine, 'r1'), $viewerId);
}

const Duo = ['a' => 'Alice', 'b' => 'Bob'];

test('first to mark is X and starts, turns alternate', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay, $store] = room(Duo);
    play($gamePlay, $engine, [['a', 4]]);

    Assert::same('X', viewOf($gamePlay, $engine, 'a')->mySymbol);
    $bob = viewOf($gamePlay, $engine, 'b');
    Assert::same('O', $bob->mySymbol);
    Assert::true($bob->myTurn);
    Assert::same('X', $bob->cells[4]);

    // double click / second tab: refused, nothing written
    refused(fn () => $gamePlay->play($engine, 'r1', 'a', mark(0)), 'tictactoe.notYourTurn');
    Assert::count(1, $store->load('r1'));
});

test('taken cell is refused', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay] = room(Duo);
    play($gamePlay, $engine, [['a', 4]]);
    refused(fn () => $gamePlay->play($engine, 'r1', 'b', mark(4)), 'tictactoe.taken');
});

test('the 8 lines win', function (): void {
    $engine = new TicTacToeEngine();
    foreach ([[0, 1, 2], [3, 4, 5], [6, 7, 8], [0, 3, 6], [1, 4, 7], [2, 5, 8], [0, 4, 8], [2, 4, 6]] as $line) {
        [$gamePlay] = room(Duo);
        [$o1, $o2] = array_values(array_diff(range(0, 8), $line));
        play($gamePlay, $engine, [['a', $line[0]], ['b', $o1], ['a', $line[1]], ['b', $o2], ['a', $line[2]]]);

        $alice = viewOf($gamePlay, $engine, 'a');
        Assert::same(Result::Win, $alice->outcome, implode(',', $line));
        Assert::same($line, $alice->winningLine);
        Assert::same(Result::Lose, viewOf($gamePlay, $engine, 'b')->outcome);
        Assert::true($engine->isOver($gamePlay->state($engine, 'r1')));
        refused(fn () => $gamePlay->play($engine, 'r1', 'b', mark($o1 === 8 ? 7 : 8)), 'tictactoe.over');
    }
});

test('full board without line is a draw', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay] = room(Duo);
    play($gamePlay, $engine, [['a', 0], ['b', 1], ['a', 2], ['b', 4], ['a', 3], ['b', 6], ['a', 7], ['b', 8], ['a', 5]]);

    $alice = viewOf($gamePlay, $engine, 'a');
    Assert::same(Result::Draw, $alice->outcome);
    Assert::same([], $alice->winningLine);
    Assert::true($alice->canRematch);
});

test('rematch: O of the previous match starts, score counts', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay, $store] = room(Duo);
    play($gamePlay, $engine, [['a', 0], ['b', 3], ['a', 1], ['b', 4], ['a', 2]]);

    $gamePlay->play($engine, 'r1', 'b', new Move('rematch'));
    $started = array_last($store->load('r1'));
    Assert::same('matchStarted', $started?->type);
    Assert::same(2, $started->matchNumber);
    Assert::same(array_fill(0, 9, null), viewOf($gamePlay, $engine, 'a')->cells);

    refused(fn () => $gamePlay->play($engine, 'r1', 'a', mark(4)), 'tictactoe.notYourTurn');
    play($gamePlay, $engine, [['b', 4]]);
    Assert::same('X', viewOf($gamePlay, $engine, 'b')->mySymbol);

    $alice = viewOf($gamePlay, $engine, 'a');
    Assert::same(1, $alice->myScore);
    Assert::same(0, $alice->theirScore);
});

test('rematch refused while the match runs', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay] = room(Duo);
    play($gamePlay, $engine, [['a', 0]]);
    refused(fn () => $gamePlay->play($engine, 'r1', 'b', new Move('rematch')), 'tictactoe.noRematch');
});

test('spectator cannot play nor rematch', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay] = room(Duo + ['c' => 'Carol']);
    play($gamePlay, $engine, [['a', 0], ['b', 3]]);
    refused(fn () => $gamePlay->play($engine, 'r1', 'c', mark(5)), 'tictactoe.spectator');

    play($gamePlay, $engine, [['a', 1], ['b', 4], ['a', 2]]);
    refused(fn () => $gamePlay->play($engine, 'r1', 'c', new Move('rematch')), 'tictactoe.noRematch');

    $carol = viewOf($gamePlay, $engine, 'c');
    Assert::true($carol->spectator);
    Assert::null($carol->mySymbol);
    Assert::false($carol->myTurn);
});

test('before the first mark, a third arrival cannot take a seat', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay] = room(Duo + ['c' => 'Carol']);
    refused(fn () => $gamePlay->play($engine, 'r1', 'c', mark(0)), 'tictactoe.spectator');
});

const C = TicTacToeEngine::Computer;

test('bestCell wins when it can, blocks otherwise', function (): void {
    $computer = new TicTacToeComputer();
    $alice = [new Player('a', 'Alice', 1000)];
    Assert::same(5, $computer->bestCell(new TicTacToeState($alice, board: ['a', 'a', null, C, C, null, null, null, null], x: 'a', o: C)));
    Assert::same(2, $computer->bestCell(new TicTacToeState($alice, board: ['a', 'a', null, null, C, null, null, null, null], x: 'a', o: C)));
});

test('solo: the computer answers in the same transaction', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay, $store] = room(['a' => 'Alice']);
    play($gamePlay, $engine, [['a', 0]]);

    $events = $store->load('r1');
    Assert::count(2, $events);
    Assert::same(C, $events[1]->playerId);
    $alice = viewOf($gamePlay, $engine, 'a');
    Assert::true($alice->solo);
    Assert::null($alice->oName);
    Assert::true($alice->myTurn);
});

test('solo: about 1 time in TicTacToeComputer::MistakeOneIn the computer plays a second-best cell', function (): void {
    $engine = new TicTacToeEngine(new Randomizer(new Xoshiro256StarStar(42)));
    $state = new TicTacToeState([new Player('a', 'Alice', 1000)]);
    $mistakes = [];
    for ($i = 0; $i < 400; $i++) {
        $cell = $engine->decide($state, 'a', mark(0))[1]->payload['cell'];
        4 === $cell || $mistakes[] = $cell; // the centre is the only answer that does not lose
    }
    $expected = 400 / TicTacToeComputer::MistakeOneIn;
    Assert::true(\count($mistakes) >= $expected / 2 && \count($mistakes) <= $expected * 1.5, \count($mistakes) . " mistakes out of 400, about {$expected} expected");

    // a mistake is the next best score, never any free cell
    $scores = new TicTacToeComputer()->scores(new TicTacToeState($state->players, board: ['a', null, null, null, null, null, null, null, null], x: 'a'));
    $secondBest = max([PHP_INT_MIN, ...array_filter($scores, fn (int $score): bool => $score < $scores[4])]); // PHP_INT_MIN: max() needs a non-empty array
    Assert::same([$secondBest], array_values(array_unique(array_map(fn (int $cell): int => $scores[$cell], $mistakes))));
});

test('mistakes never miss an immediate win or a block', function (): void {
    $engine = new TicTacToeEngine(new Randomizer(new Xoshiro256StarStar(7)));
    $alice = [new Player('a', 'Alice', 1000)];
    $canWin = new TicTacToeState($alice, board: ['a', 'a', null, C, C, null, null, null, null], x: 'a', o: C); // winning beats blocking 2
    $mustBlock = new TicTacToeState($alice, board: ['a', null, null, null, C, null, null, null, null], x: 'a', o: C);
    for ($i = 0; $i < 200; $i++) {
        Assert::same(5, $engine->decide($canWin, 'a', mark(8))[1]->payload['cell']);
        Assert::same(2, $engine->decide($mustBlock, 'a', mark(1))[1]->payload['cell']);
    }
});

test('arrival during a solo match starts a new match', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay, $store, $rooms] = room(['a' => 'Alice']);
    play($gamePlay, $engine, [['a', 0]]);
    $rooms->join('r1', 'tic-tac-toe', 'b', 'Bob', 'page-b');
    $gamePlay->play($engine, 'r1', 'b', new Move('rematch'));

    Assert::same('matchStarted', array_last($store->load('r1'))?->type);
    $alice = viewOf($gamePlay, $engine, 'a');
    Assert::same(array_fill(0, 9, null), $alice->cells);
    Assert::false($alice->solo);
    Assert::false($alice->waiting);
});

test('a spectator arriving after a human match does not restart it', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay, , $rooms] = room(Duo);
    play($gamePlay, $engine, [['a', 0], ['b', 3], ['a', 1], ['b', 4], ['a', 2]]);
    $rooms->join('r1', 'tic-tac-toe', 'c', 'Carol', 'page-c');
    refused(fn () => $gamePlay->play($engine, 'r1', 'c', new Move('rematch')), 'tictactoe.noRematch');
});

test('opponent left: the one who stays plays a new match against the computer', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay, $store, $rooms] = room(Duo);
    play($gamePlay, $engine, [['a', 0], ['b', 3]]);
    $rooms->leave('r1', 'b', 'page-b');

    $alice = viewOf($gamePlay, $engine, 'a');
    Assert::true($alice->waiting);
    Assert::same(array_fill(0, 9, null), $alice->cells);
    Assert::true($alice->myTurn);

    play($gamePlay, $engine, [['a', 3]]); // a cell taken in the abandoned match is free in the new one
    $last = array_slice($store->load('r1'), -3);
    Assert::same(['matchStarted', 'marked', 'marked'], array_map(fn ($event) => $event->type, $last));
    Assert::same(['a', C], [$last[1]->playerId, $last[2]->playerId]);
});

test('opponent back before the next move finds the board', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay, , $rooms] = room(Duo);
    play($gamePlay, $engine, [['a', 0], ['b', 3]]);
    $rooms->leave('r1', 'b', 'page-b');
    $rooms->join('r1', 'tic-tac-toe', 'b', 'Bob', 'page-b2');

    $alice = viewOf($gamePlay, $engine, 'a');
    Assert::same('X', $alice->cells[0]);
    Assert::same('O', $alice->cells[3]);
    Assert::false($alice->waiting);
});

test('activity does not reorder the seats: a spectator never takes a player seat', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay, , $rooms] = room(Duo + ['c' => 'Carol']);
    play($gamePlay, $engine, [['a', 0], ['b', 3], ['a', 1], ['b', 4], ['a', 2]]);
    $rooms->join('r1', 'tic-tac-toe', 'a', 'Alice'); // a move or a reload refreshes joinedAt

    $gamePlay->play($engine, 'r1', 'b', new Move('rematch'));
    play($gamePlay, $engine, [['b', 4]]);
    refused(fn () => $gamePlay->play($engine, 'r1', 'c', mark(0)), 'tictactoe.spectator');
    play($gamePlay, $engine, [['a', 0]]);
    Assert::same('O', viewOf($gamePlay, $engine, 'a')->mySymbol);
});

test('opponent left before their first mark: X plays on against the computer', function (): void {
    $engine = new TicTacToeEngine();
    [$gamePlay, $store, $rooms] = room(Duo);
    play($gamePlay, $engine, [['a', 0]]);
    $rooms->leave('r1', 'b', 'page-b');

    Assert::true(viewOf($gamePlay, $engine, 'a')->myTurn);
    play($gamePlay, $engine, [['a', 4]]);
    Assert::same(['matchStarted', 'marked', 'marked'], array_map(fn ($event) => $event->type, array_slice($store->load('r1'), -3)));
});

test('the computer is a strategy: the engine plays whatever it chooses, through the same checks as a human', function (): void {
    $alice = [new Player('a', 'Alice', 1000)];
    $state = new TicTacToeState($alice);
    $corner = new /** @implements ComputerPlayer<TicTacToeState> */ class implements ComputerPlayer {
        public function move(State $state): Move
        {
            return new Move('mark', ['cell' => 8]);
        }
    };
    Assert::same(8, new TicTacToeEngine(computer: $corner)->decide($state, 'a', mark(0))[1]->payload['cell']);

    $cheat = new /** @implements ComputerPlayer<TicTacToeState> */ class implements ComputerPlayer {
        public function move(State $state): Move
        {
            return new Move('mark', ['cell' => 0]); // the human's cell
        }
    };
    refused(fn () => new TicTacToeEngine(computer: $cheat)->decide($state, 'a', mark(0)), 'tictactoe.taken');
});

test('never wrong (mistakeOneIn 0): the computer always answers the centre to a corner', function (): void {
    $engine = new TicTacToeEngine(computer: new TicTacToeComputer(mistakeOneIn: 0));
    $state = new TicTacToeState([new Player('a', 'Alice', 1000)]);
    for ($i = 0; $i < 50; $i++) {
        Assert::same(4, $engine->decide($state, 'a', mark(0))[1]->payload['cell']);
    }
});
