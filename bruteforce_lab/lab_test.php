<?php
declare(strict_types=1);

require_once __DIR__ . '/lab_bootstrap.php';

const LAB_COMMON_PASSWORDS = [
    '1234', '12345', '123456', '12345678', 'password', 'password123',
    'admin', 'admin123', 'admin1234', 'qwerty', 'welcome', 'student', 'student123',
];

$results = $_SESSION['lab_results'] ?? null;
$testError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    lab_check_csrf();
    $phase = (string)($_POST['phase'] ?? '');
    if (!in_array($phase, ['unprotected', 'protected'], true)) {
        $testError = 'Choose one of the two fixed localhost laboratory pages.';
    } elseif (!extension_loaded('curl')) {
        $testError = 'The PHP cURL extension must be enabled in XAMPP.';
    } else {
        $host = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'))[0]);
        if (!in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            http_response_code(403);
            exit('This laboratory tester only runs on localhost.');
        }
        $scriptDirectory = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/bruteforce_lab/lab_test.php'))), '/');
        $targetPage = $phase === 'protected' ? 'login_protected.php' : 'login.php';
        $url = 'http://127.0.0.1' . $scriptDirectory . '/' . $targetPage;
        $handle = curl_init();
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_COOKIEFILE => '',
            CURLOPT_USERAGENT => 'IT107-Local-Lab/1.0',
        ]);
        $started = microtime(true);
        curl_setopt($handle, CURLOPT_URL, $url);
        $loginPage = curl_exec($handle);
        $pageStatus = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        if ($loginPage === false || $pageStatus !== 200
            || !preg_match('/name="csrf_token"\s+value="([a-f0-9]{64})"/', (string)$loginPage, $tokenMatch)) {
            $testError = 'Could not load the fixed localhost login form. Start Apache and check the lab path.';
        } else {
            $token = $tokenMatch[1];
            $results = [
                'phase' => $phase,
                'attempts' => 0,
                'elapsed' => 0.0,
                'outcome' => 'completed',
                'statuses' => [],
            ];
            foreach (LAB_COMMON_PASSWORDS as $candidate) {
                curl_setopt($handle, CURLOPT_URL, $url);
                curl_setopt($handle, CURLOPT_POST, true);
                curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query([
                    'csrf_token' => $token,
                    'username' => 'admin12',
                    'password' => $candidate,
                ]));
                $responseBody = curl_exec($handle);
                if ($responseBody === false) {
                    $testError = 'Local HTTP request failed: ' . curl_error($handle);
                    break;
                }
                $statusCode = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
                $results['attempts']++;
                $results['statuses'][] = $statusCode;
                if ($statusCode >= 300 && $statusCode < 400) {
                    $results['outcome'] = 'completed: test account password matched a common lab candidate';
                    break;
                }
                if ($statusCode === 429 || stripos((string)$responseBody, 'temporarily locked') !== false) {
                    $results['outcome'] = 'blocked by account lockout';
                    break;
                }
            }
            $results['elapsed'] = microtime(true) - $started;
            curl_close($handle);
            $_SESSION['lab_results'] = $results;
        }
    }
}

$body = '<h1>Controlled localhost test</h1><p>The target is fixed to this folder’s login page and the dedicated account <code>admin12</code>. Each run sends at most the 13 supplied common-password candidates. External hosts and the 5,001 numeric candidates are not supported.</p>';
if ($testError !== '') {
    $body .= '<div class="result error">' . lab_escape($testError) . '</div>';
}
$body .= '<form method="post"><input type="hidden" name="csrf_token" value="' . lab_escape(lab_csrf()) . '">'
    . '<label>Test phase<select name="phase" required><option value="unprotected">Unprotected localhost login</option><option value="protected">Protected localhost login</option></select></label>'
    . '<button type="submit">Start bounded test</button></form>';
if (is_array($results)) {
    $body .= '<section class="metrics"><h2>Actual HTTP test result</h2><dl>'
        . '<dt>Phase</dt><dd>' . lab_escape($results['phase']) . '</dd>'
        . '<dt>Total attempts</dt><dd>' . (int)$results['attempts'] . '</dd>'
        . '<dt>Elapsed time</dt><dd>' . number_format((float)$results['elapsed'], 3) . ' seconds</dd>'
        . '<dt>Result</dt><dd>' . lab_escape($results['outcome']) . '</dd>'
        . '<dt>HTTP status responses</dt><dd>' . lab_escape(implode(', ', $results['statuses'])) . '</dd></dl></section>';
}
$body .= '<p><a href="login.php">Unprotected form</a> · <a href="login_protected.php">Protected form</a></p>';
lab_form('Localhost Test', $body);
