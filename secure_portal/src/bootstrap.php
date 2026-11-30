<?php
declare(strict_types=1);

require_once __DIR__ . '/core.php';

function app_log(string $message): void
{
    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'agriassist_it107_errors.log';
    error_log('[' . gmdate('c') . '] ' . $message . PHP_EOL, 3, $path);
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'agriassist_it107_errors.log');

$configPath = getenv('AGRIA_CONFIG_FILE');
if (!$configPath || !is_file($configPath)) {
    app_log('External configuration file is missing; set AGRIA_CONFIG_FILE outside the web root.');
    http_response_code(503);
    exit('The secure service is not configured. Ask the administrator to configure it.');
}

$config = require $configPath;
if (!is_array($config) || !isset($config['db'], $config['security'])) {
    app_log('External configuration file has an invalid structure.');
    http_response_code(503);
    exit('The secure service is not configured. Ask the administrator to configure it.');
}

set_exception_handler(static function (Throwable $error): void {
    app_log('Unhandled request error: ' . $error->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
    }
    exit('The request could not be completed. Please try again later.');
});

date_default_timezone_set('Asia/Manila');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('agriassist_it107');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_start();

if (isset($_SESSION['auth_user_id'])) {
    $idleLimit = IDLE_TIMEOUT_MINUTES * 60;
    $lastActivity = (int)($_SESSION['last_activity'] ?? time());
    if (time() - $lastActivity >= $idleLimit) {
        audit_event(null, 'SESSION_EXPIRED', null, 'Idle session timed out.');
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash'] = 'Your session expired due to inactivity. Please sign in again.';
    } else {
        $_SESSION['last_activity'] = time();
    }
}

function db(): PDO
{
    global $config;
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    try {
        $settings = $config['db'];
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $settings['host'],
            (int)$settings['port'],
            $settings['name']
        );
        $pdo = new PDO($dsn, $settings['user'], $settings['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (Throwable $error) {
        app_log('Database connection failed: ' . $error->getMessage());
        throw new RuntimeException('Database unavailable.');
    }
}

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function require_csrf(): void
{
    $submitted = (string)($_POST['csrf_token'] ?? '');
    if ($submitted === '' || !hash_equals(csrf_token(), $submitted)) {
        audit_event(null, 'CSRF_REJECTED', (string)($_POST['username'] ?? '') ?: null, 'POST request rejected.');
        http_response_code(403);
        throw new RuntimeException('Your form expired. Reload the page and try again.');
    }
}

function client_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function audit_event(?int $userId, string $event, ?string $username = null, string $details = ''): void
{
    try {
        $statement = db()->prepare(
            'INSERT INTO security_activity_log (user_id, event_type, username_typed, ip_address, user_agent, details, created_at)
             VALUES (:user_id, :event_type, :username, :ip, :agent, :details, UTC_TIMESTAMP())'
        );
        $statement->execute([
            ':user_id' => $userId,
            ':event_type' => $event,
            ':username' => $username === null ? null : mb_substr($username, 0, 150, 'UTF-8'),
            ':ip' => mb_substr(client_ip(), 0, 64, 'UTF-8'),
            ':agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500, 'UTF-8'),
            ':details' => mb_substr($details, 0, 2000, 'UTF-8'),
        ]);
    } catch (Throwable $error) {
        app_log('Unable to append security event: ' . $error->getMessage());
    }
}

function current_user(): ?array
{
    if (empty($_SESSION['auth_user_id'])) {
        return null;
    }
    $query = db()->prepare('SELECT id, username, email, first_name, family_name, user_type, location, role FROM users WHERE id = :id AND email_verified = 1 LIMIT 1');
    $query->execute([':id' => (int)$_SESSION['auth_user_id']]);
    $user = $query->fetch();
    if (!$user) {
        unset($_SESSION['auth_user_id'], $_SESSION['auth_role'], $_SESSION['last_activity']);
        return null;
    }
    $_SESSION['auth_role'] = (string)$user['role'];
    return $user;
}

function require_auth(): array
{
    $user = current_user();
    if (!$user) {
        header('Location: ?page=login');
        exit;
    }
    return $user;
}

function flash(string $message): void
{
    $_SESSION['flash'] = $message;
}

function take_flash(): string
{
    $message = (string)($_SESSION['flash'] ?? '');
    unset($_SESSION['flash']);
    return $message;
}
