<?php
// JSON API for StudySpace.  Usage: api.php?resource=rooms|session|reservations|availability
declare(strict_types=1);

require __DIR__ . '/../src/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    exit;
}

function fail(int $status, string $message): never
{
    respond($status, ['ok' => false, 'error' => $message]);
}

try {
    start_session();
    $pdo      = db();
    $method   = $_SERVER['REQUEST_METHOD'];
    $resource = $_GET['resource'] ?? '';
    $id       = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;

    update_no_shows($pdo);

    // Every write needs the CSRF token (sent by script.js in a header).
    if (in_array($method, ['POST', 'PATCH', 'DELETE'], true)) {
        if (!csrf_ok($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            fail(403, 'Invalid or missing security token. Please reload the page.');
        }
    }

    // JSON body for POST/PATCH.
    $body = [];
    if (in_array($method, ['POST', 'PATCH'], true)) {
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body)) {
            fail(400, 'Request body must be valid JSON.');
        }
    }

    switch ($resource) {
        case 'session':
            respond(200, ['ok' => true, 'data' => ['csrf' => $_SESSION['csrf']]]);

        case 'rooms':
            if ($method !== 'GET') fail(405, 'Method not allowed.');
            $today = now()->format('Y-m-d');
            $stmt = $pdo->prepare(
                "SELECT r.id, r.name, r.type, r.capacity, r.open_time, r.close_time, r.max_duration_mins, r.icon,
                        (SELECT COUNT(*) FROM reservations x
                          WHERE x.room_id = r.id AND x.date = ? AND x.status IN ('booked','checked-in')) AS booked_today
                 FROM rooms r ORDER BY r.id"
            );
            $stmt->execute([$today]);
            respond(200, ['ok' => true, 'data' => $stmt->fetchAll()]);

        case 'availability':   // busy time ranges for one room on one date (no names)
            if ($method !== 'GET') fail(405, 'Method not allowed.');
            $roomId = filter_var($_GET['room_id'] ?? '', FILTER_VALIDATE_INT);
            $date   = (string) ($_GET['date'] ?? '');
            if ($roomId === false || !valid_date($date)) fail(422, 'A valid room and date are required.');
            $stmt = $pdo->prepare(
                "SELECT start_time, end_time FROM reservations
                 WHERE room_id = ? AND date = ? AND status IN ('booked','checked-in') ORDER BY start_time"
            );
            $stmt->execute([$roomId, $date]);
            respond(200, ['ok' => true, 'data' => $stmt->fetchAll()]);

        case 'reservations':
            // READ: only the visitor's own reservations.
            if ($method === 'GET') {
                $stmt = $pdo->prepare(
                    'SELECT id, room_id, student_name, date, start_time, end_time, attendees, status
                     FROM reservations WHERE owner_token = ? ORDER BY date, start_time'
                );
                $stmt->execute([owner()]);
                respond(200, ['ok' => true, 'data' => $stmt->fetchAll()]);
            }

            // CREATE
            if ($method === 'POST') {
                $error = validate_booking($pdo, $body);
                if ($error) fail($error[0], $error[1]);
                $stmt = $pdo->prepare(
                    "INSERT INTO reservations (room_id, owner_token, student_name, date, start_time, end_time, attendees)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    $body['room_id'], owner(), trim($body['student_name']),
                    $body['date'], $body['start_time'], $body['end_time'], $body['attendees'],
                ]);
                respond(201, ['ok' => true, 'data' => ['id' => (int) $pdo->lastInsertId()]]);
            }

            // UPDATE / DELETE need an id and an owned reservation.
            if ($method === 'PATCH' || $method === 'DELETE') {
                if (!$id) fail(422, 'A valid reservation id is required.');
                $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = ?');
                $stmt->execute([$id]);
                $res = $stmt->fetch();
                if (!$res) fail(404, 'Reservation not found.');
                if (!hash_equals($res['owner_token'], owner())) fail(403, 'You can only change your own reservations.');

                if ($method === 'DELETE') {
                    if (!in_array($res['status'], ['cancelled', 'no-show'], true)) {
                        fail(409, 'Cancel the reservation before removing it.');
                    }
                    $pdo->prepare('DELETE FROM reservations WHERE id = ?')->execute([$id]);
                    respond(200, ['ok' => true, 'data' => ['id' => $id]]);
                }

                // PATCH: action = check_in | cancel
                if ($res['status'] === 'no-show') fail(409, 'The check-in grace period has passed. This reservation is now a no-show.');
                if ($res['status'] !== 'booked') fail(409, 'Only booked reservations can be changed.');
                $action = $body['action'] ?? '';
                if ($action === 'cancel') {
                    $new = 'cancelled';
                } elseif ($action === 'check_in') {
                    $minsFromStart = (now()->getTimestamp() - (new DateTimeImmutable("{$res['date']} {$res['start_time']}"))->getTimestamp()) / 60;
                    if ($minsFromStart < -CHECK_IN_EARLY_MINS) {
                        fail(409, 'Check-in opens ' . CHECK_IN_EARLY_MINS . ' minutes before your booking starts.');
                    }
                    $new = 'checked-in';   // late ones were already turned into no-shows above
                } else {
                    fail(422, 'Action must be "check_in" or "cancel".');
                }
                $pdo->prepare('UPDATE reservations SET status = ? WHERE id = ?')->execute([$new, $id]);
                respond(200, ['ok' => true, 'data' => ['id' => $id, 'status' => $new]]);
            }
            fail(405, 'Method not allowed.');

        default:
            fail(404, 'Unknown resource.');
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
    fail(500, 'Something went wrong on the server. Please try again.');
}
