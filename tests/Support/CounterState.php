<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Model\Game\Engine\State;

final readonly class CounterState implements State
{
    /**
     * @param array<mixed> $last payload of the last event
     */
    public function __construct(
        public int $total = 0,
        public array $last = [],
    ) {
    }
}
