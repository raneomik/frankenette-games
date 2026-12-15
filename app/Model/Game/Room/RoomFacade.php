<?php

declare(strict_types=1);

namespace App\Model\Game\Room;

use App\Model\Game\Room\Value\Player;
use App\Model\Game\Room\Value\WaitingRoom;
use Nette;
use Nette\Database\Table\ActiveRow;

/**
 * room lifecycle shared by every game: presence, existence, lobby, cleanup
 */
final readonly class RoomFacade
{
    public function __construct(
        private Nette\Database\Explorer $database,
    ) {
    }

    /**
     * presence: (re)enters the room; the latest arrival becomes the opponent of the others
     * $pageId = the page that brought the player in (null = plain joinedAt refresh, the page stays the same)
     * @return bool the player was not already in the room (false on page reload)
     */
    public function join(
        string $room,
        string $game,
        string $userId,
        string $username,
        ?string $pageId = null
    ): bool {
        $present = 0 < $this->database
            ->table('room_players')
            ->where('room', $room)
            ->where('userId', $userId)
            ->count();

        $this->database->query('INSERT OR IGNORE INTO rooms (id, game, createdAt) VALUES (?, ?, ?)', $room, $game, time());
        $this->database->query(
            <<<'SQL'
            INSERT INTO room_players (room, userId, username, joinedAt, pageId)
            VALUES (?, ?, ?, ?, ?)
            ON CONFLICT (room, userId)
            DO UPDATE SET
                username = excluded.username,
                joinedAt = excluded.joinedAt,
                pageId = COALESCE(excluded.pageId, room_players.pageId)
            SQL,
            $room,
            $userId,
            $username,
            time(),
            $pageId,
        );

        return false === $present;
    }

    /**
     * leaving from page $pageId; no effect if a more recent page brought the player back in
     * (on reload, the browser loads the new page before sending the old one's beacon)
     * @return bool the player actually left
     */
    public function leave(string $room, string $userId, string $pageId): bool
    {
        return 0 < $this->database->table('room_players')
            ->where('room', $room)->where('userId', $userId)->where('pageId', $pageId)
            ->delete();
    }

    /**
     * a room exists while someone is in it (room_players): once the last presence is gone
     * (leave beacon, cleanRooms), its link no longer opens it; the move history stays
     * a room belongs to the game it was created for: another game's link does not open it
     */
    public function exists(string $room, string $game): bool
    {
        return 0 < $this->database
            ->table('room_players')
            ->where('room', $room)
            ->where('room IN (SELECT id FROM rooms WHERE game = ?)', $game)
            ->count();
    }

    /**
     * the player is in this room, and the room belongs to $game
     */
    public function isPresent(string $room, string $game, string $userId): bool
    {
        return 0 < $this->database
            ->table('room_players')
            ->where('room', $room)
            ->where('userId', $userId)
            ->where('room IN (SELECT id FROM rooms WHERE game = ?)', $game)
            ->count();
    }

    /**
     * @return list<Player> in arrival order: rowid, kept by the upsert of a reload or a move (joinedAt is refreshed by both)
     */
    public function players(string $room): array
    {
        return array_values(array_map(
            $this->player(...),
            $this->database
                ->table('room_players')
                ->where('room', $room)
                ->order('rowid ASC')
                ->fetchAll(),
        ));
    }

    /**
     * shortcut: opponent = last other player who entered the room; a departure is not detected and 3+ players are not handled — switch to the Mercure subscriptions API for that
     * same order as players() (rowid), which the engines read: joinedAt is refreshed by every move, it would make the last mover the opponent
     */
    public function opponent(string $room, string $userId): ?Player
    {
        $row = $this->database
            ->table('room_players')
            ->where('room', $room)
            ->where('userId != ?', $userId)
            ->order('rowid DESC')
            ->limit(1)
            ->fetch();

        return $row instanceof ActiveRow ? $this->player($row) : null;
    }

    /**
     * rooms of $game with a free seat, listing who is in (usernames joined by ", ");
     * shortcut: userId is MIN(userId), the lobby's "not my own room" filter misses my room when I am not that one — fine for 2 seats
     * @return list<WaitingRoom>
     */
    public function waitingRooms(string $game, int $maxSeats): array
    {
        return $this->database
            ->table('room_players')
            ->select("room, GROUP_CONCAT(username, ', ') AS username, MIN(userId) AS userId")
            ->where('room IN (SELECT id FROM rooms WHERE game = ?)', $game)
            ->group('room')
            ->having('COUNT(DISTINCT userId) < ?', $maxSeats)
            ->order('MIN(joinedAt)')
            ->fetchAll()
                |> array_values(...)
                |> (fn(array $rows): array => array_map(
                    fn(ActiveRow $row): WaitingRoom => new WaitingRoom($row['room'], $row['username'], $row['userId']),
                    $rows,
                ));
    }

    /**
     * Removes stale presences: otherwise a player who left stays "waiting" forever,
     * then the empty rooms older than $ttl. The move history (game_events) is kept.
     * shortcut: "stale" = entered more than $ttl seconds ago (joinedAt is refreshed on page open and on each move: a player watching without playing for $ttl seconds is removed); replace with real disconnection via Mercure
     * @return int number of presences removed
     */
    public function cleanRooms(int $ttl = 3600): int
    {
        $removed = $this->database
            ->table('room_players')
            ->where('joinedAt < ?', time() - $ttl)
            ->delete();

        $this->database
            ->table('rooms')
            ->where('createdAt < ?', time() - $ttl)
            ->where('id NOT IN (SELECT room FROM room_players)')
            ->delete();

        return $removed;
    }

    private function player(ActiveRow $row): Player
    {
        return new Player($row->userId, $row->username, $row->joinedAt);
    }
}
