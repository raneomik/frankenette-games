<?php

declare(strict_types=1);

namespace App\Presentation\Game;

use App\Model\Game\Engine\Exception\IllegalMove;
use App\Model\Game\Engine\State;
use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Engine\Value\TurnView;
use Nette\Application\Attributes\Requires;
use Raneomik\NettePWA\Push\Notification;
use Raneomik\NetteRateLimiter\Attribute\RateLimit;
use Raneomik\NetteRealtimeContracts\Locale\PerLocale;
use Tracy\Debugger;

/**
 * games with seats, turns and rematches (tic-tac-toe, farkle): every move goes through the engine and the event log,
 * each presence (opponent, spectators) gets the board from its own side
 * @template TState of State
 * @template TView of TurnView
 * @extends GamePresenter<TState, TView>
 */
abstract class TurnBasedGamePresenter extends GamePresenter
{
    /**
     * seconds of the opponent's turn before the wizz button shows (template/_nudge.latte)
     */
    public const int NudgeAfter = 20;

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

    /**
     * a wizz to the opponent taking their time: a push notification (shown even with the game in front) and, on their
     * open page, a toast and a shake; only on their turn, rate limited (nudge: one per NudgeAfter seconds) once there is
     * someone to wizz: a click off their turn costs nothing, and a refusal is a toast, not the 429 page
     */
    #[Requires(methods: 'POST')]
    public function handleNudge(string $room): void
    {
        $this->room = $room;
        $target = $this->toNudge($room, (string) $this->me->id);

        if (null === $target) {
            $this->flashMessage($this->translate('game.noNudge'), 'warning');
        } elseif (! $this->rateLimiter->attempt('nudge')) {
            $this->flashMessage($this->translate('game.nudgeTooSoon'), 'warning');
        } else {
            $this->messenger->toPlayer($target, __DIR__ . '/template/nudged.stream.latte', [
                'player' => $this->username(),
            ]);
            $this->pushNudge($target, $room);
            $this->flashMessage($this->translate('game.nudgeSent'), 'info');
        }

        $this->redrawControl('toasts');
        if (! $this->isAjax()) {
            $this->redirect('this');
        }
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
     * the human whose turn it is, when it is neither mine nor the computer's, and I play in this match
     */
    private function toNudge(string $room, string $myId): ?string
    {
        $state = $this->gamePlay->state($this->engine(), $room);
        $mine = $this->engine()->view($state, $myId);
        if ($this->engine()->isOver($state) || $mine->myTurn || $mine->spectator) {
            return null;
        }

        foreach ($state->players as $player) {
            if ($player->userId !== $myId && $this->engine()->view($state, $player->userId)->myTurn) {
                return $player->userId;
            }
        }

        return null;
    }

    /**
     * never throws: a push failure must not break the wizz shown on the page
     */
    private function pushNudge(string $playerId, string $room): void
    {
        try {
            $failures = $this->push->send(
                "player/{$playerId}",
                new PerLocale(fn (string $locale): Notification => new Notification(
                    $this->translate('game.nudgeTitle', [
                        'username' => $this->username(),
                    ], locale: $locale),
                    $this->translate('game.nudgeBody', locale: $locale),
                    $this->link('//join', [
                        'room' => $room,
                        'locale' => null,
                    ]),
                    tag: "nudge-{$room}",
                    always: true, // the game may be open in a background tab, or left in front while away
                )),
            );

            foreach ($failures as $failure) {
                Debugger::log("Web push failed: {$failure->getReason()}", Debugger::WARNING);
            }
        } catch (\Throwable $e) {
            Debugger::log($e, Debugger::EXCEPTION);
        }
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
