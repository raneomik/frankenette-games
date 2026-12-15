<?php

declare(strict_types=1);

namespace App\Presentation\Game\Farkle;

use App\Model\Game\Engine\Value\Move;
use App\Model\Game\Farkle\FarkleEngine;
use App\Model\Game\Farkle\FarkleState;
use App\Model\Game\Farkle\Value\FarkleView;
use App\Presentation\Game\TurnBasedGamePresenter;
use Nette\Application\Attributes\Requires;
use Raneomik\NetteRateLimiter\Attribute\RateLimit;
use Raneomik\NetteRealtimeContracts\Locale\PerLocale;

/**
 * @extends TurnBasedGamePresenter<FarkleState, FarkleView>
 * @property FarkleTemplate $template
 */
final class FarklePresenter extends TurnBasedGamePresenter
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
            'rollUrl' => $this->streamLink('roll!', [
                'room' => $this->room,
            ]),
            'bankUrl' => $this->streamLink('bank!', [
                'room' => $this->room,
            ]),
            'pickupUrl' => $this->streamLink('pickup!', [
                'room' => $this->room,
            ]),
            'rematchUrl' => $this->streamLink('rematch!', [
                'room' => $this->room,
            ]),
            'nudgeUrl' => $this->streamLink('nudge!', [
                'room' => $this->room,
            ]),
            'selectUrl' => $this->streamLink('select!', [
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
            'rollUrl' => $this->template->rollUrl,
            'bankUrl' => $this->template->bankUrl,
            'pickupUrl' => $this->template->pickupUrl,
            'rematchUrl' => $this->template->rematchUrl,
            'nudgeUrl' => $this->template->nudgeUrl,
            'selectUrl' => $this->template->selectUrl,
        ] = PerLocale::resolve($this->streamParams(), $this->translator->getLocale());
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

    /**
     * starts the turn on the previous bank: its points, its dice left
     */
    #[RateLimit(name: 'play')]
    #[Requires(methods: 'POST')]
    public function handlePickup(string $room): void
    {
        $this->move($room, new Move('pickup'));
    }

    /**
     * the dice I tick, shown live to the others (xfarkle-keep.ts); not stored: the roll or the bank sends the real keep
     */
    #[RateLimit(name: 'select')]
    #[Requires(methods: 'POST')]
    public function handleSelect(string $room): void
    {
        $this->room = $room;
        $view = $this->view($room, (string) $this->me->id);
        if ($view->myTurn) {
            $this->publishView($room, 'selected', '', [
                // only indices of the dice on the table: anything else in keep[] is dropped
                'selected' => array_values(array_intersect(array_keys($view->dice), (array) $this->keep())),
            ]);
        }

        $this->terminate();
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
}
