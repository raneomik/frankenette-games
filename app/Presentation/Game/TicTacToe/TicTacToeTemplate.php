<?php

declare(strict_types=1);

namespace App\Presentation\Game\TicTacToe;

use App\Model\Game\TicTacToe\Value\TicTacToeView;
use App\Presentation\Game\GameTemplate;

final class TicTacToeTemplate extends GameTemplate
{
    // stays empty until the board is read from the events (or set by a move)
    public ?TicTacToeView $board = null;

    /**
     * @var list<string> mark! link per cell
     */
    public array $markUrls = [];

    public string $rematchUrl = '';

    public string $nudgeUrl = '';
}
