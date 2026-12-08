<?php

declare(strict_types=1);

namespace App\Presentation\Game;

use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Move;
use Nette\Application\Attributes\Requires;
use Raneomik\NetteRateLimiter\Attribute\RateLimit;

/**
 * games with seats, turns and rematches (tic-tac-toe, farkle): every move goes through the engine and the event log,
 * each presence (opponent, spectators) gets the board from its own side
 * @template TState of State
 * @template TView of object
 * @extends GamePresenter<TState, TView>
 */
abstract class TurnBasedGamePresenter extends GamePresenter
{
    /**
     * puts the board after a move into the game's template (its type differs per game)
     * @param TView $view
     */
    abstract protected function showBoard(object $view): void;

    /**
     * someone joins a player who is playing the computer: a match between the two starts
     */
    protected function arrived(string $room, string $playerId): void
    {
        try {
            $this->gamePlay->play($this->engine(), $room, $playerId, new Move('rematch'));
        } catch (IllegalMove) { // nothing to restart (empty room, match between humans)
        }
    }

    protected function publishView(string $room, string $stream, string $viewerId, array $params): void
    {
        $this->toEachOther($this->gamePlay->state($this->engine(), $room), $stream, $params);
    }

    #[RateLimit(name: 'play')]
    #[Requires(methods: 'POST')]
    public function handleRematch(string $room): void
    {
        $this->move($room, new Move('rematch'));
    }

    protected function move(string $room, Move $move): void
    {
        $this->room = $room;
        $myId = (string) $this->me->id;

        try {
            $state = $this->gamePlay->play($this->engine(), $room, $myId, $move);
        } catch (IllegalMove $illegalMove) {
            $this->flashMessage($this->translate($illegalMove->translationKey), 'warning');
            $this->redrawControl('toasts');

            if (! $this->isAjax()) {
                $this->redirect('this');
            }
            return;
        }

        $this->rooms->join($room, $this->engine()->key(), $myId, $this->username()); // refreshes joinedAt: an active player is not stale for cleanRooms

        $this->toEachOther($state, 'played', [
            'player' => $this->username(),
            'rematch' => 'rematch' === $move->type,
        ]);

        $this->showBoard($this->engine()->view($state, $myId));
        $this->redrawControl('board');

        if (! $this->isAjax()) {
            $this->redirect('this');
        } // without JS: Post/Redirect/Get
    }

    /**
     * each other presence (opponent, spectators) gets the board from its own side: "your turn" is not for everyone
     * @param TState $state
     * @param array<string, mixed> $params
     */
    private function toEachOther(State $state, string $stream, array $params): void
    {
        $myId = (string) $this->me->id;
        foreach ($state->players as $player) {
            if ($player->userId !== $myId) {
                $this->messenger->toPlayer($player->userId, $this->streamTemplate($stream), $params + [
                    'state' => $this->engine()->view($state, $player->userId),
                ] + $this->streamParams());
            }
        }
    }
}
