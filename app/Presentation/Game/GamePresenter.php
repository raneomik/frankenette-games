<?php

declare(strict_types=1);

namespace App\Presentation\Game;

use App\Model\Game\Engine\GameEngine;
use App\Model\Game\Engine\GamePlay;
use App\Model\Game\Engine\State;
use App\Model\Game\Room\RoomFacade;
use App\Model\Game\Room\Value\Player;
use App\Model\Game\Room\Value\WaitingRoom;
use App\Model\Service\Messenger;
use App\Model\Service\Randomiser;
use App\Presentation\Accessory\Localized;
use Nette;
use Nette\Application\Attributes\Requires;
use Nette\DI\Attributes\Inject;
use Nette\Security\SimpleIdentity;
use Raneomik\NettePWA\Push\Notification;
use Raneomik\NettePWA\Push\PushSender;
use Raneomik\NetteRateLimiter\RateLimiter;
use Raneomik\NetteRealtimeContracts\Locale\PerLocale;
use Tracy\Debugger;

/**
 * room lifecycle shared by every game (lobby, invitation, arrival, departure); each game adds its engine and its signals
 * @template TState of State
 * @template TView of object
 * @property GameTemplate $template
 */
abstract class GamePresenter extends Nette\Application\UI\Presenter
{
    use Localized;

    #[Inject]
    public GamePlay $gamePlay;

    #[Inject]
    public RoomFacade $rooms;

    #[Inject]
    public Randomiser $randomiser;

    #[Inject]
    public Messenger $messenger;

    #[Inject]
    public PushSender $push;

    #[Inject]
    public RateLimiter $rateLimiter;

    /**
     * new room ids handed out by the lobby to this visitor, kept in the session ("<game>.newRooms"): only those can
     * create a room, any other unknown id is refused (no made-up rooms, no rooms resurrected from an old link)
     */
    private const string NewRoomsSection = '.newRooms';

    /**
     * rooms a visitor may have pending at once (lobby open in several tabs), the oldest are dropped
     */
    private const int NewRoomsKept = 5;

    /**
     * an issued id stays valid that long: its creator can come back to it while it is empty
     */
    private const string NewRoomTtl = '1 hour';

    /**
     * same shape as the router mask and the room topics (room/<id>): the generic route
     * (/game.rock-paper-scissors/game?room=…) and signal parameters bypass the router mask
     */
    private const string RoomId = '~^[A-Za-z0-9-]{1,64}$~D';

    protected function startup(): void
    {
        parent::startup();

        $room = $this->getParameter('room');
        if (null !== $room && (! \is_string($room) || 1 !== preg_match(self::RoomId, $room))) {
            $this->error('Unknown room');
        }

        if (! $this->getUser()->isLoggedIn()) {
            $this->getUser()->login(new SimpleIdentity(
                $this->randomiser->id(),
                ['player'],
                [
                    'username' => $this->randomiser->username(),
                ],
            ));
        }

        if (0 < $this->rooms->cleanRooms()) { // abandoned rooms (beacon lost) leave the lobby list too
            $this->refreshWaitingRoomList();
        }

        $this->me = $this->getUser();
    }

    protected string $room;

    protected Nette\Security\User $me;

    /**
     * @return GameEngine<TState, TView>
     */
    abstract protected function engine(): GameEngine;

    /**
     * lobby topic (room/<id>)
     */
    protected function lobbyId(): string
    {
        return 'lobby-' . $this->engine()->key();
    }

    /**
     * game-specific parameters added to the joined/played streams
     * @return array<string, mixed>
     */
    protected function streamParams(): array
    {
        return [];
    }

    /**
     * a link in the locale it is delivered in: a stream is rendered once per locale (nette-mercure resolves it),
     * so the opponent's buttons keep their language instead of taking the sender's (the persistent $locale).
     * The page itself resolves it in its own locale (PerLocale::resolve())
     * @param array<string, mixed> $args
     */
    protected function streamLink(string $destination, array $args): PerLocale
    {
        return new PerLocale(fn (string $locale): string => $this->link($destination, [
            'locale' => $locale,
        ] + $args));
    }

    /**
     * a player entered the room (not a reload), before the others are told: e.g. a new match starts
     */
    protected function arrived(string $room, string $playerId): void
    {
    }

    /**
     * joined/left streams: one view, $viewerId's, for the whole room (two players);
     * a game with spectators overrides it to publish each presence its own view
     * @param array<string, mixed> $params
     */
    protected function publishView(string $room, string $stream, string $viewerId, array $params): void
    {
        $this->messenger->toOthers($room, (string) $this->me->id, $this->streamTemplate($stream), $params + [
            'state' => $this->view($room, $viewerId),
        ] + $this->streamParams());
    }

    /**
     * <name>.stream.latte in the template/ directory next to the concrete presenter
     */
    protected function streamTemplate(string $name): string
    {
        return \dirname((string) new \ReflectionClass($this)->getFileName()) . "/template/{$name}.stream.latte";
    }

    /**
     * @return TView
     */
    protected function view(string $room, string $viewerId): object
    {
        return $this->engine()->view($this->gamePlay->state($this->engine(), $room), $viewerId);
    }

    public function actionDefault(?string $room = null): void
    {
        $this->refreshWaitingRoomList();

        $this->room = $room ?? $this->lobbyId();
        $this->template->newRoom = $this->issueNewRoom();
    }

    public function renderDefault(): void
    {
        $this->template->initData();
        $this->template->room = $this->room;

        // rendered before the leave beacon of the game page just left: never list my own room(s)
        $this->template->rooms = array_values(array_filter(
            $this->template->rooms,
            fn(WaitingRoom $waitingRoom): bool => $waitingRoom->userId !== (string) $this->me->id,
        ));
    }

    /**
     * shared links (invite, push) carry no language: each visitor lands in their own
     */
    public function actionJoin(string $room): void
    {
        $this->redirect('game', [
            'room' => $room,
            'locale' => $this->preferredLocale(),
        ]);
    }

    public function actionGame(string $room): void
    {
        if (null !== $this->getSignal()) { // signals (play! via ajax or not, leave! via beacon) come through here too: only opening the page counts as an arrival
            // a move only from a player of this game's room: not from outside (rooms are listed in the lobby),
            // not into another game's log; leave! stays open, the presence may already be gone (cleanRooms)
            if (! $this->isSignalReceiver($this, 'leave')
                && ! $this->rooms->isPresent($room, $this->engine()->key(), (string) $this->me->id)
            ) {
                $this->flashMessage($this->translate('game.roomGone'), 'warning');
                $this->redirect('default', [
                    'room' => null,
                ]);
            }

            return;
        }

        if (! $this->rooms->exists($room, $this->engine()->key())) {
            $this->rateLimiter->enforce('new-room'); // before anything is written

            if (! $this->mayCreate($room)) {
                $this->flashMessage($this->translate('game.roomGone'), 'warning');
                $this->redirect('default', [
                    'room' => null,
                ]);
            }
        }

        $this->room = $room;
        $myId = (string) $this->me->id;
        $this->template->pageId = $this->randomiser->id();

        // an invite link pasted in a chat app is fetched by its preview bot: it gets the page (Open Graph tags)
        // without joining, or it would take the seat and never leave (no JS, no leave! beacon)
        if ($this->isLinkPreview()) {
            return;
        }

        $arrived = $this->rooms->join($room, $this->engine()->key(), $myId, $this->username(), $this->template->pageId);
        if (! $arrived) { // reload: already in the room, nothing new for the opponent
            return;
        }

        $this->arrived($room, $myId);

        $others = array_filter($this->rooms->players($room), static fn (Player $player): bool => $player->userId !== $myId);
        if ([] !== $others) {
            // as seen by the last one in before me (one stream to everyone for the turn-based games)
            $this->publishView($room, 'joined', end($others)->userId, [
                'player' => $this->username(),
            ]);
        }

        // the waiting players may have closed the tab: Mercure would not reach them
        foreach ($others as $player) {
            $this->notifyJoined($player->userId, $room);
        }

        $this->refreshWaitingRoomList();
    }

    public function renderGame(): void
    {
        $this->template->initData();
        $this->template->room = $this->room;
    }

    /**
     * called by sendBeacon when the page closes: leave the room and the opponent goes back to waiting
     */
    public function handleLeave(string $room, string $page): void
    {
        $this->room = $room;
        $myId = (string) $this->me->id;

        if ($this->rooms->leave($room, $myId, $page)) {
            $this->publishView($room, 'left', $this->rooms->opponent($room, $myId)->userId ?? '', [
                // as seen by the one who stays
                'player' => $this->username(),
            ]);
        }

        $this->refreshWaitingRoomList();

        $this->terminate();
    }

    #[Requires(methods: 'POST')]
    public function handleCleanAll(): void
    {
        Debugger::$productionMode && $this->error();

        $this->rooms->cleanRooms(-1);
        $this->refreshWaitingRoomList();

        $this->redirect('this');
    }

    /**
     * push to a player already in the room; never throws: a push failure must not break the arrival in the room
     */
    private function notifyJoined(string $playerId, string $room): void
    {
        try {
            $failures = $this->push->send(
                "player/{$playerId}",
                new PerLocale(fn (string $locale): Notification => new Notification(
                    $this->translate(
                        'game.playerJoined',
                        [
                            'username' => $this->username(),
                        ],
                        locale: $locale,
                    ),
                    $this->translate(
                        'game.notification',
                        locale: $locale,
                    ),
                    $this->link('//join', [
                        'room' => $room,
                        'locale' => null,
                    ]),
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
     * shortcut: by User-Agent, the bots that fetch shared links (chat apps, social networks, search engines);
     * a bot that hides behind a browser User-Agent still joins, and is cleaned up with the stale presences
     */
    private function isLinkPreview(): bool
    {
        return 1 === preg_match(
            '~bot\b|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|slack|discord|telegram|skype|embedly|iframely|vkshare|pinterest|linkedin|mastodon|bluesky|headless~i',
            (string) $this->getHttpRequest()->getHeader('User-Agent'),
        );
    }

    private function issueNewRoom(): string
    {
        $room = $this->randomiser->id();
        $section = $this->getSession($this->engine()->key() . self::NewRoomsSection);

        /** @var array<string, int> $rooms id => expiry */
        $rooms = array_filter((array) $section->get('rooms'), static fn (mixed $expiry): bool => \is_int($expiry) && time() < $expiry);
        $rooms[$room] = new \DateTimeImmutable('+' . self::NewRoomTtl)->getTimestamp();

        $section->set('rooms', \array_slice($rooms, -self::NewRoomsKept, preserve_keys: true));

        return $room;
    }

    /**
     * the id was issued to this visitor by the lobby and has not expired; not consumed on use:
     * the creator who left their room empty can still reopen it until it expires
     */
    private function mayCreate(string $room): bool
    {
        $expiry = ((array) $this->getSession($this->engine()->key() . self::NewRoomsSection)->get('rooms'))[$room] ?? null;

        return \is_int($expiry) && time() < $expiry;
    }

    protected function username(): string
    {
        $identity = $this->me->getIdentity();
        \assert($identity instanceof SimpleIdentity); // startup() logs every visitor in

        return (string) $identity->username;
    }

    private function refreshWaitingRoomList(): void
    {
        $this->template->rooms = $this->rooms->waitingRooms($this->engine()->key(), $this->engine()->seats()->max);

        $this->messenger->toAll($this->lobbyId(), $this->streamTemplate('waitingRooms'), [
            'rooms' => $this->template->rooms,
        ]);
    }
}
