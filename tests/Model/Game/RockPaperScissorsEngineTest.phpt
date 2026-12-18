<?php

declare(strict_types=1);

use App\Model\Game\Engine\ComputerPlayer;
use App\Model\Game\Engine\EventStore;
use App\Model\Game\Engine\GamePlay;
use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\RockPaperScissors\RockPaperScissorsComputer;
use App\Model\Game\RockPaperScissors\RockPaperScissorsEngine;
use App\Model\Game\RockPaperScissors\RockPaperScissorsState;
use App\Model\Game\RockPaperScissors\Value\Hand;
use App\Model\Game\Room\RoomFacade;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Tester\Assert;
use Tests\Support\DuelScenarios;
use Tests\Support\TestDatabase;

require __DIR__ . '/../../bootstrap.php';

/**
 * @param array<string, string> $players userId => username, in arrival order
 * @return array{GamePlay, EventStore}
 */
function room(array $players): array
{
    $database = TestDatabase::create();
    $rooms = new RoomFacade($database);
    $joinedAt = 1000;
    foreach ($players as $userId => $username) {
        $rooms->join('r1', 'rps', $userId, $username, "page-{$userId}");
        $database->table('room_players')->where('userId', $userId)->update(['joinedAt' => $joinedAt++]);
    }
    $store = new EventStore($database);

    return [new GamePlay($database, $store, $rooms), $store];
}

function hand(string $hand): Move
{
    return new Move('hand', ['hand' => $hand]);
}

test('duel scenarios', function (): void {
    $engine = new RockPaperScissorsEngine();
    foreach (DuelScenarios::all() as $name => $scenario) {
        [$gamePlay, $store] = room($scenario['players']);
        foreach ($scenario['moves'] as [$userId, $hand, $round]) {
            $gamePlay->play($engine, 'r1', $userId, hand($hand));
            Assert::same(['hand' => $hand, 'round' => $round], array_last($store->load('r1'))?->payload, $name);
        }
        Assert::equal($scenario['expected'], $engine->view($gamePlay->state($engine, 'r1'), $scenario['viewer']), $name);
    }
});

test('a move ahead of the opponent is refused and not written', function (): void {
    $engine = new RockPaperScissorsEngine();
    [$gamePlay, $store] = room(['a' => 'Alice', 'b' => 'Bob']);
    $gamePlay->play($engine, 'r1', 'a', hand('rock'));
    $e = Assert::exception(fn () => $gamePlay->play($engine, 'r1', 'a', hand('paper')), IllegalMove::class);
    Assert::same('rps.notYet', $e?->translationKey);
    Assert::count(1, $store->load('r1'));
});

test('no opponent: refused', function (): void {
    $engine = new RockPaperScissorsEngine();
    [$gamePlay, $store] = room(['a' => 'Alice']);
    $e = Assert::exception(fn () => $gamePlay->play($engine, 'r1', 'a', hand('rock')), IllegalMove::class);
    Assert::same('rps.noOpponent', $e?->translationKey);
    Assert::same([], $store->load('r1'));
});

test('unknown hand: refused', function (): void {
    $engine = new RockPaperScissorsEngine();
    [$gamePlay] = room(['a' => 'Alice', 'b' => 'Bob']);
    $e = Assert::exception(fn () => $gamePlay->play($engine, 'r1', 'a', hand('banana')), IllegalMove::class);
    Assert::same('rps.unknownHand', $e?->translationKey);
});

test('solo: the computer draws a hand, nothing is stored', function (): void {
    $state = new RockPaperScissorsEngine()->solo(Hand::Rock, 'Computer');
    Assert::true($state->solo);
    Assert::same('Computer', $state->opponent);
    Assert::same(Hand::Rock, $state->mine);
    Assert::contains($state->revealed, Hand::cases());
});

test('solo: the computer is a strategy, its hand is the one revealed', function (): void {
    $spock = new /** @implements ComputerPlayer<RockPaperScissorsState> */ class implements ComputerPlayer {
        public function move(State $state): Move
        {
            return new Move('hand', ['hand' => Hand::Spock->value]);
        }
    };
    Assert::same(Hand::Spock, new RockPaperScissorsEngine(computer: $spock)->solo(Hand::Rock, 'Computer')->revealed);
});

test('the default computer plays every hand', function (): void {
    $computer = new RockPaperScissorsComputer(new Randomizer(new Xoshiro256StarStar(3)));
    $seen = [];
    for ($i = 0; $i < 200; $i++) {
        $seen[$computer->move(new RockPaperScissorsState([]))->payload['hand']] = true;
    }
    Assert::same(count(Hand::cases()), count($seen));
});
