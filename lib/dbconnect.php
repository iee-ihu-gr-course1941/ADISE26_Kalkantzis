<?php
require_once __DIR__ . '/../private/db_upass.php';

// Opens the connection used by every request. The reason of a failure goes
// only to the log, because it contains the database user and host.
try {
    $mysqli = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME, null, $DB_SOCKET);
    $mysqli->set_charset('utf8mb4');
} catch (mysqli_sql_exception $error) {
    error_log('Database connection failed: ' . $error->getMessage());
    print_error(500, 'Cannot connect to the database.');
    exit;
}
