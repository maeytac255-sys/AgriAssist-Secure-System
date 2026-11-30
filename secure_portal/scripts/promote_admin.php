<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc !== 2 || trim($argv[1]) === '') {
    fwrite(STDERR, "Usage: php promote_admin.php <verified-username>\n");
    exit(2);
}

require_once dirname(__DIR__) . '/src/bootstrap.php';
$pdo = db();
$query = $pdo->prepare('UPDATE users SET role = \'admin\' WHERE username = :username AND email_verified = 1');
$query->execute([':username' => trim($argv[1])]);
if ($query->rowCount() !== 1) {
    fwrite(STDERR, "No verified account was promoted. Check the username and email verification status.\n");
    exit(1);
}
audit_event(null, 'ADMIN_ROLE_GRANTED', trim($argv[1]), 'Administrator promotion executed from CLI.');
fwrite(STDOUT, "Verified account promoted to administrator.\n");
