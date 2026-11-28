<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

$database = $_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: '';
$connection = $_ENV['DB_CONNECTION'] ?? $_SERVER['DB_CONNECTION'] ?? getenv('DB_CONNECTION') ?: '';
$host = $_ENV['DB_HOST'] ?? $_SERVER['DB_HOST'] ?? getenv('DB_HOST') ?: '';
$username = $_ENV['DB_USERNAME'] ?? $_SERVER['DB_USERNAME'] ?? getenv('DB_USERNAME') ?: '';

if ($connection !== 'mysql' || $database !== 'phase02_final_mysql' || $username !== 'phase02_test_runner' || ! in_array($host, ['127.0.0.1', 'localhost'], true)) {
    fwrite(STDERR, "Refusing MySQL integration tests: use the local phase02_final_mysql database.\n");
    exit(2);
}
