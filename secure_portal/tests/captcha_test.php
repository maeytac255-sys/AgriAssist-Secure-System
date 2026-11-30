<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/auth.php';

$tests = 0;
$failures = [];
$assert = static function (bool $condition, string $message) use (&$tests, &$failures): void {
    $tests++;
    if (!$condition) {
        $failures[] = $message;
    }
};

$challenge = captcha_issue();
$answer = (string)$_SESSION['captcha']['display_code'];
$assert((bool)preg_match('/^[A-Z2-9]{6}$/D', $answer), 'CAPTCHA is six allowed characters');
$assert(captcha_verify((string)$challenge['token'], strtolower($answer)), 'CAPTCHA answer is case-insensitive');
$assert(!captcha_verify((string)$challenge['token'], $answer), 'CAPTCHA cannot be reused');

$expired = captcha_issue();
$_SESSION['captcha']['expires_at'] = time() - 1;
$assert(!captcha_verify((string)$expired['token'], (string)$_SESSION['captcha']['display_code']), 'Expired CAPTCHA is rejected');

$wrong = captcha_issue();
$correctAnswer = (string)$_SESSION['captcha']['display_code'];
$assert(!captcha_verify((string)$wrong['token'], 'WRONG0'), 'Incorrect CAPTCHA is rejected');
$assert(!captcha_verify((string)$wrong['token'], $correctAnswer), 'Incorrect CAPTCHA attempt consumes its challenge');

printf("CAPTCHA checks: %d; failed: %d\n", $tests, count($failures));
foreach ($failures as $failure) {
    fwrite(STDERR, "FAIL: " . $failure . PHP_EOL);
}
exit($failures ? 1 : 0);
