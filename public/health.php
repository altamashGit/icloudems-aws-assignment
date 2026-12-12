<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/db.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$checkDatabase = filter_var($_GET['db'] ?? false, FILTER_VALIDATE_BOOLEAN);
$database = 'not_checked';
$status = 'ok';
$httpStatus = 200;

if ($checkDatabase) {
    try {
        app_db()->query('SELECT 1');
        $database = 'ok';
    } catch (Throwable $exception) {
        error_log('Health database error: ' . $exception->getMessage());
        $database = 'error';
        $status = 'error';
        $httpStatus = 503;
    }
}

http_response_code($httpStatus);
echo json_encode([
    'status' => $status,
    'service' => 'icloudems-erp',
    'hostname' => gethostname() ?: 'unknown',
    'database' => $database,
    'time_utc' => gmdate('c'),
], JSON_UNESCAPED_SLASHES);
