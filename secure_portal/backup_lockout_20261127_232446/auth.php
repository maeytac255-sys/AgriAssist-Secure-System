<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

const OTP_ATTEMPT_LIMIT = 3;

function normalize_recovery_identifier(string $identifier): array
{
    $value = trim($identifier);
    $isEmail = $value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;

    return [
        'type' => $isEmail ? 'email' : 'username',
        'value' => $isEmail ? mb_strtolower($value, 'UTF-8') : $value,
        'is_private' => strpos($value, '@') !== false,
    ];
}

function find_recovery_account(PDO $pdo, string $identifier): ?array
{
    $normalized = normalize_recovery_identifier($identifier);
    if ($normalized['value'] === '') {
        return null;
    }

    $column = $normalized['type'] === 'email' ? 'email' : 'username';
    $query = $pdo->prepare(
        'SELECT id, username FROM users WHERE ' . $column . ' = :identifier AND email_verified = 1 LIMIT 1'
    );
    $query->execute([':identifier' => $normalized['value']]);
    $account = $query->fetch();

    return $account ?: null;
}

function recovery_answer_matches(string $answerHash, string $answer, string $confirmation): bool
{
    $normalizedAnswer = normalize_answer($answer);
    return $normalizedAnswer !== ''
        && $normalizedAnswer === normalize_answer($confirmation)
        && password_verify($normalizedAnswer, $answerHash);
}

function recovery_session_user_id(array $session): int
{
    if (($session['forgot_step'] ?? '') !== 'answer') {
        return 0;
    }

    $userId = (int)($session['forgot_user_id'] ?? 0);
    return $userId > 0 ? $userId : 0;
}

function secret_bytes(string $name): string
{
    global $config;
    $value = (string)($config['security'][$name] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/iD', $value)) {
        throw new RuntimeException('An application security key is not configured correctly.');
    }
    return hex2bin($value);
}

function encrypt_id_number(string $idNumber): string
{
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt(
        $idNumber,
        'aes-256-gcm',
        secret_bytes('encryption_key_hex'),
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );
    if ($cipher === false) {
        throw new RuntimeException('Sensitive data could not be encrypted.');
    }
    return $iv . $tag . $cipher;
}

function decrypt_id_number(string $encrypted): string
{
    if (strlen($encrypted) < 29) {
        throw new RuntimeException('Encrypted account data is invalid.');
    }
    $plain = openssl_decrypt(
        substr($encrypted, 28),
        'aes-256-gcm',
        secret_bytes('encryption_key_hex'),
        OPENSSL_RAW_DATA,
        substr($encrypted, 0, 12),
        substr($encrypted, 12, 16)
    );
    if ($plain === false) {
        throw new RuntimeException('Encrypted account data could not be read.');
    }
    return $plain;
}

function id_number_hash(string $idNumber): string
{
    return hash_hmac('sha256', $idNumber, secret_bytes('id_hash_key_hex'), true);
}

function validate_name(string $value, string $label, bool $required): ?string
{
    if ($value === '') {
        return $required ? $label . ' is required.' : null;
    }
    if (mb_strlen($value, 'UTF-8') > NAME_MAX) {
        return $label . ' must be no more than ' . NAME_MAX . ' characters.';
    }
    if (preg_match('/\d/u', $value)) {
        return 'Numbers are not allowed in ' . $label . '.';
    }
    if (preg_match('/  /u', $value)) {
        return 'Double space is not allowed in ' . $label . '.';
    }
    if (preg_match('/(.)\1\1/iu', $value)) {
        return 'Three consecutive identical letters are not allowed in ' . $label . '.';
    }
    if (!preg_match('/^\p{L}+(?: \p{L}+)*$/uD', $value)) {
        return 'Special characters are not allowed in ' . $label . '.';
    }
    $letters = preg_replace('/\s/u', '', $value);
    if ($letters !== mb_strtoupper($letters, 'UTF-8')) {
        if (!preg_match('/^\p{Lu}/u', $value)) {
            return 'First letter of your name must be capital.';
        }
        if ($letters === mb_strtoupper($letters, 'UTF-8')) {
            return 'Do not use all capital letters in ' . $label . '.';
        }
    } else {
        return 'Do not use all capital letters in ' . $label . '.';
    }
    return null;
}

function validate_registration(array $input): array
{
    $errors = [];
    $idNumber = trim((string)($input['id_number'] ?? ''));
    if ($idNumber === '') {
        $errors['id_number'] = 'ID Number is required.';
    } elseif (!preg_match('/^\d{4}-\d{4}$/D', $idNumber)) {
        $errors['id_number'] = 'ID Number must follow the format xxxx-xxxx.';
    }

    foreach ([
        'first_name' => ['First Name', true],
        'middle_name' => ['Middle Name', false],
        'family_name' => ['Family Name', true],
        'name_extension' => ['Name Extension', false],
    ] as $field => [$label, $required]) {
        $message = validate_name(trim((string)($input[$field] ?? '')), $label, $required);
        if ($message !== null) {
            $errors[$field] = $message;
        }
    }

    $birthdate = trim((string)($input['birthdate'] ?? ''));
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthdate);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (!$date || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))
        || $date->format('Y-m-d') !== $birthdate) {
        $errors['birthdate'] = 'Enter a valid birthdate.';
    } elseif ($date->diff(new DateTimeImmutable('today'))->y < 18) {
        $errors['birthdate'] = 'You must be at least 18 years old to register.';
    }

    foreach ([
        'house_street' => ['House/Street', 2, 120],
        'barangay' => ['Barangay', 2, 50],
        'city' => ['City', 2, 50],
        'province' => ['Province', 2, 50],
        'country' => ['Country', 2, 50],
    ] as $field => [$label, $minimum, $maximum]) {
        $rawValue = (string)($input[$field] ?? '');
        $value = trim($rawValue);
        if ($value === '') {
            $errors[$field] = $label . ' is required.';
        } elseif (mb_strlen($value, 'UTF-8') < $minimum || mb_strlen($value, 'UTF-8') > $maximum) {
            $errors[$field] = $label . ' must be ' . $minimum . '–' . $maximum . ' characters.';
        } elseif ($field === 'province'
            && ($rawValue !== $value
                || !preg_match('/^\p{Lu}\p{L}*(?: (?:del|de|la|los|\p{Lu}\p{L}*))*$/uD', $rawValue))) {
            $errors[$field] = 'Province must use title case and contain only letters and single spaces; lowercase connecting words del, de, la, and los are allowed.';
        } elseif (in_array($field, ['city', 'country'], true)
            && !preg_match('/^\p{Lu}\p{L}*(?: \p{Lu}\p{L}*)*$/uD', $value)) {
            $errors[$field] = $label . ' must use title case and contain only letters and single spaces.';
        }
    }
    $zip = trim((string)($input['zip_code'] ?? ''));
    if (!preg_match('/^\d{4}$/D', $zip)) {
        $errors['zip_code'] = 'ZIP Code must be exactly 4 digits.';
    }

    $email = mb_strtolower(trim((string)($input['email'] ?? '')), 'UTF-8');
    if ($email === '' || mb_strlen($email, 'UTF-8') > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || preg_match('/\s/', $email)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    $username = trim((string)($input['username'] ?? ''));
    if (strlen($username) < USERNAME_MIN || strlen($username) > USERNAME_MAX
        || !preg_match('/^[A-Za-z][A-Za-z0-9]*$/D', $username)) {
        $errors['username'] = 'Username must start with a letter and use only letters and numbers (' . USERNAME_MIN . '–' . USERNAME_MAX . ' characters).';
    }

    $password = (string)($input['password'] ?? '');
    $confirm = (string)($input['confirm_password'] ?? '');
    $strength = (int)preg_match('/[a-z]/', $password)
        + (int)preg_match('/[A-Z]/', $password)
        + (int)preg_match('/\d/', $password)
        + (int)preg_match('/[^A-Za-z0-9]/', $password);
    if (!validate_password_value($password) || $strength < 3) {
        $errors['password'] = 'Password must be 8–64 characters and include at least three of: lowercase, uppercase, number, and symbol.';
    }
    if ($confirm !== $password) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    $roles = ['Farmer', 'Agricultural Worker', 'Community Member'];
    if (!in_array((string)($input['user_type'] ?? ''), $roles, true)) {
        $errors['user_type'] = 'Select a valid user type.';
    }
    $location = trim((string)($input['location'] ?? ''));
    if (mb_strlen($location, 'UTF-8') < 2 || mb_strlen($location, 'UTF-8') > 160) {
        $errors['location'] = 'Location must be 2–160 characters.';
    }
    $errors = array_merge($errors, validate_agriassist_fields($input));

    $selectedQuestionIds = [];
    for ($position = 1; $position <= 3; $position++) {
        $questionId = (string)($input['question_' . $position] ?? '');
        if (!in_array($questionId, SECURITY_QUESTION_IDS, true)) {
            $errors['question_' . $position] = 'Choose a question from the approved question bank.';
        } elseif (in_array($questionId, $selectedQuestionIds, true)) {
            $errors['question_' . $position] = 'Select three different questions.';
        } else {
            $selectedQuestionIds[] = $questionId;
        }

        $answer = normalize_answer((string)($input['answer_' . $position] ?? ''));
        if (mb_strlen($answer, 'UTF-8') < 2 || mb_strlen($answer, 'UTF-8') > 50
            || !preg_match('/^\p{L}+(?: \p{L}+)*$/uD', $answer)) {
            $errors['answer_' . $position] = 'Security answers must be 2–50 letters and single spaces only.';
        }
    }
    if (empty($input['privacy_consent'])) {
        $errors['privacy_consent'] = 'You must agree to the Privacy Notice to register.';
    }
    return $errors;
}

function captcha_issue(): array
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($index = 0; $index < 6; $index++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    $challenge = bin2hex(random_bytes(24));
    $_SESSION['captcha'] = [
        'token' => $challenge,
        'answer_hash' => hash_hmac('sha256', $code, secret_bytes('captcha_hmac_key_hex')),
        'display_code' => $code,
        'expires_at' => time() + 300,
    ];
    return ['token' => $challenge];
}

function captcha_png(string $token): void
{
    if (ob_get_level() > 0) {
        ob_clean();
    }
    $challenge = $_SESSION['captcha'] ?? null;
    if (!is_array($challenge) || !hash_equals((string)$challenge['token'], $token)
        || (int)$challenge['expires_at'] < time()) {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        http_response_code(404);
        echo 'CAPTCHA challenge not found or expired.';
        return;
    }
    if (!function_exists('imagecreatetruecolor')) {
        app_log('CAPTCHA image requested while the PHP GD extension is unavailable.');
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        http_response_code(503);
        echo 'CAPTCHA image generation is unavailable.';
        return;
    }

    $image = imagecreatetruecolor(210, 64);
    $background = imagecolorallocate($image, 243, 248, 245);
    imagefilledrectangle($image, 0, 0, 209, 63, $background);
    $lineColors = [
        imagecolorallocate($image, 31, 122, 76),
        imagecolorallocate($image, 91, 114, 103),
        imagecolorallocate($image, 130, 160, 143),
    ];
    for ($index = 0; $index < 7; $index++) {
        imageline(
            $image,
            random_int(0, 209),
            random_int(0, 63),
            random_int(0, 209),
            random_int(0, 63),
            $lineColors[array_rand($lineColors)]
        );
    }
    for ($index = 0; $index < 180; $index++) {
        imagesetpixel($image, random_int(0, 209), random_int(0, 63), $lineColors[array_rand($lineColors)]);
    }

    $font = 'C:\\Windows\\Fonts\\arial.ttf';
    $characters = str_split((string)$challenge['display_code']);
    $ink = imagecolorallocate($image, 18, 56, 42);
    foreach ($characters as $index => $character) {
        $x = 16 + ($index * 31);
        $y = random_int(42, 52);
        $angle = random_int(-12, 12);
        if (function_exists('imagettftext') && is_file($font)) {
            imagettftext($image, 22, $angle, $x, $y, $ink, $font, $character);
        } else {
            imagestring($image, 5, $x + 5, random_int(21, 28), $character, $ink);
        }
    }

    ob_start();
    imagepng($image);
    $png = ob_get_clean();
    imagedestroy($image);
    if (!is_string($png) || substr($png, 0, 8) !== "\x89PNG\r\n\x1a\n") {
        app_log('CAPTCHA image generation did not produce a valid PNG response.');
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        http_response_code(500);
        echo 'CAPTCHA image generation failed.';
        return;
    }
    header('Content-Type: image/png');
    header('Content-Length: ' . strlen($png));
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo $png;
}

function captcha_verify(string $token, string $answer): bool
{
    $challenge = $_SESSION['captcha'] ?? null;
    unset($_SESSION['captcha']);
    if (!is_array($challenge) || !hash_equals((string)$challenge['token'], $token)
        || (int)$challenge['expires_at'] < time()) {
        return false;
    }
    $answerHash = hash_hmac('sha256', strtoupper(trim($answer)), secret_bytes('captcha_hmac_key_hex'));
    return hash_equals((string)$challenge['answer_hash'], $answerHash);
}

function smtp_send(string $recipient, string $subject, string $body): bool
{
    global $config;
    $settings = $config['smtp'] ?? [];
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)
        || empty($settings['host']) || empty($settings['username'])
        || empty($settings['password']) || empty($settings['from'])) {
        app_log('SMTP not configured or recipient invalid; notification not delivered.');
        return false;
    }
    $host = (string)$settings['host'];
    $port = (int)($settings['port'] ?? 587);
    $timeout = (int)($settings['timeout'] ?? 15);
    if ($timeout < 1 || $timeout > 60) {
        app_log('SMTP timeout is invalid; using 15 seconds.');
        $timeout = 15;
    }
    $security = (string)($settings['security'] ?? 'tls');
    if (!in_array($security, ['tls', 'ssl'], true)) {
        app_log('SMTP encryption mode is invalid; notification not delivered.');
        return false;
    }
    $transport = $security === 'ssl' ? 'ssl://' : 'tcp://';
    $socket = @stream_socket_client(
        $transport . $host . ':' . $port,
        $errorNumber,
        $errorText,
        $timeout,
        STREAM_CLIENT_CONNECT,
        stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]])
    );
    if (!$socket) {
        app_log('SMTP connection failed (' . $errorNumber . '): ' . $errorText);
        return false;
    }
    stream_set_timeout($socket, $timeout);
    $read = static function (array $expected, string $stage) use ($socket): bool {
        $response = '';
        do {
            $line = fgets($socket, 1024);
            if ($line === false) {
                $metadata = stream_get_meta_data($socket);
                app_log('SMTP ' . $stage . ' failed; no response'
                    . (!empty($metadata['timed_out']) ? ' before timeout.' : '.'));
                return false;
            }
            $response = $line;
        } while (isset($line[3]) && $line[3] === '-');
        $responseCode = (int)substr($response, 0, 3);
        if (!in_array($responseCode, $expected, true)) {
            app_log('SMTP ' . $stage . ' rejected; response code=' . $responseCode . '.');
            return false;
        }
        return true;
    };
    $command = static function (string $command, array $expected, string $stage) use ($socket, $read): bool {
        $written = fwrite($socket, $command . "\r\n");
        if ($written === false || $written === 0) {
            app_log('SMTP ' . $stage . ' failed; command write error.');
            return false;
        }
        return $read($expected, $stage);
    };
    try {
        if (!$read([220], 'greeting') || !$command('EHLO localhost', [250], 'EHLO')) {
            return false;
        }
        if ($security === 'tls') {
            if (!$command('STARTTLS', [220], 'STARTTLS')) {
                return false;
            }
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                app_log('SMTP TLS negotiation failed.');
                return false;
            }
            if (!$command('EHLO localhost', [250], 'EHLO after STARTTLS')) {
                return false;
            }
        }
        if (!$command('AUTH LOGIN', [334], 'AUTH LOGIN')
            || !$command(base64_encode((string)$settings['username']), [334], 'AUTH username')
            || !$command(base64_encode((string)$settings['password']), [235], 'AUTH password')) {
            return false;
        }
        $from = (string)$settings['from'];
        if (preg_match('/<([^<>]+)>/', $from, $match)) {
            $fromAddress = $match[1];
        } else {
            $fromAddress = $from;
        }
        if (!filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            app_log('SMTP sender address is invalid; notification not delivered.');
            return false;
        }
        if (!$command('MAIL FROM:<' . $fromAddress . '>', [250], 'MAIL FROM')
            || !$command('RCPT TO:<' . $recipient . '>', [250, 251], 'RCPT TO')
            || !$command('DATA', [354], 'DATA')) {
            return false;
        }
        $safeSubject = preg_replace('/[\r\n]+/', ' ', $subject);
        $safeFrom = str_replace(["\r", "\n"], '', $from);
        $message = 'From: ' . $safeFrom . "\r\n"
            . 'To: ' . $recipient . "\r\n"
            . 'Subject: ' . $safeSubject . "\r\n"
            . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
            . preg_replace('/^\./m', '..', $body);
        $written = fwrite($socket, $message . "\r\n.\r\n");
        if ($written === false || $written === 0 || !$read([250], 'message acceptance')) {
            return false;
        }
        $command('QUIT', [221], 'QUIT');
        return true;
    } catch (Throwable $error) {
        app_log('SMTP delivery failed with ' . get_class($error) . '.');
        return false;
    } finally {
        fclose($socket);
    }
}

function issue_otp(PDO $pdo, int $userId, string $purpose, string $email): string
{
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $pdo->beginTransaction();
    try {
        $userLock = $pdo->prepare('SELECT id FROM users WHERE id = :user_id FOR UPDATE');
        $userLock->execute([':user_id' => $userId]);
        if (!$userLock->fetchColumn()) {
            throw new RuntimeException('The account for this verification request is unavailable.');
        }

        $recent = $pdo->prepare(
            'SELECT created_at FROM user_otps WHERE user_id = :user_id AND purpose = :purpose ORDER BY id DESC LIMIT 1'
        );
        $recent->execute([':user_id' => $userId, ':purpose' => $purpose]);
        $last = $recent->fetchColumn();
        if ($last && strtotime((string)$last . ' UTC') > time() - 60) {
            $pdo->rollBack();
            return 'cooldown';
        }

        $consume = $pdo->prepare(
            'UPDATE user_otps SET used_at = UTC_TIMESTAMP() WHERE user_id = :user_id AND purpose = :purpose AND used_at IS NULL'
        );
        $consume->execute([':user_id' => $userId, ':purpose' => $purpose]);
        $insert = $pdo->prepare(
            'INSERT INTO user_otps (user_id, purpose, otp_hash, expires_at, created_at)
             VALUES (:user_id, :purpose, :otp_hash, DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . OTP_EXPIRY_MINUTES . ' MINUTE), UTC_TIMESTAMP())'
        );
        $insert->execute([
            ':user_id' => $userId,
            ':purpose' => $purpose,
            ':otp_hash' => password_hash($code, PASSWORD_DEFAULT),
        ]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }

    $delivered = smtp_send(
        $email,
        'Your AgriAssist verification code',
        'Your six-digit AgriAssist code is ' . $code . '. It expires in ' . OTP_EXPIRY_MINUTES
            . ' minutes and can be used once. If you did not request it, ignore this message.'
    );
    audit_event($userId, $delivered ? 'OTP_SENT' : 'OTP_EMAIL_FAILED', null, 'purpose=' . $purpose);
    return $delivered ? 'sent' : 'failed';
}

function verify_otp(PDO $pdo, int $userId, string $purpose, string $code): string
{
    $pdo->beginTransaction();
    try {
        $query = $pdo->prepare(
            'SELECT o.id, o.otp_hash, o.expires_at, o.attempts, o.used_at, o.expires_at <= UTC_TIMESTAMP() AS is_expired, u.username
             FROM user_otps o JOIN users u ON u.id = o.user_id
             WHERE o.user_id = :user_id AND o.purpose = :purpose
             ORDER BY o.id DESC LIMIT 1 FOR UPDATE'
        );
        $query->execute([':user_id' => $userId, ':purpose' => $purpose]);
        $otp = $query->fetch();
        if (!$otp) {
            $pdo->commit();
            $typedUsername = (string)($_SESSION['pending_otp']['username'] ?? $_SESSION['forgot_username'] ?? '');
            audit_event($userId > 0 ? $userId : null, 'OTP_FAILED', $typedUsername ?: null, 'purpose=' . $purpose . '; no challenge');
            return 'missing';
        }

        if ($otp['used_at'] !== null) {
            $pdo->commit();
            audit_event($userId, 'OTP_FAILED', (string)$otp['username'], 'purpose=' . $purpose . '; already used');
            return 'used';
        }
        if ((int)$otp['attempts'] >= OTP_ATTEMPT_LIMIT) {
            $expire = $pdo->prepare('UPDATE user_otps SET used_at = UTC_TIMESTAMP() WHERE id = :id AND used_at IS NULL');
            $expire->execute([':id' => $otp['id']]);
            $pdo->commit();
            audit_event($userId, 'OTP_FAILED', (string)$otp['username'], 'purpose=' . $purpose . '; attempt limit reached');
            return 'attempts_exceeded';
        }
        if ((int)$otp['is_expired'] === 1) {
            $expire = $pdo->prepare('UPDATE user_otps SET used_at = UTC_TIMESTAMP() WHERE id = :id AND used_at IS NULL');
            $expire->execute([':id' => $otp['id']]);
            $pdo->commit();
            audit_event($userId, 'OTP_FAILED', (string)$otp['username'], 'purpose=' . $purpose . '; expired');
            return 'expired';
        }

        if (!preg_match('/^\d{6}$/D', $code) || !password_verify($code, (string)$otp['otp_hash'])) {
            $attempts = (int)$otp['attempts'] + 1;
            $update = $pdo->prepare(
                'UPDATE user_otps
                 SET attempts = :attempts,
                     used_at = IF(:consume = 1, UTC_TIMESTAMP(), used_at)
                 WHERE id = :id AND used_at IS NULL'
            );
            $update->execute([
                ':attempts' => $attempts,
                ':consume' => $attempts >= OTP_ATTEMPT_LIMIT ? 1 : 0,
                ':id' => $otp['id'],
            ]);
            $pdo->commit();
            audit_event($userId, 'OTP_FAILED', (string)$otp['username'], 'purpose=' . $purpose);
            return $attempts >= OTP_ATTEMPT_LIMIT ? 'attempts_exceeded' : 'invalid';
        }

        $update = $pdo->prepare(
            'UPDATE user_otps SET used_at = UTC_TIMESTAMP()
             WHERE id = :id AND used_at IS NULL AND attempts < :attempt_limit AND expires_at > UTC_TIMESTAMP()'
        );
        $update->execute([':id' => $otp['id'], ':attempt_limit' => OTP_ATTEMPT_LIMIT]);
        if ($update->rowCount() !== 1) {
            $pdo->commit();
            return 'used';
        }
        if ($purpose === 'register') {
            $activate = $pdo->prepare('UPDATE users SET email_verified = 1 WHERE id = :user_id');
            $activate->execute([':user_id' => $userId]);
        }
        $pdo->commit();
        audit_event($userId, 'OTP_VERIFIED', null, 'purpose=' . $purpose);
        return 'verified';
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function ip_is_blocked(PDO $pdo): bool
{
    $query = $pdo->prepare('SELECT blocked_until FROM ip_blocks WHERE ip_address = :ip LIMIT 1');
    $query->execute([':ip' => client_ip()]);
    $until = $query->fetchColumn();
    if (!$until) {
        return false;
    }
    if (strtotime((string)$until . ' UTC') <= time()) {
        $delete = $pdo->prepare('DELETE FROM ip_blocks WHERE ip_address = :ip');
        $delete->execute([':ip' => client_ip()]);
        return false;
    }
    return true;
}

function record_auth_failure(PDO $pdo, ?array $user, string $username, string $event = 'LOGIN_FAILED'): int
{
    $failures = $user ? (int)$user['failed_attempts'] + 1 : 0;
    audit_event($user ? (int)$user['id'] : null, $event, $username, 'Consecutive authentication failure.');
    if ($user) {
        $duration = lockout_seconds($failures);
        $lockedUntil = $duration > 0 ? gmdate('Y-m-d H:i:s', time() + $duration) : null;
        $update = $pdo->prepare(
            'UPDATE users SET failed_attempts = :failures, locked_until = :locked_until WHERE id = :id'
        );
        $update->execute([
            ':failures' => $failures,
            ':locked_until' => $lockedUntil,
            ':id' => $user['id'],
        ]);
        if (in_array($failures, [3, 6, 9], true)) {
            $tier = (int)($failures / 3);
            audit_event((int)$user['id'], 'LOCKOUT_TIER_' . $tier, $username, 'seconds=' . $duration);
            $sent = smtp_send(
                (string)$user['email'],
                'Failed sign-in attempts on your account',
                'Your account reached lockout tier ' . (int)($failures / 3) . ' after '
                    . $failures . ' failed attempts at ' . date('Y-m-d H:i:s T')
                    . '. IP: ' . client_ip() . "\nDevice: "
                    . (string)($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown')
                    . "\nIf this was not you, reset your password now: "
                    . (string)($GLOBALS['config']['app']['base_url'] ?? '') . '/?page=forgot'
            );
            audit_event((int)$user['id'], $sent ? 'ALERT_EMAIL_SENT' : 'ALERT_EMAIL_FAILED', $username);
        }
    }
    $_SESSION['login_failure_count'] = (int)($_SESSION['login_failure_count'] ?? 0) + 1;
    $count = $pdo->prepare(
        "SELECT COUNT(*) FROM security_activity_log
         WHERE ip_address = :ip
           AND event_type IN ('LOGIN_FAILED','PASSWORD_RECOVERY_FAILED')
           AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL " . IP_BLOCK_WINDOW_MINUTES . " MINUTE)"
    );
    $count->execute([':ip' => client_ip()]);
    if ((int)$count->fetchColumn() >= IP_BLOCK_THRESHOLD) {
        $block = $pdo->prepare(
            'INSERT INTO ip_blocks (ip_address, blocked_until, updated_at)
             VALUES (:ip, DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . IP_BLOCK_DURATION_MINUTES . ' MINUTE), UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE blocked_until = VALUES(blocked_until), updated_at = UTC_TIMESTAMP()'
        );
        $block->execute([':ip' => client_ip()]);
        audit_event($user ? (int)$user['id'] : null, 'IP_BLOCKED', $username, 'IP reached seeded failure threshold.');
    }
    return $failures;
}

function current_password_is_recent(PDO $pdo, int $userId, string $candidate): bool
{
    $query = $pdo->prepare(
        'SELECT password_hash FROM password_history WHERE user_id = :user_id ORDER BY created_at DESC, id DESC LIMIT 3'
    );
    $query->execute([':user_id' => $userId]);
    foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $hash) {
        if (password_verify($candidate, (string)$hash)) {
            return true;
        }
    }
    return false;
}

function save_new_password(PDO $pdo, array $user, string $password): void
{
    if (!validate_password_value($password)) {
        throw new RuntimeException('Password must be 8–64 characters.');
    }
    if (current_password_is_recent($pdo, (int)$user['id'], $password)) {
        throw new RuntimeException('You cannot reuse any of your last 3 passwords.');
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $pdo->beginTransaction();
    try {
        $update = $pdo->prepare(
            'UPDATE users SET password_hash = :password_hash, failed_attempts = 0, locked_until = NULL WHERE id = :id'
        );
        $update->execute([':password_hash' => $hash, ':id' => $user['id']]);
        $insert = $pdo->prepare(
            'INSERT INTO password_history (user_id, password_hash, created_at)
             VALUES (:user_id, :password_hash, UTC_TIMESTAMP())'
        );
        $insert->execute([':user_id' => $user['id'], ':password_hash' => $hash]);
        $trim = $pdo->prepare(
            'DELETE FROM password_history WHERE user_id = :user_id
             AND id NOT IN (SELECT id FROM (SELECT id FROM password_history WHERE user_id = :user_id2 ORDER BY created_at DESC, id DESC LIMIT 3) recent)'
        );
        $trim->execute([':user_id' => $user['id'], ':user_id2' => $user['id']]);
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
    audit_event((int)$user['id'], 'PASSWORD_CHANGED', (string)$user['username']);
    $sent = smtp_send((string)$user['email'], 'Your password was changed', 'Your AgriAssist password was changed at ' . date('Y-m-d H:i:s T') . '. If this was not you, use Forgot Password immediately.');
    audit_event((int)$user['id'], $sent ? 'ALERT_EMAIL_SENT' : 'ALERT_EMAIL_FAILED', (string)$user['username'], 'password_changed');
}
