<?php
declare(strict_types=1);

function db(): PDO
{
    static $connection;

    if (!$connection) {
        $host = '127.0.0.1';
        $database = 'agrilien';
        $username = 'root';
        $password = '';
        $dsn = "mysql:host={$host};dbname={$database};charset=utf8mb4";

        $connection = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    return $connection;
}
