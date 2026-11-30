<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/auth.php';

$registration = [
    'id_number' => '1234-5678',
    'first_name' => 'Test',
    'middle_name' => '',
    'family_name' => 'Farmer',
    'name_extension' => '',
    'birthdate' => '2000-01-01',
    'house_street' => '123 Test Street',
    'barangay' => 'Test Barangay',
    'city' => 'Manila',
    'province' => 'Manila',
    'country' => 'Philippines',
    'zip_code' => '1000',
    'email' => 'province-test@example.com',
    'username' => 'Farmer123',
    'password' => 'Abc123!x',
    'confirm_password' => 'Abc123!x',
    'user_type' => 'Farmer',
    'location' => 'Test Farm',
    'farm_area_ha' => '1.0000',
    'rice_variety' => 'NSIC 123',
    'rice_growth_stage' => 'Tillering',
    'primary_pest_concern' => 'none',
    'question_1' => 'q1',
    'answer_1' => 'Blue Bird',
    'question_2' => 'q4',
    'answer_2' => 'Green Field',
    'question_3' => 'q8',
    'answer_3' => 'Rice Plant',
    'privacy_consent' => '1',
];

$tests = 0;
$failures = [];
$assert = static function (bool $condition, string $message) use (&$tests, &$failures): void {
    $tests++;
    if (!$condition) {
        $failures[] = $message;
    }
};

$assert(validate_registration($registration) === [], 'Valid registration baseline');
foreach ([
    'Agusan del Norte',
    'Davao de Oro',
    'La Union',
    'Maguindanao del Norte',
    'San Pedro de los Santos',
    'Negros Occidental',
] as $province) {
    $registration['province'] = $province;
    $assert(!isset(validate_registration($registration)['province']), $province . ' is accepted');
}
foreach ([
    'Agusan  del Norte',
    ' Agusan del Norte',
    'Agusan del Norte ',
    "Agusan del Norte\n",
    'Agusan del Norte 2',
    'Davao-de-Oro',
] as $province) {
    $registration['province'] = $province;
    $assert(isset(validate_registration($registration)['province']), 'Invalid province format is rejected');
}

printf("Province validation checks: %d; failed: %d\n", $tests, count($failures));
foreach ($failures as $failure) {
    fwrite(STDERR, 'FAIL: ' . $failure . PHP_EOL);
}
exit($failures ? 1 : 0);
