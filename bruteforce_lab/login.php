<?php
declare(strict_types=1);

require_once __DIR__ . '/lab_bootstrap.php';
$message = '';
$status = 200;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lab_check_csrf();
    try {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $query = lab_db()->prepare('SELECT id, username, password_hash FROM lab_users WHERE username = :username LIMIT 1');
        $query->execute([':username' => $username]);
        $account = $query->fetch();
        if ($username === 'admin12' && $account && password_verify($password, (string)$account['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['lab_user'] = 'admin12';
            header('Location: ?success=1', true, 302);
            exit;
        }
        $message = 'Invalid username or password.';
        $status = 401;
    } catch (Throwable $error) {
        error_log('[IT107 lab] Database or login error: ' . $error->getMessage() . PHP_EOL, 3, sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'it107_lab_errors.log');
        $message = 'The laboratory database is not available. Check the local setup.';
        $status = 503;
    }
}
http_response_code($status);
$success = isset($_GET['success']) && $_GET['success'] === '1';
$body = '<h1>Unprotected laboratory login</h1><p>This isolated version has no account rate limit. It uses only the dedicated admin12 fixture.</p>';
if ($success) {
    $body .= '<div class="result success">Test account authentication succeeded.</div>';
}
if ($message !== '') {
    $body .= '<div class="result error">' . lab_escape($message) . '</div>';
}
$body .= '<form method="post">' . '<input type="hidden" name="csrf_token" value="' . lab_escape(lab_csrf()) . '">'
    . '<label>Username<input name="username" value="admin12" required autocomplete="off"></label>'
    . '<label>Password<input name="password" type="password" required autocomplete="off"></label>'
    . '<button type="submit">Log in</button></form><p><a href="login_protected.php">Open protected version</a> · <a href="lab_test.php">Open lab tester</a></p>';
lab_form('Unprotected Login', $body);
