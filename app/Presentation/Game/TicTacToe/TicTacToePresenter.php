<?php

declare(strict_types=1);

namespace App\Presentation\Game\TicTacToe;

use App\Model\Game\Engine\Value\Move;
use App\Model\Game\TicTacToe\TicTacToeEngine;
use App\Model\Game\TicTacToe\TicTacToeState;
use App\Model\Game\TicTacToe\Value\TicTacToeView;
use App\Presentation\Game\TurnBasedGamePresenter;
use Nette\Application\Attributes\Requires;
use Raneomik\NetteRateLimiter\Attribute\RateLimit;

/**
 * @extends TurnBasedGamePresenter<TicTacToeState, TicTacToeView>
 * @property TicTacToeTemplate $template
 */
final class TicTacToePresenter extends TurnBasedGamePresenter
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
            'nudgeUrl' => $this->link('nudge!', [
                'room' => $this->room,
            ]),
        ];
    }

    protected function showBoard(object $view): void
    {
        $this->template->board = $view;
    }

    public function renderGame(): void
    {
        parent::renderGame();

        $this->template->board ??= $this->view($this->room, (string) $this->me->id);
        [
            'markUrls' => $this->template->markUrls,
            'rematchUrl' => $this->template->rematchUrl,
            'nudgeUrl' => $this->template->nudgeUrl,
        ] = $this->streamParams();
    }

    #[RateLimit(name: 'play')]
    #[Requires(methods: 'POST')]
    public function handleMark(string $room, int $cell): void
    {
        $this->move($room, new Move('mark', [
            'cell' => $cell,
        ]));
    }
}
