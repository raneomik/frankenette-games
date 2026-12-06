<?php

/**
 * TEST: rock paper scissors presenter, two players through the test client
 */

declare(strict_types=1);

use Nette\Application\BadRequestException;
use Tester\Assert;
use Tester\DomQuery;
use Tests\Support\TestClient;
use Tests\Support\TestContainer;
use Tests\Support\TestResult;

require __DIR__ . '/../../bootstrap.php';

/**
 * room id behind the lobby's "new game" button
 */
function newRoom(TestClient $client): string
{
    $href = (string) DomQuery::fromHtml($client->request('default')->html())->find('a.btn-primary')[0]['href'];
    Assert::match('~^/rock-paper-scissors/([A-Za-z0-9-]+)/game$~', $href);

    return explode('/', $href)[2];
}

function assertBadRequest(TestResult $result, int $code): void
{
    Assert::type(BadRequestException::class, $result->exception);
    Assert::same($code, $result->exception->getCode());
}

/**
 * @return list<array{topic: string, params: array<string, mixed>, template: string}>
 */
function sent(TestResult $result, string $template): array
{
    return array_values(array_filter($result->published, static fn (array $sent): bool => basename($sent['template']) === $template));
}

test('room id outside the mask: 404', function (): void {
    assertBadRequest(new TestClient('a', 'Alice')->request('game', ['room' => 'x y']), 404);
});

test('unknown room not issued by the lobby: back to the lobby', function (): void {
    $result = new TestClient('a', 'Alice')->request('game', ['room' => 'never-issued']);
    Assert::match('~^http://localhost/rock-paper-scissors/(\?_fid=\w+)?$~', (string) $result->redirectUrl()); // with the roomGone flash
});

test('a duel: arrival, reload, moves', function (): void {
    $a = new TestClient('a', 'Alice');
    $b = new TestClient('b', 'Bob');
    $room = newRoom($a);

    // A opens the room issued by the lobby: listed in the lobby
    $opened = $a->request('game', ['room' => $room]);
    Assert::null($opened->exception);
    Assert::contains('data-leave-url', $opened->html());
    Assert::contains('waitingRooms.stream.latte', $opened->publishedTemplates('room/lobby'));

    // B arrives: A is told
    $joined = sent($b->request('game', ['room' => $room]), 'joined.stream.latte');
    Assert::count(1, $joined);
    Assert::same("room/{$room}", $joined[0]['topic']);
    Assert::same('b', $joined[0]['params']['sender']);

    // B reloads: nothing new for A
    Assert::same([], sent($b->request('game', ['room' => $room]), 'joined.stream.latte'));

    // A plays
    $played = $a->signal('play', ['room' => $room, 'hand' => 'rock']);
    Assert::true(isset($played->snippets()['snippet--toasts'], $played->snippets()['snippet--opponent']));
    $streams = sent($played, 'played.stream.latte');
    Assert::count(1, $streams);
    Assert::same('a', $streams[0]['params']['sender']);

    // A plays again before B: refused
    $ahead = $a->signal('play', ['room' => $room, 'hand' => 'paper']);
    Assert::contains("Your opponent hasn't played yet.", html_entity_decode($ahead->snippets()['snippet--toasts'] ?? '', ENT_QUOTES));
    Assert::same([], sent($ahead, 'played.stream.latte'));

    // unknown hand: 404
    assertBadRequest($a->signal('play', ['room' => $room, 'hand' => 'banana']), 404);

    // play! is POST only
    Assert::type(BadRequestException::class, $a->request('game', ['room' => $room, 'do' => 'play', 'hand' => 'rock'])->exception);
});

test('B leaves: A goes back to waiting, without B as opponent', function (): void {
    $a = new TestClient('a', 'Alice');
    $b = new TestClient('b', 'Bob');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    $leaveUrl = html_entity_decode((string) DomQuery::fromHtml($b->request('game', ['room' => $room])->html())->find('[data-leave-url]')[0]['data-leave-url']);
    parse_str((string) parse_url($leaveUrl, PHP_URL_QUERY), $query);

    $left = sent($b->signal('leave', ['room' => $room, 'page' => $query['page']]), 'left.stream.latte');
    Assert::count(1, $left);
    Assert::null($left[0]['params']['state']->opponent);
});

/**
 * events written for a room (all games share game_events)
 */
function events(string $room): int
{
    $statement = new PDO('sqlite:' . TestContainer::database())->prepare('SELECT COUNT(*) FROM game_events WHERE room = ?');
    $statement->execute([$room]);

    return (int) $statement->fetchColumn();
}

test('a move from someone not in the room: back to the lobby, nothing played', function (): void {
    $a = new TestClient('a', 'Alice');
    $b = new TestClient('b', 'Bob');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    $b->request('game', ['room' => $room]);

    $outsider = new TestClient('c', 'Carol')->signal('play', ['room' => $room, 'hand' => 'rock'], ajax: false);
    Assert::match('~^http://localhost/rock-paper-scissors/(\?_fid=\w+)?$~', (string) $outsider->redirectUrl());
    Assert::same([], sent($outsider, 'played.stream.latte'));
    Assert::same(0, events($room));
});

test("a move into another game's room: refused, nothing written", function (): void {
    $ticTacToe = new TestClient('a', 'Alice', 'Game:TicTacToe');
    $href = (string) DomQuery::fromHtml($ticTacToe->request('default')->html())->find('a.btn-primary')[0]['href'];
    $room = explode('/', $href)[2];
    $ticTacToe->request('game', ['room' => $room]);
    new TestClient('b', 'Bob', 'Game:TicTacToe')->request('game', ['room' => $room]);

    // Alice is in the room, as a tic-tac-toe player: the rock-paper-scissors page refuses her move there
    $rps = new TestClient('a', 'Alice')->signal('play', ['room' => $room, 'hand' => 'rock'], ajax: false);
    Assert::notNull($rps->redirectUrl());
    Assert::same(0, events($room));
});

test('leave! from a presence already gone: no error', function (): void {
    $result = new TestClient('a', 'Alice')->signal('leave', ['room' => 'never-issued', 'page' => 'p1'], ajax: false);
    Assert::null($result->exception);
    Assert::null($result->redirectUrl());
});

test('translations: no raw key on the lobby and game pages', function (): void {
    $a = new TestClient('a', 'Alice');
    $room = newRoom($a);
    foreach ([$a->request('default'), $a->request('game', ['room' => $room])] as $page) {
        Assert::notContains('game.', $page->html());
        Assert::notContains('rps.', $page->html());
    }
});
