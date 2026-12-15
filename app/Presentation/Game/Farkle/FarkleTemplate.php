<?php

declare(strict_types=1);

namespace App\Presentation\Game\Farkle;

use App\Model\Game\Farkle\Value\FarkleView;
use App\Presentation\Game\GameTemplate;

final class FarkleTemplate extends GameTemplate
{
    // stays empty until the table is read from the events (or set by a move)
    public ?FarkleView $board = null;

    public string $rollUrl = '';

    public string $bankUrl = '';

    public string $pickupUrl = '';

    public string $rematchUrl = '';

    public string $nudgeUrl = '';

    public string $selectUrl = '';
}
