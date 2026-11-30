<?php
declare(strict_types=1);

ob_start();
require_once dirname(__DIR__) . '/src/auth.php';

$page = (string)($_GET['page'] ?? 'home');
$allowedPages = ['home', 'public', 'register', 'login', 'verify', 'forgot', 'change', 'dashboard', 'security', 'logout', 'username-check', 'captcha-image', 'captcha-refresh'];
if (!in_array($page, $allowedPages, true)) {
    http_response_code(404);
    $page = 'home';
}
$errors = [];
$old = $_POST;
$notice = take_flash();
$user = null;
try {
    $user = current_user();
} catch (Throwable $error) {
    app_log('Unable to load session user: ' . $error->getMessage());
    $notice = 'The service is temporarily unavailable. Please try again later.';
}

if ($page === 'captcha-image') {
    captcha_png((string)($_GET['token'] ?? ''));
    exit;
}
if ($page === 'captcha-refresh') {
    if (ob_get_level() > 0) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['message' => 'Use POST to refresh the challenge.']);
        exit;
    }
    try {
        require_csrf();
    } catch (RuntimeException $error) {
        http_response_code(403);
        echo json_encode(['message' => $error->getMessage()]);
        exit;
    }
    try {
        $captcha = captcha_issue();
        echo json_encode([
            'token' => $captcha['token'],
            'image_url' => '?page=captcha-image&token=' . rawurlencode($captcha['token']),
        ], JSON_THROW_ON_ERROR);
    } catch (Throwable $error) {
        app_log('CAPTCHA refresh failed: ' . $error->getMessage());
        http_response_code(500);
        echo json_encode(['message' => 'A new CAPTCHA could not be generated. Please reload the page.']);
    }
    exit;
}

if ($page === 'register') {
    try {
        $check = db()->prepare('SELECT common_name, slug FROM pests WHERE is_active = 1 ORDER BY common_name');
        $check->execute();
        $pestOptions = $check->fetchAll();
    } catch (Throwable $error) {
        app_log('Unable to load the AgriAssist pest list: ' . $error->getMessage());
        $pestOptions = [];
        $notice = 'The registration form is temporarily unavailable.';
    }
}

if ($page === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_csrf();
        if (trim((string)($_POST['website'] ?? '')) !== '') {
            audit_event(null, 'HONEYPOT_TRIGGERED', null, 'Registration refused.');
            flash('If the registration details are valid, an email will be sent with next steps.');
            header('Location: ?page=register');
            exit;
        }
        if (!captcha_verify((string)($_POST['captcha_token'] ?? ''), (string)($_POST['captcha_answer'] ?? ''))) {
            audit_event(null, 'CAPTCHA_FAILED', (string)($_POST['username'] ?? ''), 'registration');
            $errors['captcha_answer'] = 'CAPTCHA verification failed. Please try again.';
        }
        $errors = array_merge($errors, validate_registration($_POST));
        if (!$errors) {
            $pdo = db();
            $email = mb_strtolower(trim((string)$_POST['email']), 'UTF-8');
            $username = trim((string)$_POST['username']);
            $idNumber = trim((string)$_POST['id_number']);
            $duplicate = $pdo->prepare(
                'SELECT id FROM users WHERE username = :username OR email = :email OR id_number_hash = :id_hash LIMIT 1'
            );
            $duplicate->execute([
                ':username' => $username,
                ':email' => $email,
                ':id_hash' => id_number_hash($idNumber),
            ]);
            if ($duplicate->fetch()) {
                $errors['username'] = 'This username, email, or ID Number is already registered.';
            } else {
                $pdo->beginTransaction();
                try {
                    $insert = $pdo->prepare(
                        'INSERT INTO users
                         (id_number_hash, id_number_encrypted, first_name, middle_name, family_name, name_extension,
                          birthdate, house_street, barangay, city, province, country, zip_code, username, email,
                          password_hash, user_type, location, farm_area_ha, rice_variety, rice_growth_stage,
                          primary_pest_concern, privacy_consent_at, email_verified, created_at)
                         VALUES
                         (:id_hash, :id_encrypted, :first_name, :middle_name, :family_name, :name_extension,
                          :birthdate, :house_street, :barangay, :city, :province, :country, :zip_code, :username, :email,
                          :password_hash, :user_type, :location, :farm_area, :rice_variety, :growth_stage,
                          :pest_concern, UTC_TIMESTAMP(), 0, UTC_TIMESTAMP())'
                    );
                    $insert->execute([
                        ':id_hash' => id_number_hash($idNumber),
                        ':id_encrypted' => encrypt_id_number($idNumber),
                        ':first_name' => trim((string)$_POST['first_name']),
                        ':middle_name' => trim((string)($_POST['middle_name'] ?? '')) ?: null,
                        ':family_name' => trim((string)$_POST['family_name']),
                        ':name_extension' => trim((string)($_POST['name_extension'] ?? '')) ?: null,
                        ':birthdate' => trim((string)$_POST['birthdate']),
                        ':house_street' => trim((string)$_POST['house_street']),
                        ':barangay' => trim((string)$_POST['barangay']),
                        ':city' => trim((string)$_POST['city']),
                        ':province' => trim((string)$_POST['province']),
                        ':country' => trim((string)$_POST['country']),
                        ':zip_code' => trim((string)$_POST['zip_code']),
                        ':username' => $username,
                        ':email' => $email,
                        ':password_hash' => password_hash((string)$_POST['password'], PASSWORD_DEFAULT),
                        ':user_type' => (string)$_POST['user_type'],
                        ':location' => trim((string)$_POST['location']),
                        ':farm_area' => trim((string)$_POST['farm_area_ha']),
                        ':rice_variety' => trim((string)$_POST['rice_variety']),
                        ':growth_stage' => trim((string)$_POST['rice_growth_stage']),
                        ':pest_concern' => trim((string)($_POST['primary_pest_concern'] ?? '')) ?: null,
                    ]);
                    $newUserId = (int)$pdo->lastInsertId();
                    for ($position = 1; $position <= 3; $position++) {
                        $questionId = (string)$_POST['question_' . $position];
                        $answer = normalize_answer((string)$_POST['answer_' . $position]);
                        $answerInsert = $pdo->prepare(
                            'INSERT INTO security_answers (user_id, question_id, answer_hash, created_at)
                             VALUES (:user_id, :question_id, :answer_hash, UTC_TIMESTAMP())'
                        );
                        $answerInsert->execute([
                            ':user_id' => $newUserId,
                            ':question_id' => $questionId,
                            ':answer_hash' => password_hash($answer, PASSWORD_DEFAULT),
                        ]);
                    }
                    $history = $pdo->prepare(
                        'INSERT INTO password_history (user_id, password_hash, created_at)
                         VALUES (:user_id, :password_hash, UTC_TIMESTAMP())'
                    );
                    $history->execute([
                        ':user_id' => $newUserId,
                        ':password_hash' => password_hash((string)$_POST['password'], PASSWORD_DEFAULT),
                    ]);
                    $pdo->commit();
                    audit_event($newUserId, 'REGISTERED', $username, 'Pending email verification.');
                    $_SESSION['pending_otp'] = ['user_id' => $newUserId, 'purpose' => 'register'];
                    $_SESSION['otp_email'] = $email;
                    $delivery = issue_otp($pdo, $newUserId, 'register', $email);
                    flash($delivery === 'sent'
                        ? 'Registration saved. Check your email for the verification code.'
                        : ($delivery === 'cooldown'
                            ? 'A verification code was requested recently. Wait 60 seconds before requesting another.'
                            : 'Registration was saved, but the verification email could not be sent. Check the email configuration or try again later.'));
                    header('Location: ?page=verify');
                    exit;
                } catch (Throwable $error) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $error;
                }
            }
        }
    } catch (Throwable $error) {
        app_log('Registration failed: ' . $error->getMessage());
        $notice = 'The registration could not be completed. Check the highlighted fields and try again.';
    }
}

if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_csrf();
        $pdo = db();
        if (ip_is_blocked($pdo)) {
            $notice = 'Too many failed requests from this network. Try again in 10 minutes.';
        } elseif (!captcha_verify((string)($_POST['captcha_token'] ?? ''), (string)($_POST['captcha_answer'] ?? ''))) {
            audit_event(null, 'CAPTCHA_FAILED', (string)($_POST['username'] ?? ''), 'login');
            $errors['captcha_answer'] = 'CAPTCHA verification failed. Please try again.';
        } else {
            $typedUsername = (string)($_POST['username'] ?? '');
            $username = trim($typedUsername);
            $isEmail = filter_var($username, FILTER_VALIDATE_EMAIL) !== false;
            $identityColumn = $isEmail ? 'email' : 'username';
            $identity = $isEmail ? mb_strtolower($username, 'UTF-8') : $username;
            $query = $pdo->prepare('SELECT * FROM users WHERE ' . $identityColumn . ' = :identity LIMIT 1');
            $query->execute([':identity' => $identity]);
            $account = $query->fetch();
            $locked = $account && !empty($account['locked_until'])
                && strtotime((string)$account['locked_until'] . ' UTC') > time();
            if ($locked) {
                $remaining = max(1, strtotime((string)$account['locked_until'] . ' UTC') - time());
                $_SESSION['login_locked_until'] = time() + $remaining;
                $_SESSION['login_failure_count'] = max(
                    (int)($_SESSION['login_failure_count'] ?? 0),
                    (int)$account['failed_attempts']
                );
                http_response_code(429);
                $notice = 'Account temporarily locked. Try again in ' . $remaining . ' seconds.';
            } elseif (!$account || !password_verify((string)($_POST['password'] ?? ''), (string)$account['password_hash'])) {
                $failures = record_auth_failure($pdo, $account ?: null, $typedUsername);
                $lockDuration = lockout_seconds($failures);
                if ($lockDuration > 0) {
                    $_SESSION['login_locked_until'] = time() + $lockDuration;
                    http_response_code(429);
                    $notice = 'Account temporarily locked. Try again in ' . $lockDuration . ' seconds.';
                } else {
                    $errors['form'] = 'Invalid username or password.';
                }
            } elseif (!(int)$account['email_verified']) {
                $_SESSION['pending_otp'] = ['user_id' => (int)$account['id'], 'purpose' => 'register'];
                $_SESSION['otp_email'] = (string)$account['email'];
                $delivery = issue_otp($pdo, (int)$account['id'], 'register', (string)$account['email']);
                $notice = $delivery === 'sent'
                    ? 'Please verify your email before signing in. A new code was sent.'
                    : ($delivery === 'cooldown'
                        ? 'Please verify your email before signing in. A code was requested recently; wait 60 seconds before requesting another. If the email did not arrive, use Resend code after the cooldown.'
                        : 'Please verify your email before signing in. The verification email could not be sent; try again later.');
                $page = 'verify';
            } else {
                unset($_SESSION['login_locked_until']);
                $_SESSION['pending_otp'] = ['user_id' => (int)$account['id'], 'purpose' => 'login', 'username' => $username];
                $_SESSION['otp_email'] = (string)$account['email'];
                $delivery = issue_otp($pdo, (int)$account['id'], 'login', (string)$account['email']);
                $notice = $delivery === 'sent'
                    ? 'A sign-in code was sent to your registered email.'
                    : ($delivery === 'cooldown'
                        ? 'A code was requested recently. Wait 60 seconds before requesting another. If the email did not arrive, use Resend code after the cooldown.'
                        : 'The sign-in email could not be sent. Check the email configuration or try again later.');
                $page = 'verify';
                audit_event((int)$account['id'], 'LOGIN_OTP_REQUESTED', $typedUsername);
            }
        }
    } catch (Throwable $error) {
        app_log('Login processing failed: ' . $error->getMessage());
        $notice = 'The sign-in service is temporarily unavailable.';
    }
}

if ($page === 'verify' && $_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['resend_otp'])) {
    try {
        require_csrf();
        $pending = $_SESSION['pending_otp'] ?? null;
        if (!is_array($pending)) {
            throw new RuntimeException('This verification step has expired. Start again.');
        }
        $pdo = db();
        $userId = (int)$pending['user_id'];
        $purpose = (string)$pending['purpose'];
        $verification = verify_otp($pdo, $userId, $purpose, trim((string)($_POST['otp'] ?? '')));
        if ($verification !== 'verified') {
            $errors['otp'] = [
                'missing' => 'No active verification code was found. Request a new code.',
                'invalid' => 'That code is incorrect. Check it and try again.',
                'expired' => 'That code has expired. Request a new code.',
                'used' => 'That code has already been used. Request a new code.',
                'attempts_exceeded' => 'The three-attempt limit has been reached. Request a new code.',
            ][$verification] ?? 'The code could not be verified. Request a new code.';
        } elseif ($purpose === 'register') {
            audit_event($userId, 'ACCOUNT_VERIFIED');
            unset($_SESSION['pending_otp'], $_SESSION['otp_email']);
            flash('Email verified. You can now sign in.');
            header('Location: ?page=login');
            exit;
        } elseif ($purpose === 'login') {
            $roleQuery = $pdo->prepare('SELECT role FROM users WHERE id = :id AND email_verified = 1 LIMIT 1');
            $roleQuery->execute([':id' => $userId]);
            $role = $roleQuery->fetchColumn();
            if (!in_array($role, ['user', 'admin'], true)) {
                throw new RuntimeException('The verified account is no longer available.');
            }
            session_regenerate_id(true);
            $_SESSION['auth_user_id'] = $userId;
            $_SESSION['auth_role'] = (string)$role;
            $_SESSION['last_activity'] = time();
            $_SESSION['login_failure_count'] = 0;
            $typedUsername = (string)($pending['username'] ?? '');
            unset($_SESSION['pending_otp'], $_SESSION['otp_email']);
            $reset = $pdo->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = UTC_TIMESTAMP() WHERE id = :id');
            $reset->execute([':id' => $userId]);
            audit_event($userId, 'LOGIN_SUCCESS', $typedUsername !== '' ? $typedUsername : null);
            header('Location: ' . ($role === 'admin'
                ? '../../public/admin/index.html'
                : '../../public/dashboard.html'));
            exit;
        } elseif ($purpose === 'reset') {
            $_SESSION['reset_verified_user_id'] = $userId;
            unset($_SESSION['pending_otp'], $_SESSION['otp_email'], $_SESSION['forgot_user_id']);
            header('Location: ?page=change');
            exit;
        }
    } catch (Throwable $error) {
        app_log('OTP verification failed: ' . $error->getMessage());
        $notice = 'Verification could not be completed. Start the process again.';
    }
}

if ($page === 'verify' && isset($_POST['resend_otp'])) {
    try {
        require_csrf();
        $pending = $_SESSION['pending_otp'] ?? null;
        if (is_array($pending) && (int)$pending['user_id'] > 0) {
            $query = db()->prepare('SELECT email FROM users WHERE id = :id LIMIT 1');
            $query->execute([':id' => (int)$pending['user_id']]);
            $email = $query->fetchColumn();
            if ($email) {
                $delivery = issue_otp(db(), (int)$pending['user_id'], (string)$pending['purpose'], (string)$email);
                $notice = $delivery === 'sent'
                    ? 'A new code was sent.'
                    : ($delivery === 'cooldown'
                        ? 'Wait 60 seconds before requesting another code.'
                        : 'The verification email could not be sent. Check the email configuration or try again later.');
            }
        } else {
            $notice = 'If the account is eligible, a new code will be sent.';
        }
    } catch (Throwable $error) {
        app_log('OTP resend failed: ' . $error->getMessage());
        $notice = 'The code could not be resent. Check email configuration.';
    }
}

if ($page === 'forgot' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_csrf();
        $pdo = db();
        if (isset($_POST['identify'])) {
            $typedIdentifier = (string)($_POST['username'] ?? '');
            $normalizedIdentifier = normalize_recovery_identifier($typedIdentifier);
            $auditIdentifier = $normalizedIdentifier['is_private'] ? null : $normalizedIdentifier['value'];
            if (ip_is_blocked($pdo)) {
                $notice = 'If the account is eligible, recovery instructions will be sent.';
            } elseif (!captcha_verify((string)($_POST['captcha_token'] ?? ''), (string)($_POST['captcha_answer'] ?? ''))) {
                audit_event(null, 'CAPTCHA_FAILED', $auditIdentifier, 'forgot_password');
                $errors['captcha_answer'] = 'CAPTCHA verification failed. Please try again.';
            } else {
                $account = find_recovery_account($pdo, $typedIdentifier);
                $pending = $_SESSION['pending_otp'] ?? null;
                if (is_array($pending) && ($pending['purpose'] ?? '') === 'reset') {
                    unset($_SESSION['pending_otp'], $_SESSION['otp_email']);
                }
                unset($_SESSION['reset_verified_user_id']);
                $_SESSION['forgot_user_id'] = (int)($account['id'] ?? 0);
                $_SESSION['forgot_username'] = (string)($account['username'] ?? $auditIdentifier ?? '');
                $_SESSION['forgot_step'] = 'answer';
                audit_event(null, 'RESET_REQUESTED', $account['username'] ?? $auditIdentifier);
                $notice = 'If the account is eligible, continue with the account recovery questions.';
            }
        } elseif (isset($_POST['check_answers'])) {
            $userId = recovery_session_user_id($_SESSION);
            if ($userId <= 0) {
                $pending = $_SESSION['pending_otp'] ?? null;
                if (is_array($pending) && ($pending['purpose'] ?? '') === 'reset') {
                    unset($_SESSION['pending_otp'], $_SESSION['otp_email']);
                }
                unset(
                    $_SESSION['forgot_user_id'],
                    $_SESSION['forgot_username'],
                    $_SESSION['forgot_step'],
                    $_SESSION['reset_verified_user_id']
                );
                $page = 'forgot';
                $notice = 'Your recovery session expired. Enter your registered username or email address to start again.';
            } else {
                $answer = normalize_answer((string)($_POST['security_answer'] ?? ''));
                $repeat = normalize_answer((string)($_POST['security_answer_confirm'] ?? ''));
                $questionId = (string)($_POST['question_id'] ?? '');
                if ($answer === '' || $answer !== $repeat) {
                    $errors['security_answer_confirm'] = 'Your answers must match.';
                } elseif (!in_array($questionId, SECURITY_QUESTION_IDS, true)) {
                    $errors['question_id'] = 'Choose one of your registered security questions.';
                } else {
                    $verified = false;
                    $account = null;
                    $query = $pdo->prepare(
                        'SELECT u.id, u.username, u.email, u.failed_attempts, u.locked_until,
                                a.answer_hash
                         FROM users u JOIN security_answers a ON a.user_id = u.id
                         WHERE u.id = :id AND u.email_verified = 1 AND a.question_id = :question_id LIMIT 1'
                    );
                    $query->execute([':id' => $userId, ':question_id' => $questionId]);
                    $account = $query->fetch();
                    $verified = $account && recovery_answer_matches(
                        (string)$account['answer_hash'],
                        (string)($_POST['security_answer'] ?? ''),
                        (string)($_POST['security_answer_confirm'] ?? '')
                    );
                    if ($verified && $account) {
                        $pending = $_SESSION['pending_otp'] ?? null;
                        if (is_array($pending) && ($pending['purpose'] ?? '') === 'reset') {
                            unset($_SESSION['pending_otp'], $_SESSION['otp_email']);
                        }
                        $delivery = issue_otp($pdo, (int)$account['id'], 'reset', (string)$account['email']);
                        $_SESSION['pending_otp'] = ['user_id' => (int)$account['id'], 'purpose' => 'reset'];
                        $_SESSION['otp_email'] = (string)$account['email'];
                        $_SESSION['forgot_username'] = (string)$account['username'];
                        $_SESSION['forgot_step'] = 'otp';
                        $page = 'verify';
                        $notice = $delivery === 'sent'
                            ? 'A verification code was sent to your registered email.'
                            : ($delivery === 'cooldown'
                                ? 'A code was requested recently. Wait 60 seconds before requesting another code.'
                                : 'The code could not be sent. Wait 60 seconds, then use Resend code to try again.');
                        flash($notice);
                        header('Location: ?page=verify');
                        exit;
                    } else {
                        record_auth_failure($pdo, $account ?: null, (string)($_SESSION['forgot_username'] ?? ''), 'PASSWORD_RECOVERY_FAILED');
                        $pending = $_SESSION['pending_otp'] ?? null;
                        if (is_array($pending) && ($pending['purpose'] ?? '') === 'reset') {
                            unset($_SESSION['pending_otp'], $_SESSION['otp_email']);
                        }
                        $_SESSION['forgot_step'] = 'answer';
                        $page = 'forgot';
                        $errors['security_answer'] = 'The selected recovery question and answer could not be verified. Check your details and try again.';
                    }
                }
            }
        }
    } catch (Throwable $error) {
        app_log('Password recovery failed: ' . $error->getMessage());
        $notice = 'If the account is eligible, recovery instructions will be sent.';
    }
}

if ($page === 'change' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_csrf();
        $pdo = db();
        $authenticated = current_user();
        $userId = (int)($authenticated['id'] ?? ($_SESSION['reset_verified_user_id'] ?? 0));
        if ($userId <= 0) {
            throw new RuntimeException('Complete the verification steps before changing a password.');
        }
        $query = $pdo->prepare('SELECT * FROM users WHERE id = :id AND email_verified = 1 LIMIT 1');
        $query->execute([':id' => $userId]);
        $account = $query->fetch();
        if (!$account) {
            throw new RuntimeException('The verified account is no longer available.');
        }
        if ($authenticated && !password_verify((string)($_POST['current_password'] ?? ''), (string)$account['password_hash'])) {
            audit_event($userId, 'PASSWORD_CHANGE_FAILED', (string)$account['username'], 'Current password did not match.');
            $errors['current_password'] = 'Current password is incorrect.';
        } elseif ((string)($_POST['new_password'] ?? '') !== (string)($_POST['confirm_password'] ?? '')) {
            $errors['confirm_password'] = 'Passwords do not match.';
        } else {
            $next = (string)($_POST['new_password'] ?? '');
            if (!validate_password_value($next)) {
                $errors['new_password'] = 'Password must be 8–64 characters.';
            } else {
                save_new_password($pdo, $account, $next);
                $pending = $_SESSION['pending_otp'] ?? null;
                if (is_array($pending) && ($pending['purpose'] ?? '') === 'reset') {
                    unset($_SESSION['pending_otp']);
                }
                unset(
                    $_SESSION['reset_verified_user_id'],
                    $_SESSION['forgot_user_id'],
                    $_SESSION['forgot_username'],
                    $_SESSION['forgot_step'],
                    $_SESSION['otp_email']
                );
                if (!$authenticated) {
                    unset($_SESSION['auth_user_id']);
                    flash('Password changed. Sign in with your new password.');
                    header('Location: ?page=login');
                    exit;
                }
                $notice = 'Password changed successfully.';
            }
        }
    } catch (Throwable $error) {
        app_log('Password change failed: ' . $error->getMessage());
        $notice = $error instanceof RuntimeException ? $error->getMessage() : 'The password could not be changed.';
    }
}

if ($page === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_csrf();
        $current = require_auth();
        audit_event((int)$current['id'], 'LOGOUT', (string)$current['username']);
        $_SESSION = [];
        session_regenerate_id(true);
        flash('You have signed out.');
        header('Location: ../../public/index.html');
        exit;
    } catch (Throwable $error) {
        app_log('Logout failed: ' . $error->getMessage());
        $notice = 'Sign-out could not be completed.';
    }
}

if ($page === 'username-check' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    $candidate = trim((string)($_GET['username'] ?? ''));
    try {
        if (strlen($candidate) < USERNAME_MIN || strlen($candidate) > USERNAME_MAX
            || !preg_match('/^[A-Za-z][A-Za-z0-9]*$/D', $candidate)) {
            echo json_encode(['available' => false, 'message' => 'Use ' . USERNAME_MIN . '–' . USERNAME_MAX . ' letters and numbers, starting with a letter.']);
        } else {
            $query = db()->prepare('SELECT 1 FROM users WHERE username = :username LIMIT 1');
            $query->execute([':username' => $candidate]);
            $taken = (bool)$query->fetchColumn();
            echo json_encode(['available' => !$taken, 'message' => $taken ? 'Username is already taken.' : 'Username is available.']);
        }
    } catch (Throwable $error) {
        app_log('Username availability check failed: ' . $error->getMessage());
        http_response_code(503);
        echo json_encode(['available' => false, 'message' => 'Username availability could not be checked.']);
    }
    exit;
}

if (in_array($page, ['dashboard', 'change'], true) && !$user
    && empty($_SESSION['reset_verified_user_id']) && $page !== 'change') {
    if ($notice !== '') {
        flash($notice);
    }
    header('Location: ?page=login');
    exit;
}
if ($page === 'change' && !$user && empty($_SESSION['reset_verified_user_id'])) {
    flash('Complete OTP verification before opening Change Password.');
    header('Location: ?page=forgot');
    exit;
}
if ($page === 'security' && (!$user || $user['role'] !== 'admin')) {
    http_response_code($user ? 403 : 401);
    audit_event(
        $user ? (int)$user['id'] : null,
        'ADMIN_ACCESS_DENIED',
        $user ? (string)$user['username'] : null,
        'Security monitoring access denied.'
    );
    $content = '<section class="form-card"><h1>Access denied</h1><p>'
        . ($user ? 'Administrator access is required.' : 'Sign in with an authorized administrator account.')
        . '</p><a class="button" href="?page=login">Go to sign in</a></section>';
    render_layout('Security Monitoring', $content, $user, '');
    exit;
}
if ($page === 'verify' && !isset($_SESSION['pending_otp'])) {
    $page = 'login';
    $notice = $notice ?: 'Start a sign-in or recovery flow to request a verification code.';
}
if ($page === 'forgot' && !in_array((string)($_SESSION['forgot_step'] ?? ''), ['answer', 'otp'], true)) {
    unset($_SESSION['forgot_user_id'], $_SESSION['forgot_username'], $_SESSION['forgot_step']);
}

function field(string $name, string $label, string $type = 'text', array $errors = [], array $old = [], array $attributes = []): string
{
    $required = in_array($name, [
        'id_number', 'first_name', 'family_name', 'birthdate', 'house_street', 'barangay',
        'city', 'province', 'country', 'zip_code', 'email', 'username', 'password',
        'confirm_password', 'current_password', 'new_password', 'location', 'farm_area_ha', 'rice_variety',
        'answer_1', 'answer_2', 'answer_3', 'otp',
    ], true);
    $value = $type === 'password' ? '' : (string)($old[$name] ?? '');
    $extra = '';
    foreach ($attributes as $key => $attributeValue) {
        $extra .= ' ' . h($key) . '="' . h($attributeValue) . '"';
    }
    $html = '<label class="field"><span>' . h($label) . ($required ? ' <b class="required">*</b>' : '') . '</span>';
    if ($type === 'password') {
        $inputId = 'field-' . $name;
        $html .= '<span class="password-control"><input id="' . h($inputId) . '" name="' . h($name) . '" type="password" value=""' . $extra . ($required ? ' required' : '') . '>'
            . '<button class="password-toggle" type="button" data-toggle-password="' . h($inputId) . '" aria-label="Show password" title="Show password">◉</button></span>';
    } else {
        $html .= '<input name="' . h($name) . '" type="' . h($type) . '" value="' . h($value) . '"' . $extra . ($required ? ' required' : '') . '>';
    }
    if (isset($errors[$name])) {
        $html .= '<small class="error">' . h($errors[$name]) . '</small>';
    }
    return $html . '</label>';
}

function select_field(string $name, string $label, array $options, array $errors, array $old, bool $required = true): string
{
    $current = (string)($old[$name] ?? '');
    $html = '<label class="field"><span>' . h($label) . ($required ? ' <b class="required">*</b>' : ' <em>optional</em>') . '</span><select name="' . h($name) . '"' . ($required ? ' required' : '') . '>';
    $html .= '<option value="">Choose…</option>';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . h($value) . '"' . ((string)$value === $current ? ' selected' : '') . '>' . h($text) . '</option>';
    }
    $html .= '</select>';
    if (isset($errors[$name])) {
        $html .= '<small class="error">' . h($errors[$name]) . '</small>';
    }
    return $html . '</label>';
}

function captcha_markup(): string
{
    $captcha = captcha_issue();
    return '<div class="captcha"><strong>Security check</strong>'
        . '<div class="captcha-challenge"><img data-captcha-image src="?page=captcha-image&amp;token=' . h($captcha['token'])
        . '" width="210" height="64" alt="Six-character CAPTCHA challenge">'
        . '<button class="text-button" type="button" data-captcha-refresh>Refresh image</button></div>'
        . '<span class="helper" data-captcha-status aria-live="polite">Enter the 6 characters shown in the image. Letters are not case-sensitive.</span>'
        . '<input type="hidden" name="captcha_token" value="' . h($captcha['token']) . '">'
        . '<label class="field"><span>Image text <b class="required">*</b></span>'
        . '<input name="captcha_answer" maxlength="6" minlength="6" required autocomplete="off">'
        . '</label></div>';
}

function render_layout(string $title, string $content, ?array $user, string $notice = ''): void
{
    $remaining = isset($_SESSION['last_activity'])
        ? max(0, IDLE_TIMEOUT_MINUTES * 60 - (time() - (int)$_SESSION['last_activity']))
        : 0;
    $lockRemaining = max(0, (int)($_SESSION['login_locked_until'] ?? 0) - time());
    $authScreen = !$user && in_array($title, ['Log-in', 'Register'], true);
    $authClass = $authScreen ? ' auth-layout auth-' . ($title === 'Register' ? 'register' : 'login') : '';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . ' · AgriAssist</title><link rel="stylesheet" href="assets/app.css"><script defer src="assets/app.js?v=' . h((string)filemtime(__DIR__ . '/assets/app.js')) . '"></script></head>'
        . '<body' . ($authScreen ? ' class="auth-screen"' : '') . ' data-idle-seconds="' . ($user ? (IDLE_TIMEOUT_MINUTES * 60) : 0) . '" data-idle-remaining="' . $remaining . '">'
        . ($title === 'Home' ? '' : '<div class="brand-name">AgriAssist</div>') . '<header class="site-header' . ($title === 'Home' ? ' public-home-header' : '') . '"><a class="brand" href="../../public/index.html"><span class="brand-mark"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M27.2 4.7C17.9 5.2 9.5 7.3 6 13.4c-2.6 4.5-.9 10.1 3.8 11.6 6.1 1.9 11.5-4 12.5-12.5-4.9 4.8-8.5 8.3-12.6 10.3C12.8 14.3 18.5 9.6 27.2 4.7Z" fill="currentColor"/></svg></span><span>AgriAssist<small>Rice farming support</small></span></a><nav>';
    if ($user) {
        echo '<a href="../../public/dashboard.html">Home</a>';
        if ($user['role'] === 'admin') {
            echo '<a href="?page=security">Security</a>';
        }
        echo '<form method="post" action="?page=logout" class="inline">' . csrf_field() . '<button class="nav-button" type="submit">Log-out</button></form>';
    } elseif ($title === 'Home') {
        echo '<a class="is-current" href="?page=public">Home</a><a href="../../public/identify.html">Identify</a><a href="../../public/pest-library.html">Library</a><a href="../../public/tips.html">Tips</a><a href="../../public/community.html">Community</a><a href="#about">About</a><a class="nav-login" href="?page=login">Login</a><a class="nav-register" href="?page=register">Register</a>';
    } else {
        echo '<a href="../../public/index.html">Home</a>';
        if ($title !== 'Register' && !($title === 'Log-in' && $lockRemaining > 0)) {
            echo '<a href="?page=register">Register</a>';
        } elseif ($title === 'Log-in' && $lockRemaining > 0) {
            echo '<span class="disabled-link" aria-disabled="true">Register</span>';
        }
        if ($title !== 'Log-in') {
            echo '<a href="?page=login">Log-in</a>';
        }
    }
    echo '</nav></header><main class="page' . $authClass . '">';
    if ($notice !== '') {
        echo '<div class="notice" role="status">' . h($notice) . '</div>';
    }
    if ($title === 'Log-in' && $lockRemaining > 0) {
        echo '<div class="notice notice-error" id="lockout-countdown" data-lock-seconds="' . $lockRemaining . '">Sign-in locked. Try again in <strong>' . $lockRemaining . '</strong> seconds.</div>';
    }
    if ($user && $remaining <= 60 && $remaining > 0) {
        echo '<div class="notice notice-info" id="idle-warning">Your session will expire in about one minute due to inactivity.</div>';
    } else {
        echo '<div class="notice notice-info hidden" id="idle-warning">Your session will expire soon.</div>';
    }
    echo $content;
    if ($authScreen) {
        $visualTitle = $title === 'Register' ? 'Empowering Farmers Through Technology' : 'Better Knowledge, Healthier Harvests';
        $visualText = $title === 'Register' ? 'Join the AgriAssist network of rice farmers.' : 'Login to continue to AgriAssist.';
        echo '<aside class="auth-visual"><div class="auth-visual-copy"><h2>' . h($visualTitle) . '</h2><span></span><p>' . h($visualText) . '</p></div></aside>';
    }
    echo '</main><footer>© 2026 AgriAssist. All rights reserved.</footer></body></html>';
}

$content = '';
$lockRemaining = max(0, (int)($_SESSION['login_locked_until'] ?? 0) - time());
switch ($page) {
    case 'home':
    case 'public':
        $homepageStats = [
            'farmers' => 0,
            'identifications' => 0,
            'pests' => 0,
            'community' => 0,
        ];
        $homepageAlert = null;
        try {
            $homepageStats['farmers'] = (int)db()->query("SELECT COUNT(*) FROM users WHERE email_verified = 1 AND role <> 'admin'")->fetchColumn();
            $homepageStats['identifications'] = (int)db()->query('SELECT COUNT(*) FROM identifications')->fetchColumn();
            $homepageStats['pests'] = (int)db()->query('SELECT COUNT(*) FROM pests WHERE is_active = 1')->fetchColumn();
            $homepageStats['community'] = (int)db()->query('SELECT COUNT(*) FROM community_posts')->fetchColumn();
            $homepageAlert = db()->query('SELECT title, content, severity, created_at FROM alerts WHERE is_active = 1 ORDER BY created_at DESC LIMIT 1')->fetch() ?: null;
        } catch (Throwable $error) {
            app_log('Unable to load public homepage data: ' . $error->getMessage());
            $notice = 'Some live homepage information is temporarily unavailable.';
        }
        $alertSeverity = strtoupper((string)($homepageAlert['severity'] ?? 'INFO'));
        $alertImage = '../../public/assets/images/pests/brown_planthopper%20(2).png';
        $content = '<div class="public-homepage">'
            . '<section class="public-hero">'
            . '<div class="public-hero-copy"><p class="eyebrow">AGRIASSIST · RICE FARMING SUPPORT</p>'
            . '<h1>AgriAssist: A Machine Learning-Based Rice Pest Identification and Community Agricultural Support</h1>'
            . '<p>Identify rice pests using AI, learn from expert tips, and connect with a farming community for healthier and higher yields.</p>'
            . '<div class="actions"><a class="button" href="?page=register">Get Started <span aria-hidden="true">→</span></a><a class="button secondary" href="../../public/identify.html"><span aria-hidden="true">▷</span> Watch Demo</a></div></div>'
            . '<div class="public-hero-visual" aria-label="AI-powered rice pest identification">'
            . '<img class="public-leaf-circle" src="../../public/assets/images/rice_leaf_closeup.png" alt="Healthy rice leaves">'
            . '<div class="public-pest-circle"><img src="../../public/assets/images/rice_pest_hero.png" alt="Rice pest on a leaf"><strong>AI-Powered Pest<br>Identification</strong></div>'
            . '</div></section>'
            . '<nav class="public-feature-strip" aria-label="AgriAssist services">'
            . '<a href="../../public/identify.html"><span aria-hidden="true">▣</span><strong>AI Pest Identification</strong></a>'
            . '<a href="../../public/tips.html"><span aria-hidden="true">♧</span><strong>Expert Farming Tips</strong></a>'
            . '<a href="../../public/community.html"><span aria-hidden="true">♟</span><strong>Active Community</strong></a>'
            . '<a href="../../public/alerts.html"><span aria-hidden="true">♧</span><strong>Pest Alerts</strong></a>'
            . '<a href="#about"><span aria-hidden="true">❧</span><strong>Sustainable Farming</strong></a></nav>'
            . '<section class="public-home-grid" id="about"><article class="public-about-card"><h2><span aria-hidden="true">❧</span> Why Use AgriAssist?</h2><div><p>A smart and community-driven platform that helps farmers detect rice pests early, access reliable agricultural knowledge, and make informed farming decisions.</p><ul><li>Fast &amp; Accurate Detection</li><li>Practical Farming Guidance</li><li>Community Knowledge Sharing</li></ul></div></article>'
            . '<article class="public-alert-card"><header><h2><span aria-hidden="true">♧</span> Latest Pest Alert</h2><span class="public-severity ' . h(strtolower($alertSeverity)) . '">' . h($alertSeverity) . '</span></header>';
        if ($homepageAlert) {
            $content .= '<div class="public-alert-body"><img src="' . h($alertImage) . '" alt=""><div><h3>' . h($homepageAlert['title']) . '</h3><p>' . h($homepageAlert['content']) . '</p></div><a href="../../public/alerts.html" aria-label="View all pest alerts">›</a></div>';
        } else {
            $content .= '<p class="public-empty">No active pest alerts are available right now.</p>';
        }
        $content .= '</article></section><section class="public-stat-strip" aria-label="AgriAssist statistics">'
            . '<div><span aria-hidden="true">♟</span><strong>' . h($homepageStats['farmers']) . '</strong><small>Registered Farmers</small></div>'
            . '<div><span aria-hidden="true">▣</span><strong>' . h($homepageStats['identifications']) . '</strong><small>Pest Identifications</small></div>'
            . '<div><span aria-hidden="true">▤</span><strong>' . h($homepageStats['pests']) . '</strong><small>Pest Library Entries</small></div>'
            . '<div><span aria-hidden="true">♧</span><strong>' . h($homepageStats['community']) . '</strong><small>Community Posts</small></div></section></div>';
        render_layout('Home', $content, $user, $notice);
        break;

    case 'register':
        $stages = array_combine(RICE_GROWTH_STAGES, RICE_GROWTH_STAGES);
        $pests = ['none' => 'None', 'unsure' => 'Not sure'];
        $questionOptions = [];
        foreach (SECURITY_QUESTION_IDS as $questionId) {
            $questionOptions[$questionId] = SECURITY_QUESTIONS[$questionId];
        }
        foreach (($pestOptions ?? []) as $pest) {
            $pests[$pest['slug']] = $pest['common_name'];
        }
        $content = '<section class="form-card wide"><a class="brand auth-brand" href="../../public/index.html"><span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M27.2 4.7C17.9 5.2 9.5 7.3 6 13.4c-2.6 4.5-.9 10.1 3.8 11.6 6.1 1.9 11.5-4 12.5-12.5-4.9 4.8-8.5 8.3-12.6 10.3C12.8 14.3 18.5 9.6 27.2 4.7Z" fill="currentColor"/></svg></span><span>AgriAssist</span></a><p class="eyebrow">CREATE AN ACCOUNT</p><h1>Create Your Account</h1><p>Join the AgriAssist network of rice farmers. Your account is activated after email verification.</p>'
            . (isset($errors['form']) ? '<div class="notice notice-error">' . h($errors['form']) . '</div>' : '')
            . '<form method="post">' . csrf_field()
            . '<div class="honeypot" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>'
            . '<div class="grid two">'
            . field('first_name', 'First Name', 'text', $errors, $old, ['maxlength' => NAME_MAX, 'autocomplete' => 'given-name'])
            . field('family_name', 'Family Name', 'text', $errors, $old, ['maxlength' => NAME_MAX, 'autocomplete' => 'family-name'])
            . field('username', 'Username', 'text', $errors, $old, ['maxlength' => USERNAME_MAX, 'minlength' => USERNAME_MIN, 'autocomplete' => 'username', 'data-username-check' => 'true'])
            . field('email', 'Email Address', 'email', $errors, $old, ['maxlength' => 100, 'autocomplete' => 'email'])
            . field('password', 'Password', 'password', $errors, $old, ['maxlength' => PASSWORD_MAX, 'minlength' => PASSWORD_MIN, 'autocomplete' => 'new-password'])
            . '<p id="password-strength" class="helper" aria-live="polite">Password strength: Weak</p>'
            . field('confirm_password', 'Re-enter Password', 'password', $errors, $old, ['maxlength' => PASSWORD_MAX, 'minlength' => PASSWORD_MIN, 'autocomplete' => 'new-password'])
            . field('location', 'Location', 'text', $errors, $old, ['maxlength' => 160])
            . '</div><p id="username-status" class="helper" aria-live="polite"></p>'
            . '<h2>Additional registration details</h2><div class="grid two">'
            . field('id_number', 'ID Number (xxxx-xxxx)', 'text', $errors, $old, ['placeholder' => 'xxxx-xxxx', 'maxlength' => 9, 'inputmode' => 'numeric'])
            . field('middle_name', 'Middle Name (optional)', 'text', $errors, $old, ['maxlength' => NAME_MAX])
            . field('name_extension', 'Name Extension (optional)', 'text', $errors, $old, ['maxlength' => NAME_MAX])
            . field('birthdate', 'Birthdate', 'date', $errors, $old, ['max' => date('Y-m-d', strtotime('-18 years'))])
            . field('house_street', 'House / Street', 'text', $errors, $old, ['maxlength' => 120])
            . field('barangay', 'Barangay', 'text', $errors, $old, ['maxlength' => 50])
            . field('city', 'City', 'text', $errors, $old, ['maxlength' => 50])
            . field('province', 'Province', 'text', $errors, $old, ['maxlength' => 50])
            . field('country', 'Country', 'text', $errors, $old, ['maxlength' => 50])
            . field('zip_code', 'ZIP Code', 'text', $errors, $old, ['maxlength' => 4, 'inputmode' => 'numeric'])
            . select_field('user_type', 'AgriAssist Role', ['Farmer' => 'Farmer', 'Agricultural Worker' => 'Agricultural Worker', 'Community Member' => 'Community Member'], $errors, $old)
            . field('farm_area_ha', 'Farm Area (hectares)', 'number', $errors, $old, ['step' => '0.0001', 'min' => '0.0001', 'max' => '999999.9999'])
            . field('rice_variety', 'Rice Variety', 'text', $errors, $old, ['maxlength' => 80])
            . select_field('rice_growth_stage', 'Current Rice Growth Stage', array_combine($stages, $stages), $errors, $old)
            . select_field('primary_pest_concern', 'Primary Pest Concern (optional)', $pests, $errors, $old, false)
            . '</div><h2>Authentication questions</h2><p>Select three different questions from the approved question bank. Answers are hashed and used only for password recovery.</p><div class="grid two">';
        for ($position = 1; $position <= 3; $position++) {
            $content .= select_field('question_' . $position, 'Security question ' . $position, $questionOptions, $errors, $old)
                . field('answer_' . $position, 'Answer ' . $position, 'text', $errors, $old, ['maxlength' => 50, 'autocomplete' => 'off']);
        }
        $content .= '</div><label class="check"><input type="checkbox" name="privacy_consent" value="1"' . (!empty($old['privacy_consent']) ? ' checked' : '') . ' required><span>I agree to the AgriAssist Privacy Notice. <b class="required">*</b></span></label>';
        if (isset($errors['privacy_consent'])) {
            $content .= '<small class="error">' . h($errors['privacy_consent']) . '</small>';
        }
        $content .= captcha_markup();
        if (isset($errors['captcha_answer'])) {
            $content .= '<small class="error">' . h($errors['captcha_answer']) . '</small>';
        }
        $content .= '<button class="button" type="submit">Create account</button></form><p class="auth-switch">Already have an account? <a href="?page=login">Login Here</a></p></section>';
        render_layout('Register', $content, $user, $notice);
        break;

    case 'login':
        if (!$user) {
            $content = '<section class="form-card"><a class="brand auth-brand" href="../../public/index.html"><span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M27.2 4.7C17.9 5.2 9.5 7.3 6 13.4c-2.6 4.5-.9 10.1 3.8 11.6 6.1 1.9 11.5-4 12.5-12.5-4.9 4.8-8.5 8.3-12.6 10.3C12.8 14.3 18.5 9.6 27.2 4.7Z" fill="currentColor"/></svg></span><span>AgriAssist</span></a><p class="eyebrow">WELCOME BACK</p><h1>Welcome Back!</h1><p>Login to continue to AgriAssist.</p>'
                . (isset($errors['form']) ? '<div class="notice notice-error">' . h($errors['form']) . '</div>' : '')
                . '<form method="post">' . csrf_field() . field('username', 'Email or Username', 'text', $errors, $old, ['autocomplete' => 'username'])
                . '<label class="field"><span>Password <b class="required">*</b></span><input id="login-password" name="password" type="password" required autocomplete="current-password"><button class="text-button" type="button" data-toggle-password="login-password">Show password</button></label>'
                . captcha_markup() . (isset($errors['captcha_answer']) ? '<small class="error">' . h($errors['captcha_answer']) . '</small>' : '')
                . '<button class="button" type="submit"' . ($lockRemaining > 0 ? ' disabled' : '') . '>Continue</button></form><p><a href="?page=forgot">Forgot Password?</a></p><p>' . ($lockRemaining > 0 ? '<span class="disabled-link" aria-disabled="true">Please register here</span>' : '<a href="?page=register">Please register here</a>') . '</p></section>';
        } else {
            $content = '<section class="form-card"><h1>You are signed in</h1><a class="button" href="../../public/dashboard.html">Go to dashboard</a></section>';
        }
        render_layout('Log-in', $content, $user, $notice);
        break;

    case 'verify':
        $pending = $_SESSION['pending_otp'] ?? [];
        $content = '<section class="form-card"><p class="eyebrow">ONE-TIME VERIFICATION</p><h1>Enter your six-digit code</h1><p>Codes expire after ' . OTP_EXPIRY_MINUTES . ' minutes, allow three attempts, and can be used once.</p>'
            . '<form method="post" action="?page=verify">' . csrf_field() . field('otp', 'Verification code', 'text', $errors, $old, ['maxlength' => 6, 'minlength' => 6, 'pattern' => '[0-9]{6}', 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code'])
            . '<button class="button" type="submit">Verify code</button></form>'
            . '<form method="post" action="?page=verify" class="resend">' . csrf_field() . '<button class="text-button" type="submit" name="resend_otp" value="1">Resend code</button></form>'
            . (isset($errors['otp']) ? '<small class="error">' . h($errors['otp']) . '</small>' : '') . '</section>';
        render_layout('Verify email', $content, $user, $notice);
        break;

    case 'forgot':
        if (($_SESSION['forgot_step'] ?? '') === 'answer') {
            $questionOptions = [];
            foreach (SECURITY_QUESTION_IDS as $questionId) {
                $questionOptions[$questionId] = SECURITY_QUESTIONS[$questionId];
            }
            $content = '<section class="form-card"><p class="eyebrow">ACCOUNT RECOVERY</p><h1>Verify your account</h1><p>Choose your registered question. Enter and repeat the answer exactly.</p><form method="post">' . csrf_field()
                . select_field('question_id', 'Choose the following question', $questionOptions, $errors, $old)
                . field('security_answer', 'Your Answer', 'password', $errors, $old, ['maxlength' => 50, 'autocomplete' => 'off'])
                . field('security_answer_confirm', 'Re-enter Answer', 'password', $errors, $old, ['maxlength' => 50, 'autocomplete' => 'off'])
                . '<button class="button" type="submit" name="check_answers" value="1">Continue</button></form></section>';
        } else {
            $content = '<section class="form-card"><p class="eyebrow">ACCOUNT RECOVERY</p><h1>Forgot Password</h1><p>Enter your registered username or email address. The same confirmation is shown whether or not an account matches.</p><form method="post">' . csrf_field()
                . field('username', 'Username or Email Address', 'text', $errors, $old, ['autocomplete' => 'username'])
                . captcha_markup() . (isset($errors['captcha_answer']) ? '<small class="error">' . h($errors['captcha_answer']) . '</small>' : '')
                . '<button class="button" type="submit" name="identify" value="1">Continue</button></form></section>';
        }
        render_layout('Forgot Password', $content, $user, $notice);
        break;

    case 'change':
        $currentField = $user ? field('current_password', 'Current Password', 'password', $errors, $old) : '';
        $content = '<section class="form-card"><p class="eyebrow">ACCOUNT SECURITY</p><h1>Change Password</h1><p>Choose a password you have not used in your last 3 passwords.</p><form method="post" action="?page=change">' . csrf_field()
            . $currentField . field('new_password', 'New Password', 'password', $errors, $old, ['minlength' => PASSWORD_MIN, 'maxlength' => PASSWORD_MAX])
            . field('confirm_password', 'Re-enter New Password', 'password', $errors, $old, ['minlength' => PASSWORD_MIN, 'maxlength' => PASSWORD_MAX])
            . '<button class="button" type="submit">Change password</button></form></section>';
        render_layout('Change Password', $content, $user, $notice);
        break;

    case 'dashboard':
        $owner = require_auth();
        $profileQuery = db()->prepare('SELECT id_number_encrypted, farm_area_ha, rice_variety, rice_growth_stage, primary_pest_concern, user_type, location FROM users WHERE id = :id LIMIT 1');
        $profileQuery->execute([':id' => (int)$owner['id']]);
        $profile = $profileQuery->fetch();
        $idNumber = $profile ? decrypt_id_number((string)$profile['id_number_encrypted']) : '';
        $pestName = 'None';
        if (!empty($profile['primary_pest_concern'])) {
            if (in_array($profile['primary_pest_concern'], ['none', 'unsure'], true)) {
                $pestName = $profile['primary_pest_concern'] === 'none' ? 'None' : 'Not sure';
            } else {
                $pestQuery = db()->prepare('SELECT common_name FROM pests WHERE slug = :slug LIMIT 1');
                $pestQuery->execute([':slug' => $profile['primary_pest_concern']]);
                $pestName = (string)($pestQuery->fetchColumn() ?: 'Not listed');
            }
        }
        $content = '<section class="welcome"><p class="eyebrow">AGRIASSIST ACCOUNT</p><h1>Welcome, ' . h($owner['first_name']) . '</h1><p>Your secure account is active. Profile details below are visible only to you.</p></section>'
            . '<section class="cards profile-grid"><article><h3>Farm profile</h3><dl><dt>Role</dt><dd>' . h($profile['user_type']) . '</dd><dt>Location</dt><dd>' . h($profile['location']) . '</dd><dt>Farm area</dt><dd>' . h($profile['farm_area_ha']) . ' ha</dd><dt>Rice variety</dt><dd>' . h($profile['rice_variety']) . '</dd><dt>Growth stage</dt><dd>' . h($profile['rice_growth_stage']) . '</dd><dt>Pest concern</dt><dd>' . h($pestName) . '</dd></dl></article>'
            . '<article><h3>Protected information</h3><p>ID Number: <strong>' . h($idNumber) . '</strong></p><p>Email: ' . h($owner['email']) . '</p><p>Encrypted at rest; decrypted only for your authenticated account.</p></article>'
            . '<article><h3>Account controls</h3><p><a href="?page=change">Change password</a></p><p><a href="?page=security">Security monitoring</a> (administrators only)</p></article></section>';
        render_layout('Dashboard', $content, $owner, $notice);
        break;

    case 'security':
        $owner = require_auth();
        if ($owner['role'] !== 'admin') {
            http_response_code(403);
            audit_event((int)$owner['id'], 'ADMIN_ACCESS_DENIED', (string)$owner['username'], 'Security monitoring access denied.');
            render_layout('Security Monitoring', '<section class="form-card"><h1>Access denied</h1><p>Administrator access is required.</p></section>', $owner, '');
            break;
        }
        audit_event((int)$owner['id'], 'ADMIN_VIEWED_DASHBOARD', (string)$owner['username']);

        $summaryQuery = db()->prepare(
            "SELECT
                COUNT(CASE WHEN event_type = 'LOGIN_SUCCESS' THEN 1 END) AS successful_logins,
                COUNT(CASE WHEN event_type = 'LOGIN_FAILED' THEN 1 END) AS failed_logins,
                COUNT(CASE WHEN event_type = 'OTP_SENT' THEN 1 END) AS otps_sent,
                COUNT(CASE WHEN event_type = 'OTP_FAILED' THEN 1 END) AS otps_failed,
                COUNT(CASE WHEN event_type = 'ALERT_EMAIL_SENT' THEN 1 END) AS alerts_sent
             FROM security_activity_log
             WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)"
        );
        $summaryQuery->execute();
        $summary = $summaryQuery->fetch();
        $lockedCount = (int)db()->query('SELECT COUNT(*) FROM users WHERE locked_until > UTC_TIMESTAMP()')->fetchColumn();
        $blockedCount = (int)db()->query('SELECT COUNT(*) FROM ip_blocks WHERE blocked_until > UTC_TIMESTAMP()')->fetchColumn();

        $hourQuery = db()->prepare(
            "SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') AS hour_utc, COUNT(*) AS failures
             FROM security_activity_log
             WHERE event_type = 'LOGIN_FAILED'
               AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
             GROUP BY hour_utc ORDER BY hour_utc"
        );
        $hourQuery->execute();
        $hourCounts = [];
        foreach ($hourQuery->fetchAll() as $row) {
            $hourCounts[(string)$row['hour_utc']] = (int)$row['failures'];
        }
        $maxFailures = max([1, ...array_values($hourCounts)]);

        $topIpQuery = db()->prepare(
            "SELECT l.ip_address, COUNT(*) AS failures,
                    CASE WHEN b.ip_address IS NULL THEN 0 ELSE 1 END AS is_blocked
             FROM security_activity_log l
             LEFT JOIN ip_blocks b
               ON b.ip_address = l.ip_address AND b.blocked_until > UTC_TIMESTAMP()
             WHERE l.created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
               AND l.event_type IN ('LOGIN_FAILED','PASSWORD_RECOVERY_FAILED')
             GROUP BY l.ip_address, b.ip_address
             ORDER BY failures DESC, l.ip_address ASC LIMIT 5"
        );
        $topIpQuery->execute();
        $topIps = $topIpQuery->fetchAll();

        $filters = [
            'from' => (string)($_GET['from'] ?? ''),
            'to' => (string)($_GET['to'] ?? ''),
            'event' => trim((string)($_GET['event'] ?? '')),
            'username' => trim((string)($_GET['username'] ?? '')),
            'ip' => trim((string)($_GET['ip'] ?? '')),
        ];
        foreach (['from', 'to'] as $dateKey) {
            if ($filters[$dateKey] !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $filters[$dateKey])
                || !checkdate((int)substr($filters[$dateKey], 5, 2), (int)substr($filters[$dateKey], 8, 2), (int)substr($filters[$dateKey], 0, 4)))) {
                $filters[$dateKey] = '';
                $notice = 'A date filter was invalid and has been ignored.';
            }
        }
        $eventTypesQuery = db()->prepare(
            'SELECT DISTINCT event_type FROM security_activity_log
             WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)
             ORDER BY event_type'
        );
        $eventTypesQuery->execute();
        $eventTypes = $eventTypesQuery->fetchAll(PDO::FETCH_COLUMN);

        $conditions = [];
        $parameters = [];
        if ($filters['from'] !== '') {
            $conditions[] = 'created_at >= :date_from';
            $parameters[':date_from'] = $filters['from'] . ' 00:00:00';
        }
        if ($filters['to'] !== '') {
            $conditions[] = 'created_at < DATE_ADD(:date_to, INTERVAL 1 DAY)';
            $parameters[':date_to'] = $filters['to'] . ' 00:00:00';
        }
        if ($filters['event'] !== '') {
            $conditions[] = 'event_type = :event_type';
            $parameters[':event_type'] = $filters['event'];
        }
        if ($filters['username'] !== '') {
            $conditions[] = 'username_typed = :username';
            $parameters[':username'] = mb_substr($filters['username'], 0, 150, 'UTF-8');
        }
        if ($filters['ip'] !== '') {
            $conditions[] = 'ip_address = :ip_address';
            $parameters[':ip_address'] = mb_substr($filters['ip'], 0, 64, 'UTF-8');
        }
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $eventsQuery = db()->prepare(
            'SELECT event_type, username_typed, ip_address, user_agent, details, created_at
             FROM security_activity_log ' . $where . ' ORDER BY id DESC LIMIT 50'
        );
        $eventsQuery->execute($parameters);
        $events = $eventsQuery->fetchAll();

        $flagsQuery = db()->prepare(
            'SELECT flag_type, target, details, created_at FROM security_flags ORDER BY id DESC LIMIT 50'
        );
        $flagsQuery->execute();
        $flags = $flagsQuery->fetchAll();

        $content = '<section class="welcome"><p class="eyebrow">ADMINISTRATOR ONLY · READ ONLY</p><h1>Security monitoring</h1><p>Actual database records from the last 24 hours and the monitoring script. This page provides no edit or delete controls.</p></section><section class="cards security-summary">';
        $cards = [
            'Successful log-ins (24h)' => (int)$summary['successful_logins'],
            'Failed log-ins (24h)' => (int)$summary['failed_logins'],
            'Accounts locked now' => $lockedCount,
            'IPs blocked now' => $blockedCount,
            'OTPs sent / failed (24h)' => (int)$summary['otps_sent'] . ' / ' . (int)$summary['otps_failed'],
            'Alert emails sent (24h)' => (int)$summary['alerts_sent'],
        ];
        foreach ($cards as $label => $value) {
            $content .= '<article><p>' . h($label) . '</p><strong class="metric">' . h($value) . '</strong></article>';
        }
        $content .= '</section><section class="table-card"><h2>Failed log-ins per hour (last 24 hours, UTC)</h2><div class="hour-chart">';
        $currentHour = (int)(floor(time() / 3600) * 3600);
        for ($offset = 23; $offset >= 0; $offset--) {
            $hour = $currentHour - ($offset * 3600);
            $key = gmdate('Y-m-d H:00:00', $hour);
            $count = $hourCounts[$key] ?? 0;
            $content .= '<div class="chart-row"><span>' . h(gmdate('m-d H:00', $hour)) . '</span><progress max="' . $maxFailures . '" value="' . $count . '" aria-label="' . h(gmdate('Y-m-d H:00', $hour) . ' UTC: ' . $count . ' failures') . '"></progress><b>' . $count . '</b></div>';
        }
        $content .= '</div></section><section class="table-card"><h2>Top IP addresses (failures in 24 hours)</h2><div class="table-scroll"><table><thead><tr><th>IP address</th><th>Failures</th><th>Currently blocked</th></tr></thead><tbody>';
        foreach ($topIps as $row) {
            $content .= '<tr><td>' . h($row['ip_address']) . '</td><td>' . (int)$row['failures'] . '</td><td>' . ((int)$row['is_blocked'] ? 'Yes' : 'No') . '</td></tr>';
        }
        if (!$topIps) {
            $content .= '<tr><td colspan="3">No failed authentication requests in this period.</td></tr>';
        }
        $content .= '</tbody></table></div></section><section class="table-card"><h2>Monitoring flags</h2><div class="table-scroll"><table><thead><tr><th>Time (UTC)</th><th>Type</th><th>Target</th><th>Details</th></tr></thead><tbody>';
        foreach ($flags as $flag) {
            $content .= '<tr><td>' . h($flag['created_at']) . '</td><td>' . h($flag['flag_type']) . '</td><td>' . h($flag['target']) . '</td><td>' . h($flag['details']) . '</td></tr>';
        }
        if (!$flags) {
            $content .= '<tr><td colspan="4">No monitoring flags recorded.</td></tr>';
        }
        $content .= '</tbody></table></div></section><section class="table-card"><h2>Recent events (latest 50)</h2><form method="get" class="monitor-filters"><input type="hidden" name="page" value="security">'
            . '<label class="field"><span>From (UTC)</span><input type="date" name="from" value="' . h($filters['from']) . '"></label>'
            . '<label class="field"><span>To (UTC)</span><input type="date" name="to" value="' . h($filters['to']) . '"></label>'
            . '<label class="field"><span>Event type</span><select name="event"><option value="">All events</option>';
        foreach ($eventTypes as $eventType) {
            $content .= '<option value="' . h($eventType) . '"' . ($filters['event'] === $eventType ? ' selected' : '') . '>' . h($eventType) . '</option>';
        }
        $content .= '</select></label><label class="field"><span>Username (exact)</span><input name="username" maxlength="150" value="' . h($filters['username']) . '"></label>'
            . '<label class="field"><span>IP address (exact)</span><input name="ip" maxlength="64" value="' . h($filters['ip']) . '"></label>'
            . '<button class="button" type="submit">Filter events</button><a class="button secondary" href="?page=security">Clear</a></form>'
            . '<div class="table-scroll"><table><thead><tr><th>Time (UTC)</th><th>Event</th><th>Username</th><th>IP</th><th>Browser / details</th></tr></thead><tbody>';
        foreach ($events as $event) {
            $content .= '<tr><td>' . h($event['created_at']) . '</td><td>' . h($event['event_type']) . '</td><td>' . h($event['username_typed']) . '</td><td>' . h($event['ip_address']) . '</td><td>' . h($event['user_agent'] . ' ' . $event['details']) . '</td></tr>';
        }
        if (!$events) {
            $content .= '<tr><td colspan="5">No security activity recorded.</td></tr>';
        }
        $content .= '</tbody></table></div></section>';
        render_layout('Security Monitoring', $content, $owner, $notice);
        break;
}
