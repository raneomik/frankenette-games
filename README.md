# frankenette games

Real-time multiplayer mini games — **Rock · Paper · Scissors · Lizard · Spock** and **Tic-Tac-Toe** —
playable at <https://minigames.raneomik.fr>. Open a room, share the link, play: the lobby and the duels are
updated live as [Turbo Streams](https://turbo.hotwired.dev/handbook/streams) pushed through Mercure.

Built on [frankenette](https://github.com/raneomik/frankenette) (Nette in FrankenPHP worker mode, with the
Mercure hub built into FrankenPHP). This repository is about the games: a small engine and room system that
makes a new game a handful of files. See [Adding a game](#adding-a-game) — contributions welcome.

## What's inside

- **Game engine**: event-sourced moves (`decide()` / `apply()` / `view()`), simultaneous or turn-based games.
- **Rooms** shared by every game: presence, lobby, invitations, cleanup, Web Push when someone joins.
- **Stack** from frankenette: FrankenPHP worker mode, Mercure via [nette-mercure](https://github.com/raneomik/nette-mercure),
  SQLite in WAL mode with [dbmate](https://github.com/amacneil/dbmate) migrations, PWA, rate limiting.
- **Deployment**: a git tag builds the prod image, pushes it to GHCR and deploys it on a VPS
  behind caddy-docker-proxy, with Litestream backups. See [.docker/deploy/README.md](.docker/deploy/README.md).

## Getting started

Requires Docker with Compose (PHP 8.4+, Composer and Node only for the built-in server mode).

```bash
git clone https://github.com/raneomik/frankenette-games
cd frankenette-games
make build   # FrankenPHP in the background (dev: hot reload, Xdebug, debug mode)
make certs   # once, from WSL: trust the local Caddy CA in Windows (bin/certs -h for other targets)
```

Then open <https://localhost:8000> (ports by default) and pick a game:
open it in two browsers to play against yourself.

| Target | |
|---|---|
| `make up` / `start` / `down` / `restart` | FrankenPHP in the background / foreground / stop / restart |
| `make build` | (Re)build the image |
| `make php` | Same app on the PHP built-in server (`http://localhost:8000`) |
| `make migrate` / `migration name=…` / `rollback` | dbmate migrations|
| `make test` | Nette Tester suite (runs in the app container) |
| `make certs` | Move FrankenPHP tls certificates & load them in navigator (wsl) |
| `make monitor` | Grafana on `:3000` (admin/admin), Dozzle on `:8888` |

`make` lists every target; append `PROD=1` to disable debug mode, `PORT=448` to set the port to run on, `V=-v` to print the executed commands.

## Adding a game

Rooms (presence, lobby, invitation, cleanup) are shared by every game: `App\Model\Game\Room\RoomFacade`
and the abstract `App\Presentation\Game\GamePresenter`. A new game brings three things:

1. **An engine** implementing `App\Model\Game\Engine\GameEngine`: `decide()` turns a `Move` into events
   (or throws `IllegalMove` with a translation key), `apply()` folds an event into the state (pure),
   `view()` projects the state for one player. `GamePlay` replays the room's `game_events` and appends the new ones
   in an immediate transaction. Register it in `config/services.neon`.
2. **A presenter** in `app/Presentation/Game/<Name>/` extending `GamePresenter`: `engine()`, its signals
   (e.g. `handlePlay`) and, if needed, `streamParams()`; a `<Name>Template` class next to it is picked up by convention.
3. **Templates** next to the presenter: `@layout.latte`, `default.latte`, `game.latte` and `template/*.stream.latte`
   (`joined`, `left`, `played`, `waitingRooms`), plus a route in `App\Core\RouterFactory`.

`tests/Support/CounterEngine.php` is the smallest engine; `RockPaperScissorsEngine` a simultaneous one,
`TicTacToeEngine` a turn-based one (stable seats, matches via `matchNumber`, a computer opponent decided in `decide()`).
A presenter can override `arrived()` to react to a player entering the room. Translations: `game.*` for the shared
room strings, one domain per game (`rps.*`, `tictactoe.*`).

## License

MIT, see [LICENSE](LICENSE).
