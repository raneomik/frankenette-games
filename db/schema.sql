CREATE TABLE game_records (id INTEGER PRIMARY KEY, room TEXT NOT NULL, userId TEXT NOT NULL, username TEXT NOT NULL DEFAULT '', move TEXT NOT NULL, round INTEGER NOT NULL, createdAt INTEGER NOT NULL);
CREATE TABLE room_players (room TEXT NOT NULL, userId TEXT NOT NULL, username TEXT NOT NULL, joinedAt INTEGER NOT NULL, pageId TEXT, PRIMARY KEY (room, userId));
CREATE TABLE IF NOT EXISTS "schema_migrations" (version varchar(128) primary key);
CREATE TABLE push_subscriptions (endpoint TEXT NOT NULL, topic TEXT NOT NULL, p256dh TEXT NOT NULL, auth TEXT NOT NULL, createdAt INTEGER NOT NULL, locale varchar(64) NOT NULL DEFAULT 'en', PRIMARY KEY (endpoint, topic));
CREATE INDEX push_subscriptions_topic ON push_subscriptions (topic);
CREATE TABLE rooms (id TEXT PRIMARY KEY, game TEXT NOT NULL, createdAt INTEGER NOT NULL);
CREATE TABLE game_events (id INTEGER PRIMARY KEY, room TEXT NOT NULL, matchNumber INTEGER NOT NULL DEFAULT 1, userId TEXT, type TEXT NOT NULL, payload TEXT NOT NULL DEFAULT '{}', createdAt INTEGER NOT NULL);
CREATE INDEX game_events_room ON game_events (room, id);
-- Dbmate schema migrations
INSERT INTO "schema_migrations" (version) VALUES
  ('20261105000000'),
  ('20261108000000'),
  ('20261111180204'),
  ('20261201000000');
