<?php
/**
 * Local MySQL 8 credentials. XAMPP/WAMP often use root with an empty password.
 */
$DB_HOST = getenv('DB_HOST') ?: '127.0.0.1';
$DB_PORT = getenv('DB_PORT') ?: '3306';
$DB_NAME = getenv('DB_NAME') ?: 'buffet_reservation';
$DB_USER = getenv('DB_USER') ?: 'root';
$DB_PASS = getenv('DB_PASS') ?: '';
$local = __DIR__ . '/db.local.php';
if (is_file($local)) {
    require $local;
}
