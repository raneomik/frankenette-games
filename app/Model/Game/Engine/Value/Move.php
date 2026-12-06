<?php

declare(strict_types=1);

namespace App\Model\Game\Engine\Value;

/**
 * what a player asks for; the engine decides whether it becomes events
 */
final readonly class Move
{
    /**
     * @param array<mixed> $payload
     */
    public function __construct(
        public string $type,
        public array $payload = [],
    ) {
    }
}
