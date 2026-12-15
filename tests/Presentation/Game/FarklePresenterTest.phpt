<?php

/**
 * TEST: farkle presenter, players through the test client
 */

declare(strict_types=1);

use Tester\Assert;
use Tester\DomQuery;
use Tests\Support\TestClient;
use Tests\Support\TestResult;

require __DIR__ . '/../../bootstrap.php';

function player(string $userId, string $username): TestClient
{
    return new TestClient($userId, $username, 'Game:Farkle');
}

/**
 * room id behind the lobby's "new game" button
 */
function newRoom(TestClient $client): string
{
    $href = (string) DomQuery::fromHtml($client->request('default')->html())->find('a.btn-primary')[0]['href'];
    Assert::match('~^/farkle/([A-Za-z0-9-]+)/game$~', $href);

    return explode('/', $href)[2];
}

/**
 * @return list<array{topic: string, params: array<string, mixed>, template: string}>
 */
function sent(TestResult $result, string $template): array
{
    return array_values(array_filter($result->published, static fn (array $sent): bool => basename($sent['template']) === $template));
}

/**
 * @param list<string> $keep
 */
function move(TestClient $client, string $room, string $signal, array $keep = []): TestResult
{
    return $client->request('game', ['room' => $room, 'do' => $signal], 'POST', post: ['keep' => $keep], ajax: true);
}

test('the game page renders without raw translation keys', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $html = $a->request('game', ['room' => $room])->html();
    Assert::notContains('farkle.', $html);
    Assert::contains('Farkle', $html);
    Assert::true(isset(DomQuery::fromHtml($html)->find('[data-counter]')[0]['hidden'])); // nothing to count before the first roll
});

test('solo: first roll shows the dice in the board snippet', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);

    $rolled = move($a, $room, 'roll');
    Assert::null($rolled->exception);
    $board = $rolled->snippets()['snippet--board'] ?? '';
    // 6 dice to pick from, or I farkled: the computer played its turn and it is my turn again, no dice on the table
    Assert::contains(substr_count($board, 'name="keep[]"'), [0, 6]);
    Assert::contains('data-roll', $board);
    Assert::match('~<button[^>]*data-roll>[^<\d]+</button>~', $board); // no dice count: it changes with the dice ticked
    Assert::notContains('farkle.', $board);
    Assert::same([], sent($rolled, 'played.stream.latte'));
});

test('keep is read from the POST body: a forged index is refused with a toast', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    move($a, $room, 'roll');

    $forged = move($a, $room, 'roll', ['9']);
    Assert::contains('Invalid dice selection.', html_entity_decode($forged->snippets()['snippet--toasts'] ?? '', ENT_QUOTES));
});

test('duo: my roll is streamed to the opponent', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    player('b', 'Bob')->request('game', ['room' => $room]);

    $played = sent(move($a, $room, 'roll'), 'played.stream.latte');
    Assert::count(1, $played);
    Assert::same('player/b', $played[0]['topic']);
});

test('bank is the main button once dice are on the table, roll stays discreet', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    for ($i = 0; $i < 20; $i++) {
        $board = move($a, $room, 'roll')->snippets()['snippet--board'] ?? '';
        if (str_contains($board, 'name="keep[]"')) {
            break;
        }
    }

    $dom = DomQuery::fromHtml($board);
    Assert::contains('btn-primary', (string) $dom->find('button[formaction]')[0]['class']);
    Assert::notContains('btn-primary', (string) $dom->find('button[data-roll]')[0]['class']);
    Assert::same('1000', (string) $dom->find('x-farkle-keep')[0]['data-min-bank']); // score not opened yet
    Assert::false(isset($dom->find('[data-counter]')[0]['hidden'])); // dice on the table: the turn counter shows
    Assert::count(64, json_decode((string) $dom->find('x-farkle-keep')[0]['data-points'], flags: JSON_THROW_ON_ERROR)); // one per selection of 6 dice
});


test('rematch! before the end: refused with a toast', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);

    $rematch = $a->signal('rematch', ['room' => $room]);
    Assert::null($rematch->exception);
    Assert::contains('There is nothing to restart.', html_entity_decode($rematch->snippets()['snippet--toasts'] ?? '', ENT_QUOTES));
});

test('the dice ticked on my turn go live to the others, indices on the table only; off my turn, nothing', function (): void {
    $players = [player('a', 'Alice'), player('b', 'Bob')];
    $room = newRoom($players[0]);
    $players[0]->request('game', ['room' => $room]);
    $players[1]->request('game', ['room' => $room]);

    // a farkle passes the turn: roll until dice stay on the table
    $turn = 0;
    while (! str_contains(move($players[$turn], $room, 'roll')->snippets()['snippet--board'] ?? '', 'name="keep[]"')) {
        $turn = 1 - $turn;
    }

    $sent = sent(move($players[$turn], $room, 'select', ['0', '9', 'x']), 'selected.stream.latte');
    Assert::count(1, $sent);
    Assert::same([0], $sent[0]['params']['selected']);
    Assert::same([], sent(move($players[1 - $turn], $room, 'select', ['0']), 'selected.stream.latte'));
});

test('three players: the board lists every seat with its score from mine on, the one to play highlighted', function (): void {
    $a = player('a', 'Alice');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    player('b', 'Bob')->request('game', ['room' => $room]);
    $c = player('c', 'Carol');
    $html = $c->request('game', ['room' => $room])->html();
    Assert::notContains('farkle.', $html);
    $seats = DomQuery::fromHtml($html)->find('ol li.badge');
    Assert::same(['Carol 0', 'Alice 0', 'Bob 0'], array_map(fn ($li): string => preg_replace('~\s+~', ' ', trim(strip_tags((string) $li->asXML()))), $seats));
    Assert::same('true', (string) $seats[1]['aria-current']); // from Carol on: Alice, who starts, is second
});
