<?php
declare(strict_types=1);

const IT107_D1 = 6;
const IT107_D2 = 7;
const USERNAME_MIN = 6;
const USERNAME_MAX = 20;
const PASSWORD_MIN = 8;
const PASSWORD_MAX = 64;
const NAME_MAX = 50;
const FORGOT_AFTER_FAILURES = 2;
const LOCKOUT_TIER_1 = 15;
const LOCKOUT_TIER_2 = 30;
const LOCKOUT_TIER_3 = 60;
const OTP_EXPIRY_MINUTES = 4;
const IDLE_TIMEOUT_MINUTES = 15;
const IP_BLOCK_THRESHOLD = 10;
const IP_BLOCK_WINDOW_MINUTES = 10;
const IP_BLOCK_DURATION_MINUTES = 10;
const SECURITY_QUESTION_IDS = ['q1', 'q2', 'q3', 'q4', 'q5', 'q6', 'q7', 'q8'];

const SECURITY_QUESTIONS = [
    'q1' => 'What was the name of your first pet?',
    'q2' => 'Who was your best friend in elementary school?',
    'q3' => 'Who was your favorite teacher in high school?',
    'q4' => 'What is your mother’s maiden first name?',
    'q5' => 'What street did you live on in Grade 1?',
    'q6' => 'What was the first song you learned by heart?',
    'q7' => 'What was the name of your elementary school?',
    'q8' => 'What dish did you cook for the first time?',
];

const RICE_GROWTH_STAGES = [
    'Seedling',
    'Tillering',
    'Panicle initiation',
    'Booting',
    'Flowering',
    'Grain filling',
    'Maturity',
    'Not currently planted',
];

const AGRIASSIST_PESTS = [
    'brown-planthopper',
    'green-leafhopper',
    'leaf-folder',
    'rice-bug',
    'stem-borer',
    'whorl-maggot',
];

function lockout_seconds(int $failures): int
{
    if ($failures === 9) {
        return LOCKOUT_TIER_3;
    }
    if ($failures === 6) {
        return LOCKOUT_TIER_2;
    }
    if ($failures === 3) {
        return LOCKOUT_TIER_1;
    }
    return 0;
}

function validate_agriassist_fields(array $input): array
{
    $errors = [];
    $area = trim((string)($input['farm_area_ha'] ?? ''));
    if ($area === '') {
        $errors['farm_area_ha'] = 'Farm area is required.';
    } elseif (!preg_match('/^\d{1,6}(?:\.\d{1,4})?$/D', $area)
        || (float)$area <= 0
        || (float)$area > 999999.9999) {
        $errors['farm_area_ha'] = 'Farm area must be a positive number with up to 4 decimal places.';
    }

    $variety = trim((string)($input['rice_variety'] ?? ''));
    if ($variety === '') {
        $errors['rice_variety'] = 'Rice variety is required.';
    } elseif (mb_strlen($variety, 'UTF-8') < 2
        || mb_strlen($variety, 'UTF-8') > 80
        || !preg_match('/^[\p{L}\p{N}]+(?:[ \'-][\p{L}\p{N}]+)*$/uD', $variety)) {
        $errors['rice_variety'] = 'Rice variety must be 2–80 characters and contain only letters, numbers, spaces, apostrophes, or hyphens.';
    }

    $stage = trim((string)($input['rice_growth_stage'] ?? ''));
    if (!in_array($stage, RICE_GROWTH_STAGES, true)) {
        $errors['rice_growth_stage'] = 'Select a valid rice growth stage.';
    }

    $concern = trim((string)($input['primary_pest_concern'] ?? ''));
    if ($concern !== '' && !in_array($concern, array_merge(AGRIASSIST_PESTS, ['none', 'unsure']), true)) {
        $errors['primary_pest_concern'] = 'Select a pest from the AgriAssist pest list, or leave this optional field blank.';
    }
    return $errors;
}

function validate_password_value(string $password): bool
{
    return strlen($password) >= PASSWORD_MIN && strlen($password) <= PASSWORD_MAX;
}

function normalize_answer(string $answer): string
{
    return mb_strtolower(preg_replace('/\s+/u', ' ', trim($answer)), 'UTF-8');
}
