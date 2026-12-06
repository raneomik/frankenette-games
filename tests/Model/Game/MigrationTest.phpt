<?php

declare(strict_types=1);

use Tester\Assert;
use Tests\Support\TestDatabase;

require __DIR__ . '/../../bootstrap.php';

test('rooms and game_events are backfilled from room_players and game_records', function (): void {
    $database = TestDatabase::create(until: '20261111180204');
    $database->query('INSERT INTO room_players', [
        ['room' => 'r1', 'userId' => 'a', 'username' => 'Alice', 'joinedAt' => 1000, 'pageId' => 'p1'],
        ['room' => 'r1', 'userId' => 'b', 'username' => 'Bob', 'joinedAt' => 900, 'pageId' => 'p2'],
    ]);
    $records = [
        ['a', 'rock', 1, '2026-11-20 10:00:00'],
        ['b', 'scissors', 1, '2026-11-20 10:00:05'],
        ['a', 'paper', 2, 1795125188], // what Nette actually stores for a DateTime in SQLite
    ];
    foreach ($records as [$userId, $move, $round, $createdAt]) {
        $database->table('game_records')->insert(['room' => 'r1', 'userId' => $userId, 'username' => $userId, 'move' => $move, 'round' => $round, 'createdAt' => $createdAt]);
    }

    TestDatabase::migrate($database->getConnection(), after: '20261111180204');

    $rooms = $database->query('SELECT * FROM rooms')->fetchAll();
    Assert::count(1, $rooms);
    Assert::same(['r1', 'rps', 900], [$rooms[0]->id, $rooms[0]->game, $rooms[0]->createdAt]);

    $events = $database->query("SELECT room, matchNumber, userId, type, json_extract(payload, '$.hand') AS hand, json_extract(payload, '$.round') AS round, createdAt FROM game_events ORDER BY id")->fetchAll();
    Assert::count(3, $events);
    foreach ($records as $i => [$userId, $move, $round, $createdAt]) {
        Assert::same(['r1', 1, $userId, 'handChosen', $move, $round, \is_int($createdAt) ? $createdAt : strtotime($createdAt . ' UTC')], [
            $events[$i]->room, $events[$i]->matchNumber, $events[$i]->userId, $events[$i]->type,
            $events[$i]->hand, $events[$i]->round, $events[$i]->createdAt,
        ]);
    }
});
