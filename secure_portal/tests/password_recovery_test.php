<?php
declare(strict_types=1);

$configPath = getenv('AGRIA_CONFIG_FILE');
if (!$configPath || !is_file($configPath)) {
    fwrite(STDERR, "Set AGRIA_CONFIG_FILE to the active external configuration file before running these tests.\n");
    exit(2);
}

require_once dirname(__DIR__) . '/src/auth.php';

$tests = 0;
$failures = [];
$assert = static function (bool $condition, string $message) use (&$tests, &$failures): void {
    $tests++;
    if (!$condition) {
        $failures[] = $message;
    }
};

$username = normalize_recovery_identifier('  Farmer123  ');
$assert($username['type'] === 'username' && $username['value'] === 'Farmer123', 'Username is trimmed');

$email = normalize_recovery_identifier('  TEST.USER@EXAMPLE.COM  ');
$assert($email['type'] === 'email' && $email['value'] === 'test.user@example.com', 'Email is trimmed and case-normalized');
$assert($email['is_private'], 'Email identifier is marked private for audit logging');

$answerHash = password_hash(normalize_answer('Blue Bird'), PASSWORD_DEFAULT);
$assert(recovery_answer_matches($answerHash, ' BLUE   BIRD ', 'blue bird'), 'Correct normalized recovery answer is accepted');
$assert(!recovery_answer_matches($answerHash, 'Green Field', 'Green Field'), 'Incorrect recovery answer is rejected');
$assert(!recovery_answer_matches($answerHash, 'Blue Bird', 'Green Field'), 'Mismatched confirmation is rejected');

$assert(
    recovery_session_user_id(['forgot_step' => 'answer', 'forgot_user_id' => 42]) === 42,
    'Active recovery session retains its identified user'
);
$assert(
    recovery_session_user_id(['forgot_step' => 'answer', 'forgot_user_id' => 0]) === 0,
    'Stale recovery session with no identified user is rejected'
);
$assert(
    recovery_session_user_id(['forgot_step' => 'otp', 'forgot_user_id' => 42]) === 0,
    'Recovery answer checks require the answer step'
);

$recoveryIdentifier = getenv('AGRIA_RECOVERY_TEST_IDENTIFIER');
if ($recoveryIdentifier !== false && $recoveryIdentifier !== '') {
    $pdo = db();
    $accountByIdentifier = find_recovery_account($pdo, $recoveryIdentifier);
    $assert($accountByIdentifier !== null, 'Configured username or email resolves to an eligible account');
    if ($accountByIdentifier) {
        $accountByUsername = find_recovery_account($pdo, (string)$accountByIdentifier['username']);
        $assert(
            $accountByUsername !== null && (int)$accountByUsername['id'] === (int)$accountByIdentifier['id'],
            'Username and email resolve to the same account'
        );
    }
}

printf("Password recovery helper checks: %d; failed: %d\n", $tests, count($failures));
foreach ($failures as $failure) {
    fwrite(STDERR, 'FAIL: ' . $failure . PHP_EOL);
}
exit($failures ? 1 : 0);
