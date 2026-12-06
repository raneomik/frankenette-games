-- migrate:up
-- additive: the previous release still reads game_records during the switch; dropped in the next release
CREATE TABLE IF NOT EXISTS rooms (id TEXT PRIMARY KEY, game TEXT NOT NULL, createdAt INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS game_events (id INTEGER PRIMARY KEY, room TEXT NOT NULL, matchNumber INTEGER NOT NULL DEFAULT 1, userId TEXT, type TEXT NOT NULL, payload TEXT NOT NULL DEFAULT '{}', createdAt INTEGER NOT NULL);
CREATE INDEX IF NOT EXISTS game_events_room ON game_events (room, id);
-- rooms in progress (with a presence) are all rock-paper-scissors rooms
INSERT OR IGNORE INTO rooms (id, game, createdAt) SELECT room, 'rps', MIN(joinedAt) FROM room_players GROUP BY room;
-- createdAt: Nette stores a DateTime as a unix timestamp in SQLite, older rows may hold a date string
INSERT INTO game_events (room, matchNumber, userId, type, payload, createdAt)
    SELECT room, 1, userId, 'handChosen', json_object('hand', move, 'round', round),
        CASE WHEN typeof(createdAt) = 'integer' THEN createdAt ELSE COALESCE(unixepoch(createdAt), unixepoch()) END
    FROM game_records ORDER BY id;

-- migrate:down
DROP TABLE game_events;
DROP TABLE rooms;
