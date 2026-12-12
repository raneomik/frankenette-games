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
use Raneomik\NetteRealtimeContracts\Locale\PerLocale;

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
            'markUrls' => array_map(fn (int $cell): PerLocale => $this->streamLink('mark!', [
                'room' => $this->room,
                'cell' => $cell,
            ]), range(0, 8)),
            'rematchUrl' => $this->streamLink('rematch!', [
                'room' => $this->room,
            ]),
            'nudgeUrl' => $this->streamLink('nudge!', [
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
        ] = PerLocale::resolve($this->streamParams(), $this->translator->getLocale());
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
