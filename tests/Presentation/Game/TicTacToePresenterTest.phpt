<?php

/**
 * TEST: tic-tac-toe presenter, players through the test client
 */

declare(strict_types=1);

use Nette\Application\BadRequestException;
use Raneomik\NetteRealtimeContracts\Locale\PerLocale;
use Tester\Assert;
use Tester\DomQuery;
use Tests\Support\TestClient;
use Tests\Support\TestResult;

require __DIR__ . '/../../bootstrap.php';

function player(string $userId, string $username): TestClient
{
    return new TestClient($userId, $username, 'Game:TicTacToe');
}

/**
 * room id behind the lobby's "new game" button
 */
function newRoom(TestClient $client): string
{
    $href = (string) DomQuery::fromHtml($client->request('default')->html())->find('a.btn-primary')[0]['href'];
    Assert::match('~^/tic-tac-toe/([A-Za-z0-9-]+)/game$~', $href);

    return explode('/', $href)[2];
}

/**
 * @return list<array{topic: string, params: array<string, mixed>, template: string}>
 */
function sent(TestResult $result, string $template): array
{
    return array_values(array_filter($result->published, static fn (array $sent): bool => basename($sent['template']) === $template));
}

test('solo: my mark and the computer answer in the board snippet', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);

    $marked = $a->signal('mark', ['room' => $room, 'cell' => 4]);
    Assert::null($marked->exception);
    Assert::same(2, substr_count($marked->snippets()['snippet--board'] ?? '', 'data-mark='));
    Assert::same([], sent($marked, 'played.stream.latte'));
});

test('arrival during solo: Alice gets an empty board', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    $a->signal('mark', ['room' => $room, 'cell' => 4]);

    $joined = sent(player('b', 'Bob')->request('game', ['room' => $room]), 'joined.stream.latte');
    Assert::count(1, $joined);
    Assert::same("player/a", $joined[0]["topic"]); // each presence its own view (spectators)
    Assert::same(array_fill(0, 9, null), $joined[0]['params']['state']->cells);
});

test('a mark goes privately to every other presence', function (): void {
    [$a, $b, $c] = [player('a', 'Alice'), player('b', 'Bob'), player('c', 'Carol')];
    $room = newRoom($a);
    foreach ([$a, $b, $c] as $client) {
        $client->request('game', ['room' => $room]);
    }

    $played = sent($a->signal('mark', ['room' => $room, 'cell' => 4]), 'played.stream.latte');
    Assert::same(['player/b', 'player/c'], array_column($played, 'topic'));
    Assert::false($played[0]['params']['state']->spectator);
    Assert::true($played[0]['params']['state']->myTurn);
    Assert::true($played[1]['params']['state']->spectator);
});

test('illegal move: toast, nothing published', function (): void {
    [$a, $b] = [player('a', 'Alice'), player('b', 'Bob')];
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    $b->request('game', ['room' => $room]);
    $a->signal('mark', ['room' => $room, 'cell' => 0]);

    $again = $a->signal('mark', ['room' => $room, 'cell' => 1]);
    Assert::contains("It's not your turn.", html_entity_decode($again->snippets()['snippet--toasts'] ?? '', ENT_QUOTES));
    Assert::same([], sent($again, 'played.stream.latte'));
});

test('illegal move: out of range cell', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    foreach ([9, -1] as $cell) {
        $result = $a->signal('mark', ['room' => $room, 'cell' => $cell]);
        Assert::contains('Out of bounds move.', html_entity_decode($result->snippets()['snippet--toasts'] ?? '', ENT_QUOTES));
        Assert::same([], sent($result, 'played.stream.latte'));
    }

    // not an int: rejected by the handler signature before reaching the engine
    $result = $a->signal('mark', ['room' => $room, 'cell' => 'x']);
    Assert::type(BadRequestException::class, $result->exception);
    Assert::same(404, $result->exception->getCode());
});

test('no raw translation key', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    foreach ([$a->request('default'), $a->request('game', ['room' => $room])] as $page) {
        Assert::notContains('tictactoe.', $page->html());
        Assert::notContains('game.', $page->html());
    }
});

test('arrival of a spectator: each presence gets the board from its own side', function (): void {
    [$a, $b, $c] = [player('a', 'Alice'), player('b', 'Bob'), player('c', 'Carol')];
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    $b->request('game', ['room' => $room]);
    $a->signal('mark', ['room' => $room, 'cell' => 0]);

    $joined = sent($c->request('game', ['room' => $room]), 'joined.stream.latte');
    Assert::same(['player/a', 'player/b'], array_column($joined, 'topic'));
    Assert::false($joined[0]['params']['state']->myTurn); // Alice waits for Bob
    Assert::true($joined[1]['params']['state']->myTurn);
});

test('a mark from someone not in the room: back to the lobby, the board untouched', function (): void {
    [$a, $b] = [player('a', 'Alice'), player('b', 'Bob')];
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    $b->request('game', ['room' => $room]);

    $outsider = player('c', 'Carol')->signal('mark', ['room' => $room, 'cell' => 4], ajax: false);
    Assert::match('~^http://localhost/tic-tac-toe/(\?_fid=\w+)?$~', (string) $outsider->redirectUrl());
    Assert::same([], sent($outsider, 'played.stream.latte'));

    // Alice can still open the match: nobody marked
    $marked = $a->signal('mark', ['room' => $room, 'cell' => 0]);
    Assert::null($marked->exception);
    Assert::same(1, substr_count($marked->snippets()['snippet--board'] ?? '', 'data-mark='));
});

test('rematch! before the end: refused with a toast', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);

    $rematch = $a->signal('rematch', ['room' => $room]);
    Assert::null($rematch->exception);
    Assert::contains('There is nothing to restart.', html_entity_decode($rematch->snippets()['snippet--toasts'] ?? '', ENT_QUOTES));
});

test('duo: a wizz reaches the player whose turn it is, never the one to play', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    $b = player('b', 'Bob');
    $b->request('game', ['room' => $room]);
    $a->signal('mark', ['room' => $room, 'cell' => 4]); // Bob's turn

    $nudge = $a->signal('nudge', ['room' => $room]);
    Assert::null($nudge->exception);
    $nudged = sent($nudge, 'nudged.stream.latte');
    Assert::count(1, $nudged);
    Assert::same('player/b', $nudged[0]['topic']);
    Assert::same('Alice', $nudged[0]['params']['player']);

    $mine = $b->signal('nudge', ['room' => $room]); // Bob's own turn: nobody to wizz
    Assert::null($mine->exception);
    Assert::same([], sent($mine, 'nudged.stream.latte'));
});

test('the wizz button waits on the opponent turn, not on mine', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    $b = player('b', 'Bob');
    $b->request('game', ['room' => $room]);
    $a->signal('mark', ['room' => $room, 'cell' => 4]);

    Assert::contains('do=nudge', $a->request('game', ['room' => $room])->html());
    Assert::notContains('do=nudge', $b->request('game', ['room' => $room])->html());
});

test('the opponent board links follow the language it is rendered in, not the sender one', function (): void {
    [$a, $b] = [player('a', 'Alice'), player('b', 'Bob')];
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    $b->request('game', ['room' => $room]);

    $played = sent($a->signal('mark', ['room' => $room, 'cell' => 4, 'locale' => 'fr']), 'played.stream.latte');
    $rematchUrl = $played[0]['params']['rematchUrl'];

    // resolved by the localized hub once per rendering locale
    Assert::type(PerLocale::class, $rematchUrl);
    Assert::match('~^/cs/tic-tac-toe/~', $rematchUrl->in('cs'));
    Assert::match('~^/tic-tac-toe/~', $rematchUrl->in('en'));
});
