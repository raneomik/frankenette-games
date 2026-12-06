<?php

declare(strict_types=1);

namespace App\Presentation\Game\TicTacToe;

use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\TicTacToe\TicTacToeEngine;
use App\Model\Game\TicTacToe\TicTacToeState;
use App\Model\Game\TicTacToe\Value\TicTacToeView;
use App\Presentation\Game\GamePresenter;
use Nette\Application\Attributes\Requires;
use Raneomik\NetteRateLimiter\Attribute\RateLimit;

/**
 * @extends GamePresenter<TicTacToeState, TicTacToeView>
 * @property TicTacToeTemplate $template
 */
final class TicTacToePresenter extends GamePresenter
{
    public function __construct(
        private readonly TicTacToeEngine $engine,
    ) {
        parent::__construct();
    }

    protected function engine(): TicTacToeEngine
    {
        return $this->engine;
    }

    /**
     * signal links for the board: Mercure renders it without a presenter
     */
    protected function streamParams(): array
    {
        return [
            'markUrls' => array_map(fn (int $cell): string => $this->link('mark!', [
                'room' => $this->room,
                'cell' => $cell,
            ]), range(0, 8)),
            'rematchUrl' => $this->link('rematch!', [
                'room' => $this->room,
            ]),
        ];
    }

    /**
     * someone joins a player who is playing the computer: a match between the two starts
     */
    protected function arrived(string $room, string $playerId): void
    {
        try {
            $this->gamePlay->play($this->engine, $room, $playerId, new Move('rematch'));
        } catch (IllegalMove) { // nothing to restart (empty room, match between humans)
        }
    }

    public function renderGame(): void
    {
        parent::renderGame();

        $this->template->board ??= $this->view($this->room, (string) $this->me->id);
        ['markUrls' => $this->template->markUrls, 'rematchUrl' => $this->template->rematchUrl] = $this->streamParams();
    }

    protected function publishView(string $room, string $stream, string $viewerId, array $params): void
    {
        $this->toEachOther($this->gamePlay->state($this->engine, $room), $stream, $params);
    }

    #[RateLimit(name: 'play')]
    #[Requires(methods: 'POST')]
    public function handleMark(string $room, int $cell): void
    {
        $this->move($room, new Move('mark', [
            'cell' => $cell,
        ]));
    }

    #[RateLimit(name: 'play')]
    #[Requires(methods: 'POST')]
    public function handleRematch(string $room): void
    {
        $this->move($room, new Move('rematch'));
    }

    private function move(string $room, Move $move): void
    {
        $this->room = $room;
        $myId = (string) $this->me->id;

        try {
            $state = $this->gamePlay->play($this->engine, $room, $myId, $move);
        } catch (IllegalMove $illegalMove) {
            $this->flashMessage($this->translate($illegalMove->translationKey), 'warning');
            $this->redrawControl('toasts');

            if (! $this->isAjax()) {
                $this->redirect('this');
            }
            return;
        }

        $this->rooms->join($room, $this->engine->key(), $myId, $this->username()); // refreshes joinedAt: an active player is not stale for cleanRooms

        $this->toEachOther($state, 'played', [
            'player' => $this->username(),
            'rematch' => 'rematch' === $move->type,
        ]);

        $this->template->board = $this->engine->view($state, $myId);
        $this->redrawControl('board');

        if (! $this->isAjax()) {
            $this->redirect('this');
        } // without JS: Post/Redirect/Get
    }

    /**
     * each other presence (opponent, spectators) gets the board from its own side: "your turn" is not for everyone
     * @param array<string, mixed> $params
     */
    private function toEachOther(TicTacToeState $state, string $stream, array $params): void
    {
        $myId = (string) $this->me->id;
        foreach ($state->players as $player) {
            if ($player->userId !== $myId) {
                $this->messenger->toPlayer($player->userId, $this->streamTemplate($stream), $params + [
                    'state' => $this->engine->view($state, $player->userId),
                ] + $this->streamParams());
            }
        }
    }
}
