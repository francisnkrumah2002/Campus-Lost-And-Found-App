<?php
declare(strict_types=1);

// The only entry point of the API. The page calls it as:  api/index.php?route=/items
require __DIR__ . '/../../src/bootstrap.php';
ini_set('display_errors', '0');   // warnings go to the error log, never into the JSON

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function reply(int $status, array $data, ?array $cookie = null): never
{
    if ($cookie !== null) {
        setcookie(App::COOKIE, $cookie['value'], [
            'expires' => $cookie['expires'], 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
    http_response_code($status);
    echo json_encode($data);
    exit;
}

$raw = file_get_contents('php://input');
$body = [];
if ($raw !== '' && $raw !== false) {
    $body = json_decode($raw, true);
    if (!is_array($body)) reply(400, ['error' => 'Bad request.']);
}

try {
    $db = Db::connect();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $msg = str_contains($e->getMessage(), '2002') ? 'MySQL is not running. Start MySQL and try again.'
         : (str_contains($e->getMessage(), '1045') ? 'Could not log in to MySQL. Check MYSQL_USER and MYSQL_PASSWORD in the .env file.'
         : 'Could not connect to the database. Check the MYSQL_* settings in the .env file.');
    reply(503, ['error' => $msg]);
}

try {
    $app = new App($db, new Sms($db, sms_config()));
    [$status, $data, $cookie] = $app->handle($_SERVER['REQUEST_METHOD'], (string) ($_GET['route'] ?? '/'), $body, $_COOKIE);
    reply($status, $data, $cookie);
} catch (Throwable $e) {
    error_log((string) $e);
    reply(500, ['error' => 'Something went wrong on the server. Try again.']);
}
