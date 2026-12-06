<?php

declare(strict_types=1);

namespace App\Model\Game\Engine\Value;

/**
 * a fact of the game, appended to game_events and replayed to rebuild the state
 */
final readonly class Event
{
    /**
     * @param array<mixed> $payload
     */
    public function __construct(
        public string $type,
        public ?string $playerId,
        public array $payload = [],
        public int $matchNumber = 1,
    ) {
    }
}
