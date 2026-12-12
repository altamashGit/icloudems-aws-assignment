<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/db.php';

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$studentCount = null;
$dbStatus = 'not connected';

try {
    $studentCount = (int) app_db()->query('SELECT COUNT(*) FROM students')->fetchColumn();
    $dbStatus = 'connected';
} catch (Throwable $exception) {
    error_log('Database error: ' . $exception->getMessage());
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>iCloudEMS ERP Sample</title>
  <style>
    body { font-family: Arial, sans-serif; margin: 40px; background: #f4f6f8; color: #17202a; }
    main { max-width: 760px; margin: auto; background: white; padding: 28px; border-radius: 14px; }
    li { margin: 10px 0; }
  </style>
</head>
<body>
<main>
  <h1>iCloudEMS ERP Sample</h1>
  <p>PHP-FPM + Nginx container for the Docker and CI assignment tasks.</p>
  <ul>
    <li>Environment: <strong><?= e(app_env('APP_ENV', 'local')) ?></strong></li>
    <li>Container hostname: <strong><?= e(gethostname() ?: 'unknown') ?></strong></li>
    <li>MySQL: <strong><?= e($dbStatus) ?></strong></li>
    <li>Students in MySQL: <strong><?= $studentCount === null ? '—' : e($studentCount) ?></strong></li>
    <li>Redis: <strong><?= e(redis_status()) ?></strong></li>
  </ul>
  <p>Health check: <a href="/health">/health</a></p>
</main>
</body>
</html>
