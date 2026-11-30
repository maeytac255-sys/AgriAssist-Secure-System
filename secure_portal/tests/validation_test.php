<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/core.php';

$tests = 0;
$failures = [];
$assert = static function (bool $condition, string $message) use (&$tests, &$failures): void {
    $tests++;
    if (!$condition) {
        $failures[] = $message;
    }
};

$assert(USERNAME_MIN === 6 && USERNAME_MAX === 18, 'Seeded username limits');
$assert(PASSWORD_MIN === 11 && PASSWORD_MAX === 64, 'Seeded password limits');
$assert(FORGOT_AFTER_FAILURES === 2, 'Forgot Password threshold');
$assert(lockout_seconds(3) === 21, 'Lockout tier 1');
$assert(lockout_seconds(6) === 42, 'Lockout tier 2');
$assert(lockout_seconds(9) === 84, 'Lockout tier 3');
$assert(lockout_seconds(4) === 0 && lockout_seconds(5) === 0, 'No repeated tier-1 lockout');
$assert(lockout_seconds(7) === 0 && lockout_seconds(8) === 0, 'No repeated tier-2 lockout');
$assert(lockout_seconds(10) === 0, 'Lockout tiers are applied only at seeded thresholds');
$assert(OTP_EXPIRY_MINUTES === 4, 'Seeded OTP expiry');
$assert(IDLE_TIMEOUT_MINUTES === 6, 'Seeded idle timeout');
$assert(IP_BLOCK_THRESHOLD === 15, 'Seeded IP threshold');
$assert(SECURITY_QUESTION_IDS === ['q8', 'q3', 'q5'], 'Seeded authentication questions');

$valid = [
    'farm_area_ha' => '1.2500',
    'rice_variety' => 'NSIC Rc 222',
    'rice_growth_stage' => 'Tillering',
    'primary_pest_concern' => 'brown-planthopper',
];
$assert(validate_agriassist_fields($valid) === [], 'Valid AgriAssist fields');
$invalid = validate_agriassist_fields([
    'farm_area_ha' => '0',
    'rice_variety' => 'bad__value',
    'rice_growth_stage' => 'Invalid stage',
    'primary_pest_concern' => 'not-in-catalog',
]);
$assert(($invalid['farm_area_ha'] ?? '') === 'Farm area must be a positive number with up to 4 decimal places.', 'Farm area validation');
$assert(($invalid['rice_variety'] ?? '') === 'Rice variety must be 2–80 characters and contain only letters, numbers, spaces, apostrophes, or hyphens.', 'Rice variety validation');
$assert(($invalid['rice_growth_stage'] ?? '') === 'Select a valid rice growth stage.', 'Growth stage validation');
$assert(($invalid['primary_pest_concern'] ?? '') === 'Select a pest from the AgriAssist pest list, or leave this optional field blank.', 'Pest concern validation');

printf("Validation checks: %d; failed: %d\n", $tests, count($failures));
foreach ($failures as $failure) {
    fwrite(STDERR, "FAIL: " . $failure . PHP_EOL);
}
exit($failures ? 1 : 0);
