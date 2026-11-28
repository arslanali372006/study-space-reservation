<?php
// Shared helpers: database, session/CSRF, validation and reservation rules.
declare(strict_types=1);

date_default_timezone_set('Asia/Karachi');

const CHECK_IN_GRACE_MINS = 15;   // minutes after start before a booking becomes a no-show
const CHECK_IN_EARLY_MINS = 5;    // check-in opens this many minutes before the start

/** Current time. APP_NOW (e.g. "2026-12-01 10:00") exists only so the tests can fake the clock. */
function now(): DateTimeImmutable
{
    $fake = getenv('APP_NOW');
    return new DateTimeImmutable($fake ?: 'now');
}

/* ---------- Database ---------- */

function db_path(): string
{
    return getenv('DB_PATH') ?: __DIR__ . '/../data/studyspace.sqlite';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $pdo = new PDO('sqlite:' . db_path(), null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
    seed_if_empty($pdo);
    return $pdo;
}

/** Six rooms + six sample reservations (same records as Assignment 1). */
function seed_if_empty(PDO $pdo): void
{
    if ((int) $pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn() > 0) {
        return;
    }

    $rooms = [
        ['Focus Pod 01',       'Individual', 1, '08:00', '22:00', 180, '◉'],
        ['Reading Room',       'Quiet',      2, '08:00', '21:00', 240, '▤'],
        ['Collaboration Hub',  'Group',      6, '09:00', '22:00', 180, '▥'],
        ['Discussion Room A',  'Group',      4, '08:00', '20:00', 120, '▦'],
        ['Silent Study 02',    'Quiet',      1, '07:00', '23:00', 240, '◫'],
        ['Project Room',       'Group',      8, '09:00', '21:00', 180, '⌂'],
    ];
    $insertRoom = $pdo->prepare(
        'INSERT INTO rooms (name, type, capacity, open_time, close_time, max_duration_mins, icon)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rooms as $room) {
        $insertRoom->execute($room);
    }

    $day = fn(int $offset) => now()->modify("+$offset day")->format('Y-m-d');
    $samples = [
        [1, 'Ayesha Khan', $day(0), '09:00', '10:00', 1, 'booked'],
        [2, 'Ali Raza',    $day(0), '11:00', '12:30', 2, 'booked'],
        [3, 'Sara Ahmed',  $day(1), '10:00', '12:00', 5, 'booked'],
        [4, 'Usman Tariq', $day(1), '13:00', '14:00', 3, 'booked'],
        [5, 'Hira Noor',   $day(2), '15:00', '16:00', 1, 'checked-in'],
        [6, 'Hamza Malik', $day(2), '17:00', '19:00', 6, 'cancelled'],
    ];
    $insertRes = $pdo->prepare(
        'INSERT INTO reservations (room_id, owner_token, student_name, date, start_time, end_time, attendees, status)
         VALUES (?, "demo", ?, ?, ?, ?, ?, ?)'
    );
    foreach ($samples as [$roomId, $name, $date, $start, $end, $people, $status]) {
        $insertRes->execute([$roomId, $name, $date, $start, $end, $people, $status]);
    }
}

/* ---------- Session ownership + CSRF ---------- */

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
    session_start();
    if (empty($_SESSION['owner'])) {
        $_SESSION['owner'] = bin2hex(random_bytes(16));
        $_SESSION['csrf']  = bin2hex(random_bytes(16));
    }
}

function owner(): string
{
    return $_SESSION['owner'];
}

function csrf_ok(?string $sent): bool
{
    return is_string($sent) && $sent !== '' && hash_equals($_SESSION['csrf'], $sent);
}

/* ---------- Rules ---------- */

function to_minutes(string $time): int
{
    [$h, $m] = array_map('intval', explode(':', $time));
    return $h * 60 + $m;
}

function valid_date(string $date): bool
{
    return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
        && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
}

function valid_time(string $time): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time);
}

/** Marks overdue "booked" reservations as no-shows. Runs before every read/update. */
function update_no_shows(PDO $pdo): void
{
    $cutoff = now()->modify('-' . CHECK_IN_GRACE_MINS . ' minutes')->format('Y-m-d H:i');
    $pdo->prepare(
        "UPDATE reservations SET status = 'no-show'
         WHERE status = 'booked' AND (date || ' ' || start_time) < ?"
    )->execute([$cutoff]);
}

/**
 * Validates a booking. Returns [status, message] on failure, or null when valid.
 * 422 = invalid input, 404 = unknown room, 409 = conflict with another booking.
 */
function validate_booking(PDO $pdo, array $in): ?array
{
    $name = trim((string) ($in['student_name'] ?? ''));
    if ($name === '') {
        return [422, 'Please enter your name.'];
    }
    if (mb_strlen($name) < 2 || mb_strlen($name) > 60 || !preg_match("/^[\p{L}][\p{L} .'\-]*$/u", $name)) {
        return [422, 'Name must be 2-60 characters and use letters, spaces, dots, apostrophes or hyphens only.'];
    }

    $roomId = $in['room_id'] ?? null;
    if (!is_int($roomId)) {
        return [422, 'Please select a valid study space.'];
    }
    $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ?');
    $stmt->execute([$roomId]);
    $room = $stmt->fetch();
    if (!$room) {
        return [404, 'That study space does not exist.'];
    }

    $date  = (string) ($in['date'] ?? '');
    $start = (string) ($in['start_time'] ?? '');
    $end   = (string) ($in['end_time'] ?? '');
    if (!valid_date($date) || !valid_time($start) || !valid_time($end)) {
        return [422, 'Please enter a valid date and start/end times.'];
    }
    if (to_minutes($end) <= to_minutes($start)) {
        return [422, 'End time must be later than start time.'];
    }
    if (new DateTimeImmutable("$date $start") < now()) {
        return [422, 'You cannot make a reservation in the past.'];
    }
    if (to_minutes($start) < to_minutes($room['open_time']) || to_minutes($end) > to_minutes($room['close_time'])) {
        return [422, "This room is open from {$room['open_time']} to {$room['close_time']}."];
    }
    if (to_minutes($end) - to_minutes($start) > $room['max_duration_mins']) {
        return [422, 'The maximum booking for this room is ' . ($room['max_duration_mins'] / 60) . ' hours.'];
    }

    $people = $in['attendees'] ?? null;
    if (!is_int($people) || $people < 1 || $people > $room['capacity']) {
        return [422, "This room can accommodate 1 to {$room['capacity']} people."];
    }

    // Overlap: new start < old end AND new end > old start (active bookings only).
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM reservations
         WHERE room_id = ? AND date = ? AND status IN ('booked', 'checked-in')
           AND ? < end_time AND ? > start_time"
    );
    $stmt->execute([$roomId, $date, $start, $end]);
    if ((int) $stmt->fetchColumn() > 0) {
        return [409, 'This room is already booked during that time. Please choose another time.'];
    }
    return null;
}
