<?php

declare(strict_types=1);

namespace App\Model\Game\Room\Value;

readonly class WaitingRoom
{
    public function __construct(
        public string $id,
        public string $lonelyPlayer,
        public string $userId,
    ) {
    }
}
