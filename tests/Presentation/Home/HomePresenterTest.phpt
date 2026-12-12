<?php

/**
 * TEST: the home page is the games lobby: one card link per game, every string translated
 */

declare(strict_types=1);

use Tester\Assert;
use Tester\DomQuery;
use Tests\Support\TestClient;

require __DIR__ . '/../../bootstrap.php';

$html = new TestClient('home-visitor', 'Visitor', 'Home')->request('default')->html();
$hrefs = array_map(static fn ($a): string => (string) $a['href'], DomQuery::fromHtml($html)->find('a.card'));

Assert::count(1, array_filter($hrefs, static fn (string $h): bool => str_contains($h, 'rock-paper-scissors')));
Assert::count(1, array_filter($hrefs, static fn (string $h): bool => str_contains($h, 'tic-tac-toe')));
Assert::count(1, array_filter($hrefs, static fn (string $h): bool => str_contains($h, 'farkle')));
Assert::notContains('home.', $html);
Assert::contains('<title>Mini games | frankenette games</title>', $html);
