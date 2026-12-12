<?php
declare(strict_types=1);

function app_env(string $key, string $default = ''): string
{
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
}

function app_db(): PDO
{
    $host = app_env('DB_HOST', 'mysql');
    $port = app_env('DB_PORT', '3306');
    $name = app_env('DB_NAME', app_env('DB_DATABASE', 'icloudems'));
    $user = app_env('DB_USER', app_env('DB_USERNAME', 'icloudems'));
    $pass = app_env('DB_PASS', app_env('DB_PASSWORD'));

    if ($pass === '') {
        throw new RuntimeException('DB_PASS or DB_PASSWORD is not set');
    }

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

    return new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 3,
    ]);
}

function redis_status(): string
{
    $host = app_env('REDIS_HOST', 'redis');
    $port = (int) app_env('REDIS_PORT', '6379');
    $socket = @fsockopen($host, $port, $errno, $errstr, 2);

    if ($socket === false) {
        return 'not connected';
    }

    fwrite($socket, "PING\r\n");
    $response = fgets($socket, 128);
    fclose($socket);

    return ($response !== false && str_contains($response, 'PONG')) ? 'connected' : 'not connected';
}
