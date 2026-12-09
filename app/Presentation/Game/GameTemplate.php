<?php

declare(strict_types=1);

namespace App\Presentation\Game;

use App\Model\Game\Room\Value\WaitingRoom;
use Nette;
use Tracy\Debugger;

class GameTemplate extends Nette\Bridges\ApplicationLatte\Template
{
    public Nette\Security\User $user;

    public string $basePath = '';

    public string $baseUrl = '';
    
    /**
     * @var list<\stdClass>
     */
    public array $flashes;

    /**
     * @var list<WaitingRoom>
     */
    public array $rooms = [];

    public string $room = 'lobby';

    public string $newRoom = '';

    public string $pageId = ''; // identifies this page for the leave! signal

    public bool $debug = false; // dev-only controls (Clean all)

    public function initData(): void
    {
        $this->debug = ! Debugger::$productionMode;
    }
}
