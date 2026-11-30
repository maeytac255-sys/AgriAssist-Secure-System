<?php
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'it107_secure_system',
        'user' => 'it107_app',
        'password' => 'REPLACE_WITH_A_DATABASE_PASSWORD',
    ],
    'security' => [
        'encryption_key_hex' => 'REPLACE_WITH_64_HEX_CHARACTERS',
        'id_hash_key_hex' => 'REPLACE_WITH_A_DIFFERENT_64_HEX_CHARACTERS',
        'captcha_hmac_key_hex' => 'REPLACE_WITH_A_THIRD_DIFFERENT_64_HEX_CHARACTERS',
    ],
    'smtp' => [
        'host' => 'smtp.example.com',
        'port' => 587,
        'timeout' => 15,
        'username' => 'smtp-user@example.com',
        'password' => 'REPLACE_WITH_SMTP_PASSWORD',
        'from' => 'AgriAssist Security <no-reply@example.com>',
        'security' => 'tls',
    ],
    'app' => [
        'base_url' => 'http://localhost/IT107_Secure_System_Final/secure_portal/public',
    ],
    'inference' => [
        'url' => 'http://127.0.0.1:8001/predict',
        'token' => 'REPLACE_WITH_A_RANDOM_64_HEX_CHARACTER_TOKEN',
    ],
];
