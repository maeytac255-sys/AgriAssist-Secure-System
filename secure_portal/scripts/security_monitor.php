<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/src/bootstrap.php';

$hours = 24;
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--hours=(\d+)$/D', $argument, $match)) {
        $hours = (int)$match[1];
    }
}
if ($hours < 1 || $hours > 168) {
    fwrite(STDERR, "Usage: php security_monitor.php [--hours=1..168]\n");
    exit(2);
}

$pdo = db();
$insert = $pdo->prepare(
    'INSERT INTO security_flags (flag_type, target, details, created_at)
     VALUES (:type, :target, :details, UTC_TIMESTAMP())'
);
$existing = $pdo->prepare(
    'SELECT id FROM security_flags
     WHERE flag_type = :type AND target = :target
       AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)
     LIMIT 1'
);
$newFlags = [];
$recordFlag = static function (string $type, string $target, string $details) use ($existing, $insert, &$newFlags): void {
    $existing->execute([':type' => $type, ':target' => $target]);
    if ($existing->fetchColumn()) {
        return;
    }
    $insert->execute([':type' => $type, ':target' => $target, ':details' => $details]);
    $newFlags[] = [$type, $target];
};

$ipQuery = $pdo->prepare(
    "SELECT ip_address, COUNT(*) AS failures, MIN(created_at) AS first_seen, MAX(created_at) AS last_seen
     FROM security_activity_log
     WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL :hours HOUR)
       AND event_type IN ('LOGIN_FAILED','PASSWORD_RECOVERY_FAILED')
     GROUP BY ip_address
     HAVING COUNT(*) >= :threshold"
);
$ipQuery->bindValue(':hours', $hours, PDO::PARAM_INT);
$ipQuery->bindValue(':threshold', IP_BLOCK_THRESHOLD, PDO::PARAM_INT);
$ipQuery->execute();
foreach ($ipQuery->fetchAll() as $row) {
    $recordFlag(
        'IP_OVER_THRESHOLD',
        (string)$row['ip_address'],
        'Failures=' . (int)$row['failures'] . '; first=' . $row['first_seen'] . '; last=' . $row['last_seen']
    );
}

$accountQuery = $pdo->prepare(
    "SELECT username_typed, COUNT(*) AS failures, COUNT(DISTINCT ip_address) AS source_ips
     FROM security_activity_log
     WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL :hours HOUR)
       AND event_type IN ('LOGIN_FAILED','PASSWORD_RECOVERY_FAILED')
       AND username_typed IS NOT NULL AND username_typed <> ''
     GROUP BY username_typed
     HAVING COUNT(DISTINCT ip_address) >= 3"
);
$accountQuery->bindValue(':hours', $hours, PDO::PARAM_INT);
$accountQuery->execute();
foreach ($accountQuery->fetchAll() as $row) {
    $recordFlag(
        'ACCOUNT_TARGETED',
        (string)$row['username_typed'],
        'Failures=' . (int)$row['failures'] . '; source IPs=' . (int)$row['source_ips']
    );
}

$otpQuery = $pdo->prepare(
    "SELECT l.user_id, COALESCE(NULLIF(MAX(l.username_typed), ''), u.username, CONCAT('user:', l.user_id)) AS target,
            COUNT(*) AS failures, MAX(l.created_at) AS last_seen
     FROM security_activity_log l
     LEFT JOIN users u ON u.id = l.user_id
     WHERE l.created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE)
       AND l.event_type = 'OTP_FAILED'
     GROUP BY l.user_id, u.username
     HAVING COUNT(*) >= 5"
);
$otpQuery->execute();
foreach ($otpQuery->fetchAll() as $row) {
    $recordFlag(
        'OTP_GUESSING',
        (string)$row['target'],
        'OTP failures in 10 minutes=' . (int)$row['failures'] . '; last=' . $row['last_seen']
    );
}

$offHoursQuery = $pdo->prepare(
    "SELECT l.user_id, COALESCE(u.username, CONCAT('user:', l.user_id)) AS target,
            COUNT(*) AS logins, MIN(l.created_at) AS first_seen
     FROM security_activity_log l
     LEFT JOIN users u ON u.id = l.user_id
     WHERE l.created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL :hours HOUR)
       AND l.event_type = 'LOGIN_SUCCESS'
       AND TIME(DATE_ADD(l.created_at, INTERVAL 8 HOUR)) >= '00:00:00'
       AND TIME(DATE_ADD(l.created_at, INTERVAL 8 HOUR)) < '05:00:00'
     GROUP BY l.user_id, u.username"
);
$offHoursQuery->bindValue(':hours', $hours, PDO::PARAM_INT);
$offHoursQuery->execute();
foreach ($offHoursQuery->fetchAll() as $row) {
    $recordFlag(
        'OFF_HOURS_LOGIN',
        (string)$row['target'],
        'Successful log-ins between 00:00 and 05:00 Philippine time=' . (int)$row['logins']
            . '; first UTC event=' . $row['first_seen']
    );
}

printf("Monitoring period: %d hour(s)\nNew security flags recorded: %d\n", $hours, count($newFlags));
foreach ($newFlags as [$type, $target]) {
    printf("%s: %s\n", $type, $target);
}
