<?php

declare(strict_types=1);

namespace App\Presentation\Game\RockPaperScissors;

use App\Model\Game\RockPaperScissors\Value\DuelState;
use App\Model\Game\RockPaperScissors\Value\Hand;
use App\Model\Game\RockPaperScissors\Value\RulesMap;
use App\Presentation\Game\GameTemplate;

final class RockPaperScissorsTemplate extends GameTemplate
{
    /**
     * @var list<Hand>
     */
    public array $availableHands = [];

    public RulesMap $rulesMap;

    // stays empty until the opponent state is read from the events
    public DuelState|null $duelState = null;

    public function initData(): void
    {
        parent::initData();
        $this->availableHands = Hand::cases();
        $this->rulesMap = new RulesMap();
    }
}
