<?php

declare(strict_types=1);

namespace App\Model\Game\Engine\Value;

enum Result: string
{
    case Win = 'win';

    case Lose = 'lose';

    case Draw = 'draw';
}
