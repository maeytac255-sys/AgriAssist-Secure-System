<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/lab_bootstrap.php';

$commonPasswords = [
    '1234', '12345', '123456', '12345678', 'password', 'password123',
    'admin', 'admin123', 'admin1234', 'qwerty', 'welcome', 'student', 'student123',
];
fwrite(STDOUT, "This creates or resets only the dedicated local test account admin12.\n");
fwrite(STDOUT, "Enter one of the 13 common lab passwords: ");
$password = trim((string)fgets(STDIN));
if (!in_array($password, $commonPasswords, true)) {
    fwrite(STDERR, "Password must be one of the 13 lab-only common passwords.\n");
    exit(2);
}
$pdo = lab_db();
$statement = $pdo->prepare(
    'INSERT INTO lab_users (username, password_hash, failed_attempts, locked_until)
     VALUES (\'admin12\', :password_hash, 0, NULL)
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), failed_attempts = 0, locked_until = NULL'
);
$statement->execute([':password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
fwrite(STDOUT, "Dedicated test account is ready. Password stored as a hash.\n");
