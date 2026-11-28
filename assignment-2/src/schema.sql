-- StudySpace schema (SQLite)

CREATE TABLE IF NOT EXISTS rooms (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    name              TEXT    NOT NULL UNIQUE,
    type              TEXT    NOT NULL CHECK (type IN ('Individual', 'Group', 'Quiet')),
    capacity          INTEGER NOT NULL CHECK (capacity >= 1),
    open_time         TEXT    NOT NULL,   -- "HH:MM"
    close_time        TEXT    NOT NULL,   -- "HH:MM"
    max_duration_mins INTEGER NOT NULL CHECK (max_duration_mins > 0),
    icon              TEXT    NOT NULL DEFAULT '◉',
    CHECK (close_time > open_time)
);

CREATE TABLE IF NOT EXISTS reservations (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    room_id      INTEGER NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
    owner_token  TEXT    NOT NULL,        -- random id stored in the visitor's PHP session
    student_name TEXT    NOT NULL,
    date         TEXT    NOT NULL,        -- "YYYY-MM-DD"
    start_time   TEXT    NOT NULL,        -- "HH:MM"
    end_time     TEXT    NOT NULL,        -- "HH:MM"
    attendees    INTEGER NOT NULL CHECK (attendees >= 1),
    status       TEXT    NOT NULL DEFAULT 'booked'
                 CHECK (status IN ('booked', 'checked-in', 'cancelled', 'no-show')),
    created_at   TEXT    NOT NULL DEFAULT (datetime('now')),
    CHECK (end_time > start_time)
);

CREATE INDEX IF NOT EXISTS idx_res_room_date ON reservations (room_id, date);
CREATE INDEX IF NOT EXISTS idx_res_owner     ON reservations (owner_token);
