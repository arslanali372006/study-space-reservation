<?php
// Simple end-to-end tests. Run from the assignment-2 folder:  php tests/run_tests.php
// It starts PHP's built-in server with a throw-away database and a fixed clock
// (APP_NOW = 2026-12-01 10:00), then calls the real JSON API over HTTP.
declare(strict_types=1);

$root = dirname(__DIR__);
$port = 8765;
$db   = sys_get_temp_dir() . '/studyspace-test-' . getmypid() . '.sqlite';
@unlink($db);

$cmd = sprintf('DB_PATH=%s APP_NOW="2026-12-01 10:00:00" php -S 127.0.0.1:%d -t %s/public > /dev/null 2>&1 & echo $!',
    escapeshellarg($db), $port, escapeshellarg($root));
$pid = (int) trim((string) shell_exec($cmd));
register_shutdown_function(function () use ($pid, $db) {
    shell_exec("kill $pid 2>/dev/null");
    @unlink($db);
});
usleep(700000);

/** One "browser": its own cookie jar, so each user has a separate session. */
class Client
{
    public string $csrf = '';
    private string $jar;
    public function __construct(private int $port)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'jar');
        $this->csrf = $this->call('GET', 'session')[1]['data']['csrf'];
    }
    public function call(string $method, string $resource, array $params = [], ?array $body = null, bool $csrf = true): array
    {
        $url = "http://127.0.0.1:{$this->port}/api.php?" . http_build_query(['resource' => $resource] + $params);
        $ch = curl_init($url);
        $headers = ['Content-Type: application/json'];
        if ($csrf && $method !== 'GET') $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_COOKIEJAR      => $this->jar,
            CURLOPT_COOKIEFILE     => $this->jar,
            CURLOPT_POSTFIELDS     => $body !== null ? json_encode($body) : null,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        return [$status, json_decode((string) $raw, true) ?? []];
    }
}

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($ok ? '' : "   -> $detail") . PHP_EOL;
}

$alice = new Client($port);
$bob   = new Client($port);
$valid = ['student_name' => 'Alice Khan', 'room_id' => 3, 'date' => '2026-12-05',
          'start_time' => '10:00', 'end_time' => '11:00', 'attendees' => 4];

echo "StudySpace API tests\n";

// 1. Read
[$s, $r] = $alice->call('GET', 'rooms');
check('GET rooms returns the 6 seeded rooms', $s === 200 && count($r['data']) === 6, "status $s");

// 2. CSRF protection
[$s] = $alice->call('POST', 'reservations', [], $valid, csrf: false);
check('POST without a CSRF token is rejected (403)', $s === 403, "status $s");

// 3. Invalid / missing input
[$s] = $alice->call('POST', 'reservations', [], ['student_name' => ''] + $valid);
check('Empty name is rejected (422)', $s === 422, "status $s");
[$s] = $alice->call('POST', 'reservations', [], ['student_name' => '<script>alert(1)</script>'] + $valid);
check('Name with HTML/script characters is rejected (422)', $s === 422, "status $s");
[$s] = $alice->call('POST', 'reservations', [], ['end_time' => '09:00'] + $valid);
check('End time before start time is rejected (422)', $s === 422, "status $s");
[$s] = $alice->call('POST', 'reservations', [], ['attendees' => 9] + $valid);
check('More people than room capacity is rejected (422)', $s === 422, "status $s");
[$s] = $alice->call('POST', 'reservations', [], ['start_time' => '07:00', 'end_time' => '08:00'] + $valid);
check('Booking outside opening hours is rejected (422)', $s === 422, "status $s");
[$s] = $alice->call('POST', 'reservations', [], ['date' => '2026-11-20'] + $valid);
check('Booking in the past is rejected (422)', $s === 422, "status $s");
[$s] = $alice->call('POST', 'reservations', [], ['room_id' => "1 OR 1=1"] + $valid);
check('SQL-injection style room id is rejected (422)', $s === 422, "status $s");

// 4. Create + conflict
[$s, $r] = $alice->call('POST', 'reservations', [], $valid);
$id = $r['data']['id'] ?? 0;
check('Valid booking is created (201)', $s === 201 && $id > 0, "status $s");
[$s] = $bob->call('POST', 'reservations', [], ['student_name' => 'Bob Ali', 'start_time' => '10:30', 'end_time' => '11:30'] + $valid);
check('Overlapping booking by another user is rejected (409)', $s === 409, "status $s");

// 5. Ownership
[$s, $r] = $bob->call('GET', 'reservations');
check("Bob cannot see Alice's reservations", $s === 200 && count($r['data']) === 0, "status $s");
[$s] = $bob->call('PATCH', 'reservations', ['id' => $id], ['action' => 'cancel']);
check("Bob cannot cancel Alice's reservation (403)", $s === 403, "status $s");
[$s] = $bob->call('DELETE', 'reservations', ['id' => $id]);
check("Bob cannot delete Alice's reservation (403)", $s === 403, "status $s");

// 6. Update
[$s] = $alice->call('PATCH', 'reservations', ['id' => $id], ['action' => 'check_in']);
check('Check-in before the window opens is rejected (409)', $s === 409, "status $s");
[$s, $r] = $alice->call('PATCH', 'reservations', ['id' => $id], ['action' => 'cancel']);
check('Alice can cancel her own reservation (200, status cancelled)', $s === 200 && ($r['data']['status'] ?? '') === 'cancelled', "status $s");
[$s] = $bob->call('POST', 'reservations', [], ['student_name' => 'Bob Ali'] + $valid);
check('A cancelled slot can be booked again (201)', $s === 201, "status $s");

// Check-in on time (the fake clock is 10:00, so a 10:00 booking is inside the window)
[$s, $r] = $alice->call('POST', 'reservations', [], ['room_id' => 4, 'date' => '2026-12-01', 'start_time' => '10:00', 'end_time' => '11:00', 'attendees' => 2] + $valid);
$todayId = $r['data']['id'] ?? 0;
[$s, $r] = $alice->call('PATCH', 'reservations', ['id' => $todayId], ['action' => 'check_in']);
check('Check-in on time succeeds (200, status checked-in)', $s === 200 && ($r['data']['status'] ?? '') === 'checked-in', "status $s");

// 7. Delete
[$s] = $alice->call('DELETE', 'reservations', ['id' => $id]);
check('Alice can remove her cancelled reservation (200)', $s === 200, "status $s");
[$s] = $alice->call('DELETE', 'reservations', ['id' => 99999]);
check('Deleting an unknown reservation returns 404', $s === 404, "status $s");

// 8. Availability + unknown resource
[$s, $r] = $alice->call('GET', 'availability', ['room_id' => 3, 'date' => '2026-12-05']);
check('Availability lists the busy slot', $s === 200 && count($r['data']) === 1, "status $s");
[$s] = $alice->call('GET', 'nothing');
check('Unknown resource returns 404', $s === 404, "status $s");

echo PHP_EOL . "$pass passed, $fail failed" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
