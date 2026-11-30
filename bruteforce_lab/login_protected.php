<?php
declare(strict_types=1);

require_once __DIR__ . '/lab_bootstrap.php';
$message = '';
$status = 200;
try {
    $pdo = lab_db();
    $query = $pdo->prepare('SELECT id, username, password_hash, failed_attempts, locked_until FROM lab_users WHERE username = :username LIMIT 1');
    $query->execute([':username' => 'admin12']);
    $account = $query->fetch();
    if (!$account) {
        throw new RuntimeException('The dedicated lab account has not been seeded.');
    }
    $lockedUntil = !empty($account['locked_until']) ? strtotime((string)$account['locked_until'] . ' UTC') : 0;
    if ($lockedUntil > time()) {
        $status = 429;
        $message = 'Account temporarily locked. Try again in ' . max(1, $lockedUntil - time()) . ' seconds.';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        lab_check_csrf();
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if ($username === 'admin12' && password_verify($password, (string)$account['password_hash'])) {
            $reset = $pdo->prepare('UPDATE lab_users SET failed_attempts = 0, locked_until = NULL WHERE id = :id');
            $reset->execute([':id' => $account['id']]);
            session_regenerate_id(true);
            $_SESSION['lab_user'] = 'admin12';
            header('Location: ?success=1', true, 302);
            exit;
        }
        $failures = (int)$account['failed_attempts'] + 1;
        $newLock = $failures >= 5 ? gmdate('Y-m-d H:i:s', time() + 60) : null;
        $update = $pdo->prepare('UPDATE lab_users SET failed_attempts = :failures, locked_until = :locked_until WHERE id = :id');
        $update->execute([':failures' => $failures, ':locked_until' => $newLock, ':id' => $account['id']]);
        $message = $failures >= 5 ? 'Account temporarily locked after 5 failed attempts.' : 'Invalid username or password.';
        $status = $failures >= 5 ? 429 : 401;
    }
} catch (Throwable $error) {
    error_log('[IT107 lab] Protected login error: ' . $error->getMessage() . PHP_EOL, 3, sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'it107_lab_errors.log');
    $message = 'The laboratory database is not available. Check the local setup.';
    $status = 503;
}

http_response_code($status);
$body = '<h1>Protected laboratory login</h1><p>This version locks the dedicated admin12 account after 5 consecutive failed attempts.</p>';
if (isset($_GET['success']) && $_GET['success'] === '1') {
    $body .= '<div class="result success">Test account authentication succeeded.</div>';
}
if ($message !== '') {
    $body .= '<div class="result ' . ($status === 429 ? 'blocked' : 'error') . '">' . lab_escape($message) . '</div>';
}
$body .= '<form method="post"><input type="hidden" name="csrf_token" value="' . lab_escape(lab_csrf()) . '">'
    . '<label>Username<input name="username" value="admin12" required autocomplete="off"></label>'
    . '<label>Password<input name="password" type="password" required autocomplete="off"></label>'
    . '<button type="submit"' . ($status === 429 ? ' disabled' : '') . '>Log in</button></form>'
    . '<p><a href="login.php">Open unprotected version</a> · <a href="lab_test.php">Open lab tester</a></p>';
lab_form('Protected Login', $body);
