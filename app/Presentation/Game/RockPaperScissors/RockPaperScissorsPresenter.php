<?php

declare(strict_types=1);

namespace App\Presentation\Game\RockPaperScissors;

use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\RockPaperScissors\RockPaperScissorsEngine;
use App\Model\Game\RockPaperScissors\RockPaperScissorsState;
use App\Model\Game\RockPaperScissors\Value\DuelState;
use App\Model\Game\RockPaperScissors\Value\Hand;
use App\Model\Game\Room\Value\Player;
use App\Presentation\Game\GamePresenter;
use Nette\Application\Attributes\Requires;
use Raneomik\NetteRateLimiter\Attribute\RateLimit;

/**
 * @extends GamePresenter<RockPaperScissorsState, DuelState>
 * @property RockPaperScissorsTemplate $template
 */
final class RockPaperScissorsPresenter extends GamePresenter
{
    public function __construct(
        private readonly RockPaperScissorsEngine $engine,
    ) {
        parent::__construct();
    }

    protected function engine(): RockPaperScissorsEngine
    {
        return $this->engine;
    }

    /**
     * topic of the first release ("room/lobby"), kept: open lobbies stay subscribed to it
     */
    protected function lobbyId(): string
    {
        return 'lobby';
    }

    protected function streamParams(): array
    {
        return [
            'availableHands' => Hand::cases(),
        ];
    }

    public function renderGame(): void
    {
        parent::renderGame();

        $this->template->duelState ??= $this->view($this->room, (string) $this->me->id); // already set by handlePlay in solo mode
    }

    #[RateLimit(name: 'play')]
    #[Requires(methods: 'POST')]
    public function handlePlay(string $hand, string $room): void
    {
        $this->room = $room;
        $move = Hand::tryFrom($hand) ?? $this->error('Unknown hand');
        $myId = (string) $this->me->id;

        $opponent = $this->rooms->opponent($room, $myId);

        // solo while waiting for an opponent: the computer draws a hand, nothing is stored (no rounds or score to mix with the future duel)
        if (! $opponent instanceof Player) {
            $this->template->duelState = $this->engine->solo($move, $this->translate('game.computer'));
            $this->redrawControl('opponent');

            if (! $this->isAjax()) {
                $this->redirect('this');
            } // shortcut: without JS, the redirect loses the solo result; it should go through the session
            return;
        }

        try {
            $state = $this->gamePlay->play($this->engine, $room, $myId, new Move('hand', [
                'hand' => $move->value,
            ]));
        } catch (IllegalMove $illegalMove) { // e.g. one move per round: wait until the opponent has played the current round
            $this->flashMessage($this->translate($illegalMove->translationKey), 'warning');
            $this->redrawControl('toasts');

            if (! $this->isAjax()) {
                $this->redirect('this');
            }

            return;
        }

        $this->rooms->join($room, $this->engine->key(), $myId, $this->username()); // refreshes joinedAt: an active player is not stale for cleanRooms

        // to the others: "X played" + their opponent card from their side
        $this->messenger->toOthers($room, $myId, $this->streamTemplate('played'), [
            'player' => $this->username(),
            'state' => $this->engine->view($state, $opponent->userId),
        ] + $this->streamParams());

        // local: confirmation for me only + my opponent card (hand revealed if the round is complete)
        $this->flashMessage($this->translate('rps.moveIn'), 'success');
        $this->redrawControl('toasts');
        $this->redrawControl('opponent');

        if (! $this->isAjax()) {
            $this->redirect('this');
        } // without JS: Post/Redirect/Get, the signal URL does not stay in the address bar
    }
}
