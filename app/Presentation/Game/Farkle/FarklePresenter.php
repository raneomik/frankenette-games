<?php

declare(strict_types=1);

namespace App\Presentation\Game\Farkle;

use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Farkle\FarkleEngine;
use App\Model\Game\Farkle\FarkleState;
use App\Model\Game\Farkle\Value\FarkleView;
use App\Presentation\Game\GamePresenter;
use Nette\Application\Attributes\Requires;
use Raneomik\NetteRateLimiter\Attribute\RateLimit;

/**
 * @extends GamePresenter<FarkleState, FarkleView>
 * @property FarkleTemplate $template
 */
final class FarklePresenter extends GamePresenter
{
    public function __construct(
        private readonly FarkleEngine $engine,
    ) {
        parent::__construct();
    }

    protected function engine(): FarkleEngine
    {
        return $this->engine;
    }

    /**
     * signal links for the table: Mercure renders it without a presenter
     */
    protected function streamParams(): array
    {
        return [
            'rollUrl' => $this->link('roll!', [
                'room' => $this->room,
            ]),
            'bankUrl' => $this->link('bank!', [
                'room' => $this->room,
            ]),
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
        [
            'rollUrl' => $this->template->rollUrl,
            'bankUrl' => $this->template->bankUrl,
            'rematchUrl' => $this->template->rematchUrl,
        ] = $this->streamParams();
    }

    protected function publishView(string $room, string $stream, string $viewerId, array $params): void
    {
        $this->toEachOther($this->gamePlay->state($this->engine, $room), $stream, $params);
    }

    #[RateLimit(name: 'play')]
    #[Requires(methods: 'POST')]
    public function handleRoll(string $room): void
    {
        $this->move($room, new Move('roll', [
            'keep' => $this->keep(),
        ]));
    }

    #[RateLimit(name: 'play')]
    #[Requires(methods: 'POST')]
    public function handleBank(string $room): void
    {
        $this->move($room, new Move('bank', [
            'keep' => $this->keep(),
        ]));
    }

    #[RateLimit(name: 'play')]
    #[Requires(methods: 'POST')]
    public function handleRematch(string $room): void
    {
        $this->move($room, new Move('rematch'));
    }

    /**
     * keep[] checkboxes from the POST body: digit strings become ints, anything else goes as is and the engine refuses it
     */
    private function keep(): mixed
    {
        $keep = $this->getHttpRequest()->getPost('keep') ?? [];

        return \is_array($keep)
            ? array_map(static fn (mixed $index): mixed => \is_string($index) && ctype_digit($index) && 3 > \strlen($index) ? (int) $index : $index, $keep)
            : $keep;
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
     * each other presence (opponent, spectators) gets the table from its own side: "your turn" is not for everyone
     * @param array<string, mixed> $params
     */
    private function toEachOther(FarkleState $state, string $stream, array $params): void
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
