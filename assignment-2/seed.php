<?php
// Creates the SQLite database, the tables and the sample data.
// Usage:  php seed.php          (keeps existing data)
//         php seed.php --reset  (deletes the database and starts again)
declare(strict_types=1);

require __DIR__ . '/src/lib.php';

if (in_array('--reset', $argv ?? [], true) && is_file(db_path())) {
    unlink(db_path());
}

$pdo = db();
echo 'Database ready at ' . realpath(db_path()) . PHP_EOL;
echo 'Rooms: ' . $pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn() . PHP_EOL;
echo 'Reservations: ' . $pdo->query('SELECT COUNT(*) FROM reservations')->fetchColumn() . PHP_EOL;
