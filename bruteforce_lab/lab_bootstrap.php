<?php
declare(strict_types=1);

function lab_escape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$host = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'))[0]);
if (PHP_SAPI !== 'cli') {
    $remoteAddress = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (!in_array($host, ['localhost', '127.0.0.1', '::1'], true)
        || !in_array($remoteAddress, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
        http_response_code(403);
        exit('This laboratory is restricted to localhost.');
    }
}

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
session_name('it107_lab');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Strict',
]);
ini_set('session.use_strict_mode', '1');
session_start();

function lab_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $path = getenv('BRUTEFORCE_LAB_CONFIG');
    if (!$path || !is_file($path)) {
        throw new RuntimeException('Configure BRUTEFORCE_LAB_CONFIG to a file outside the web root.');
    }
    $config = require $path;
    $db = $config['db'] ?? [];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $db['host'] ?? '127.0.0.1',
        (int)($db['port'] ?? 3306),
        $db['name'] ?? 'it107_activity2_lab'
    );
    $pdo = new PDO($dsn, (string)($db['user'] ?? ''), (string)($db['password'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function lab_csrf(): string
{
    if (!isset($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function lab_check_csrf(): void
{
    if (!isset($_POST['csrf_token']) || !hash_equals(lab_csrf(), (string)$_POST['csrf_token'])) {
        http_response_code(403);
        exit('The request could not be verified. Reload the page and try again.');
    }
}

function lab_form(string $title, string $body): void
{
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
        . lab_escape($title) . ' · IT107 Lab</title><link rel="stylesheet" href="assets/lab.css"></head><body><main class="panel"><div class="brand">AgriAssist · IT107 Activity 2</div>'
        . $body . '<p class="footnote">Local training account only. Never enter real administrator credentials.</p></main></body></html>';
}
