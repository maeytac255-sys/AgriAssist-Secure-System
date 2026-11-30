<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/auth.php';

final class ApiError extends RuntimeException
{
    public function __construct(public int $status, string $message)
    {
        parent::__construct($message);
    }
}

function api_json(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_body(): array
{
    $type = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_starts_with($type, 'application/json')) {
        $decoded = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($decoded)) {
            throw new ApiError(400, 'The request body must be a JSON object.');
        }
        return $decoded;
    }
    return $_POST;
}

function api_check_csrf(): void
{
    $submitted = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
    if ($submitted === '' || !hash_equals(csrf_token(), $submitted)) {
        audit_event(null, 'CSRF_REJECTED', null, 'Application API request rejected.');
        throw new ApiError(403, 'Your request expired. Reload the page and try again.');
    }
}

function api_user(): array
{
    $user = current_user();
    if ($user === null) {
        throw new ApiError(401, 'Please sign in to continue.');
    }
    return $user;
}

function api_admin(): array
{
    $user = api_user();
    if (($user['role'] ?? '') !== 'admin') {
        audit_event((int)$user['id'], 'ADMIN_ACCESS_DENIED', (string)$user['username'], 'Application admin API.');
        throw new ApiError(403, 'Administrator access is required.');
    }
    return $user;
}

function api_profile(PDO $pdo, int $userId): array
{
    $query = $pdo->prepare(
        "SELECT id, CONCAT_WS(' ', first_name, NULLIF(middle_name, ''), family_name, NULLIF(name_extension, '')) AS full_name,
                first_name, middle_name, family_name, name_extension, username, email, user_type, location,
                farm_area_ha, rice_variety, rice_growth_stage, primary_pest_concern, role, created_at
         FROM users WHERE id = :id LIMIT 1"
    );
    $query->execute([':id' => $userId]);
    $row = $query->fetch();
    if (!$row) {
        throw new ApiError(401, 'Please sign in to continue.');
    }
    return $row;
}

function api_upload(array $file, string $folder): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
        throw new ApiError(400, 'Choose a valid image file.');
    }
    $size = (int)($file['size'] ?? 0);
    if ($size < 1 || $size > 5 * 1024 * 1024) {
        throw new ApiError(413, 'Images must be 5 MB or smaller.');
    }
    $temporaryPath = (string)$file['tmp_name'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($temporaryPath);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!is_string($mime) || !isset($extensions[$mime])) {
        throw new ApiError(415, 'Choose a valid JPG, PNG, or WEBP image.');
    }
    $image = @getimagesize($temporaryPath);
    if (!$image || (int)$image[0] < 1 || (int)$image[1] < 1 || (int)$image[0] * (int)$image[1] > 40000000
        || ($image['mime'] ?? '') !== $mime) {
        throw new ApiError(400, 'The image is invalid or its dimensions are too large.');
    }

    $directory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $folder;
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new ApiError(500, 'The image could not be stored.');
    }
    $filename = bin2hex(random_bytes(20)) . '.' . $extensions[$mime];
    $destination = $directory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($temporaryPath, $destination)) {
        throw new ApiError(500, 'The image could not be stored.');
    }
    return [
        'filename' => $filename,
        'path' => $destination,
        'url' => 'uploads/' . $folder . '/' . rawurlencode($filename),
        'mime' => $mime,
    ];
}

function api_dashboard(PDO $pdo, array $user): array
{
    $userId = (int)$user['id'];
    $count = $pdo->prepare('SELECT COUNT(*) FROM identifications WHERE user_id = :id');
    $count->execute([':id' => $userId]);
    $total = (int)$count->fetchColumn();
    $weekly = $pdo->prepare('SELECT COUNT(*) FROM identifications WHERE user_id = :id AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)');
    $weekly->execute([':id' => $userId]);
    $weeklyTotal = (int)$weekly->fetchColumn();
    $pests = (int)$pdo->query('SELECT COUNT(*) FROM pests WHERE is_active = 1')->fetchColumn();
    $posts = (int)$pdo->query('SELECT COUNT(*) FROM community_posts')->fetchColumn();
    $alertsCount = (int)$pdo->query('SELECT COUNT(*) FROM alerts WHERE is_active = 1')->fetchColumn();
    $farmQuery = $pdo->prepare(
        'SELECT location, farm_area_ha, rice_variety, rice_growth_stage
         FROM users WHERE id = :id LIMIT 1'
    );
    $farmQuery->execute([':id' => $userId]);
    $farmProfile = $farmQuery->fetch() ?: [];

    $recentQuery = $pdo->prepare(
        'SELECT i.id, i.predicted_label, i.confidence, i.image_filename, i.created_at,
                p.common_name, i.pest_slug, pi.management
         FROM identifications i
         LEFT JOIN pests p ON p.slug = i.pest_slug
         LEFT JOIN pest_information pi ON pi.pest_slug = i.pest_slug
         WHERE i.user_id = :id ORDER BY i.created_at DESC LIMIT 6'
    );
    $recentQuery->execute([':id' => $userId]);
    $recent = $recentQuery->fetchAll();

    $analyticsQuery = $pdo->prepare(
        'SELECT DATE(created_at) AS period, COUNT(*) AS value
         FROM identifications
         WHERE user_id = :id AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
         GROUP BY DATE(created_at) ORDER BY DATE(created_at)'
    );
    $analyticsQuery->execute([':id' => $userId]);
    $byDay = [];
    foreach ($analyticsQuery->fetchAll() as $row) {
        $byDay[(string)$row['period']] = (int)$row['value'];
    }
    $analytics = [];
    for ($offset = 6; $offset >= 0; $offset--) {
        $day = date('Y-m-d', strtotime('-' . $offset . ' days'));
        $analytics[] = ['period' => $day, 'value' => $byDay[$day] ?? 0];
    }

    $tip = $pdo->query('SELECT id, title, content, category, created_at FROM tips WHERE is_published = 1 ORDER BY created_at DESC LIMIT 1')->fetch();
    $latestAlerts = $pdo->query('SELECT id, title, content, severity, created_at FROM alerts WHERE is_active = 1 ORDER BY created_at DESC LIMIT 4')->fetchAll();
    $latestIds = $pdo->prepare(
        'SELECT i.pest_slug, COUNT(*) AS value, MAX(p.common_name) AS label
         FROM identifications i LEFT JOIN pests p ON p.slug = i.pest_slug
         WHERE i.user_id = :id AND i.pest_slug IS NOT NULL
         GROUP BY i.pest_slug ORDER BY value DESC, label LIMIT 5'
    );
    $latestIds->execute([':id' => $userId]);
    $distribution = $latestIds->fetchAll();

    $activityQuery = $pdo->prepare(
        "SELECT activity_type, title, created_at FROM (
            SELECT 'identification' AS activity_type, COALESCE(p.common_name, i.predicted_label) AS title, i.created_at
            FROM identifications i
            LEFT JOIN pests p ON p.slug = i.pest_slug
            WHERE i.user_id = :identification_user_id
            UNION ALL
            SELECT 'community' AS activity_type, cp.title, cp.created_at
            FROM community_posts cp
            WHERE cp.user_id = :community_user_id
        ) AS user_activity
        ORDER BY created_at DESC LIMIT 5"
    );
    $activityQuery->execute([
        ':identification_user_id' => $userId,
        ':community_user_id' => $userId,
    ]);

    return [
        'identifications' => $total,
        'identifications_this_week' => $weeklyTotal,
        'pests' => $pests,
        'community_posts' => $posts,
        'active_alerts' => $alertsCount,
        'recent_identifications' => $recent,
        'latest_tip' => $tip ?: null,
        'latest_alerts' => $latestAlerts,
        'recent_activity' => $activityQuery->fetchAll(),
        'analytics' => $analytics,
        'pest_distribution' => $distribution,
        'farm_profile' => $farmProfile,
        'weather' => ['available' => false, 'location' => (string)$user['location'], 'message' => 'Live weather is not configured in the PHP/MySQL application.'],
    ];
}

function api_security_dashboard(PDO $pdo): array
{
    $summary = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM security_activity_log) AS total_events,
            (SELECT COUNT(*) FROM security_activity_log WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)) AS events_24h,
            (SELECT COUNT(*) FROM users WHERE locked_until IS NOT NULL AND locked_until > UTC_TIMESTAMP()) AS locked_accounts,
            (SELECT COUNT(*) FROM security_flags WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)) AS active_flags"
    )->fetch();

    $conditions = [];
    $params = [];
    foreach (['from' => 'date_from', 'to' => 'date_to'] as $column => $key) {
        $value = trim((string)($_GET[$key] ?? ''));
        if ($value !== '') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) {
                throw new ApiError(400, 'Use YYYY-MM-DD for date filters.');
            }
            $conditions[] = $column === 'from' ? 'created_at >= :date_from' : 'created_at < DATE_ADD(:date_to, INTERVAL 1 DAY)';
            $params[':' . $key] = $value;
        }
    }
    foreach (['event' => 'event_type', 'username' => 'username_typed', 'ip' => 'ip_address'] as $key => $column) {
        $value = trim((string)($_GET[$key] ?? ''));
        if ($value !== '') {
            $conditions[] = $column . ' = :' . $key;
            $params[':' . $key] = $value;
        }
    }
    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
    $eventsQuery = $pdo->prepare(
        'SELECT id, event_type, username_typed, user_id, ip_address, user_agent, details, created_at
         FROM security_activity_log' . $where . ' ORDER BY id DESC LIMIT 50'
    );
    $eventsQuery->execute($params);
    $events = $eventsQuery->fetchAll();
    $flags = $pdo->query('SELECT id, flag_type, target, details, created_at FROM security_flags ORDER BY created_at DESC LIMIT 25')->fetchAll();
    $topIps = $pdo->query(
        "SELECT ip_address, COUNT(*) AS failures
         FROM security_activity_log
         WHERE event_type IN ('LOGIN_FAILED','PASSWORD_RECOVERY_FAILED')
           AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
         GROUP BY ip_address ORDER BY failures DESC LIMIT 5"
    )->fetchAll();
    $hourly = $pdo->query(
        "SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:00') AS period, COUNT(*) AS value
         FROM security_activity_log
         WHERE event_type IN ('LOGIN_FAILED','PASSWORD_RECOVERY_FAILED')
           AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
         GROUP BY DATE_FORMAT(created_at, '%Y-%m-%d %H:00')
         ORDER BY period"
    )->fetchAll();
    return ['summary' => $summary, 'events' => $events, 'flags' => $flags, 'top_ips' => $topIps, 'hourly_failures' => $hourly];
}

function api_dispatch(string $action, string $method): array
{
    $pdo = db();
    if ($action === 'session' && $method === 'GET') {
        return ['user' => ($current = current_user()) ? api_profile($pdo, (int)$current['id']) : null, 'csrf_token' => csrf_token()];
    }
    if ($action === 'public-stats' && $method === 'GET') {
        return [
            'registered_farmers' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE email_verified = 1 AND role <> 'admin'")->fetchColumn(),
            'identifications' => (int)$pdo->query('SELECT COUNT(*) FROM identifications')->fetchColumn(),
            'community_posts' => (int)$pdo->query('SELECT COUNT(*) FROM community_posts')->fetchColumn(),
            'pests' => (int)$pdo->query('SELECT COUNT(*) FROM pests WHERE is_active = 1')->fetchColumn(),
            'active_alerts' => (int)$pdo->query('SELECT COUNT(*) FROM alerts WHERE is_active = 1')->fetchColumn(),
        ];
    }
    if ($action === 'public-alert' && $method === 'GET') {
        return $pdo->query('SELECT id, title, content, severity, created_at FROM alerts WHERE is_active = 1 ORDER BY created_at DESC LIMIT 1')->fetch() ?: [];
    }

    $user = api_user();
    $userId = (int)$user['id'];
    if ($action === 'dashboard' && $method === 'GET') {
        return api_dashboard($pdo, $user);
    }
    if ($action === 'profile' && $method === 'GET') {
        return api_profile($pdo, $userId);
    }
    if ($action === 'pests' && $method === 'GET') {
        return $pdo->query(
            'SELECT p.slug, p.common_name, pi.scientific_name, pi.category, pi.description, pi.symptoms, pi.damage, pi.management
             FROM pests p LEFT JOIN pest_information pi ON pi.pest_slug = p.slug
             WHERE p.is_active = 1 ORDER BY p.common_name'
        )->fetchAll();
    }
    if ($action === 'tips' && $method === 'GET') {
        return $pdo->query('SELECT id, title, content, category, created_at FROM tips WHERE is_published = 1 ORDER BY created_at DESC')->fetchAll();
    }
    if ($action === 'alerts' && $method === 'GET') {
        return $pdo->query('SELECT id, title, content, severity, created_at FROM alerts WHERE is_active = 1 ORDER BY created_at DESC')->fetchAll();
    }
    if ($action === 'community' && $method === 'GET') {
        return $pdo->query(
            "SELECT cp.id, cp.title, cp.content, cp.category, cp.image_path, cp.created_at,
                    CONCAT_WS(' ', u.first_name, NULLIF(u.middle_name, ''), u.family_name) AS full_name,
                    u.user_type
             FROM community_posts cp JOIN users u ON u.id = cp.user_id
             ORDER BY cp.created_at DESC LIMIT 100"
        )->fetchAll();
    }
    if ($action === 'history' && $method === 'GET') {
        $query = $pdo->prepare(
            'SELECT i.id, i.pest_slug, i.image_filename, i.predicted_label, i.confidence, i.detection_count, i.model_name, i.created_at,
                    p.common_name, pi.scientific_name, pi.management
             FROM identifications i
             LEFT JOIN pests p ON p.slug = i.pest_slug
             LEFT JOIN pest_information pi ON pi.pest_slug = i.pest_slug
             WHERE i.user_id = :id ORDER BY i.created_at DESC LIMIT 200'
        );
        $query->execute([':id' => $userId]);
        return $query->fetchAll();
    }
    if ($action === 'history' && $method === 'DELETE') {
        api_check_csrf();
        $recordId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($recordId === false || $recordId === null) {
            throw new ApiError(400, 'Choose a valid identification record.');
        }
        $query = $pdo->prepare('SELECT image_filename FROM identifications WHERE id = :id AND user_id = :user_id LIMIT 1');
        $query->execute([':id' => $recordId, ':user_id' => $userId]);
        $record = $query->fetch();
        if (!$record) {
            throw new ApiError(404, 'That identification record was not found.');
        }
        $delete = $pdo->prepare('DELETE FROM identifications WHERE id = :id AND user_id = :user_id');
        $delete->execute([':id' => $recordId, ':user_id' => $userId]);
        audit_event($userId, 'IDENTIFICATION_DELETED', (string)$user['username'], 'record_id=' . $recordId);
        $path = (string)$record['image_filename'];
        if (preg_match('#^uploads/identifications/[a-f0-9]{40}\.(?:jpg|png|webp)$#D', $path)) {
            $file = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
            if (is_file($file)) {
                unlink($file);
            }
        }
        return ['message' => 'Identification record deleted.'];
    }
    if ($action === 'profile' && $method === 'POST') {
        api_check_csrf();
        $body = api_body();
        $current = api_profile($pdo, $userId);
        $fields = [
            'first_name' => trim((string)($body['first_name'] ?? $current['first_name'])),
            'middle_name' => trim((string)($body['middle_name'] ?? $current['middle_name'] ?? '')),
            'family_name' => trim((string)($body['family_name'] ?? $current['family_name'])),
            'name_extension' => trim((string)($body['name_extension'] ?? $current['name_extension'] ?? '')),
        ];
        $errors = [];
        foreach (['first_name' => true, 'middle_name' => false, 'family_name' => true, 'name_extension' => false] as $field => $required) {
            $error = validate_name($fields[$field], ucwords(str_replace('_', ' ', $field)), $required);
            if ($error !== null) {
                $errors[] = $error;
            }
        }
        $area = (string)($body['farm_area_ha'] ?? $current['farm_area_ha']);
        $variety = (string)($body['rice_variety'] ?? $current['rice_variety']);
        $stage = (string)($body['rice_growth_stage'] ?? $current['rice_growth_stage']);
        $concern = (string)($body['primary_pest_concern'] ?? $current['primary_pest_concern'] ?? '');
        $errors = array_merge($errors, array_values(validate_agriassist_fields([
            'farm_area_ha' => $area,
            'rice_variety' => $variety,
            'rice_growth_stage' => $stage,
            'primary_pest_concern' => $concern,
        ])));
        $userType = (string)($body['user_type'] ?? $current['user_type']);
        $location = trim((string)($body['location'] ?? $current['location']));
        if (!in_array($userType, ['Farmer', 'Agricultural Worker', 'Community Member'], true)) {
            $errors[] = 'Select a valid user type.';
        }
        if (mb_strlen($location, 'UTF-8') < 2 || mb_strlen($location, 'UTF-8') > 160) {
            $errors[] = 'Location must be 2–160 characters.';
        }
        if ($errors) {
            throw new ApiError(422, implode(' ', $errors));
        }
        $update = $pdo->prepare(
            'UPDATE users SET first_name = :first_name, middle_name = :middle_name, family_name = :family_name,
                name_extension = :name_extension, user_type = :user_type, location = :location,
                farm_area_ha = :farm_area, rice_variety = :variety, rice_growth_stage = :stage,
                primary_pest_concern = :concern WHERE id = :id'
        );
        $update->execute([
            ':first_name' => $fields['first_name'], ':middle_name' => $fields['middle_name'] ?: null,
            ':family_name' => $fields['family_name'], ':name_extension' => $fields['name_extension'] ?: null,
            ':user_type' => $userType, ':location' => $location, ':farm_area' => $area, ':variety' => $variety,
            ':stage' => $stage, ':concern' => $concern ?: null, ':id' => $userId,
        ]);
        audit_event($userId, 'PROFILE_UPDATED', (string)$user['username']);
        return ['message' => 'Profile updated.', 'user' => api_profile($pdo, $userId)];
    }
    if ($action === 'community' && $method === 'POST') {
        api_check_csrf();
        $body = api_body();
        $title = trim((string)($body['title'] ?? ''));
        $content = trim((string)($body['content'] ?? ''));
        $category = trim((string)($body['category'] ?? 'Experiences'));
        $categories = ['Questions', 'Experiences', 'Success Stories', 'Announcements'];
        if (mb_strlen($title, 'UTF-8') < 3 || mb_strlen($title, 'UTF-8') > 180 || $content === '' || mb_strlen($content, 'UTF-8') > 10000) {
            throw new ApiError(422, 'Enter a title (3–180 characters) and post text (up to 10,000 characters).');
        }
        if (!in_array($category, $categories, true)) {
            throw new ApiError(422, 'Choose a valid community category.');
        }
        $upload = null;
        if (isset($_FILES['image']) && (int)($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = api_upload($_FILES['image'], 'community');
        }
        try {
            $insert = $pdo->prepare(
                'INSERT INTO community_posts (user_id, title, content, category, image_path, created_at)
                 VALUES (:user_id, :title, :content, :category, :image, UTC_TIMESTAMP())'
            );
            $insert->execute([
                ':user_id' => $userId, ':title' => $title, ':content' => $content,
                ':category' => $category, ':image' => $upload['url'] ?? null,
            ]);
        } catch (Throwable $error) {
            if ($upload && is_file($upload['path'])) {
                unlink($upload['path']);
            }
            throw $error;
        }
        audit_event($userId, 'COMMUNITY_POST_CREATED', (string)$user['username']);
        return ['message' => 'Your post was published.', 'id' => (int)$pdo->lastInsertId()];
    }
    if ($action === 'identify' && $method === 'POST') {
        api_check_csrf();
        if (!extension_loaded('curl')) {
            throw new ApiError(503, 'Image identification requires PHP cURL to be enabled.');
        }
        if (!isset($_FILES['image'])) {
            throw new ApiError(400, 'Choose a rice-pest image to identify.');
        }
        $upload = api_upload($_FILES['image'], 'identifications');
        $inference = $GLOBALS['config']['inference'] ?? [];
        $endpoint = (string)($inference['url'] ?? '');
        $token = (string)($inference['token'] ?? '');
        $urlParts = parse_url($endpoint);
        $host = strtolower((string)($urlParts['host'] ?? ''));
        if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
            || !isset($urlParts['scheme']) || $urlParts['scheme'] !== 'http'
            || strlen($token) < 32 || str_contains($token, 'REPLACE')) {
            unlink($upload['path']);
            throw new ApiError(503, 'The local image prediction service is not configured.');
        }
        $handle = curl_init($endpoint);
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTPHEADER => ['X-AgriAssist-Token: ' . $token],
            CURLOPT_POSTFIELDS => ['image' => new CURLFile($upload['path'], $upload['mime'], $upload['filename'])],
        ]);
        $response = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $curlError = curl_error($handle);
        curl_close($handle);
        if (!is_string($response) || $status < 200 || $status >= 300) {
            unlink($upload['path']);
            app_log('Local inference request failed; status=' . $status . '; curl=' . $curlError);
            throw new ApiError(503, 'The image could not be identified. Check the local prediction service and model setup.');
        }
        $prediction = json_decode($response, true);
        if (!is_array($prediction) || !isset($prediction['detected'], $prediction['detections'], $prediction['label'])
            || !is_array($prediction['detections'])) {
            unlink($upload['path']);
            app_log('Local inference service returned an invalid response.');
            throw new ApiError(503, 'The image prediction service returned an invalid response.');
        }
        $slug = !empty($prediction['detected']) ? trim((string)($prediction['slug'] ?? '')) : '';
        $label = trim((string)$prediction['label']);
        $confidence = (float)($prediction['confidence'] ?? 0);
        if ($label === '' || $confidence < 0 || $confidence > 100) {
            unlink($upload['path']);
            app_log('Local inference service returned invalid prediction fields.');
            throw new ApiError(503, 'The image prediction service returned an invalid result.');
        }
        $check = $pdo->prepare('SELECT slug FROM pests WHERE slug = :slug AND is_active = 1 LIMIT 1');
        $check->execute([':slug' => $slug]);
        $pestSlug = $check->fetchColumn() ?: null;
        $insert = $pdo->prepare(
            'INSERT INTO identifications
                (user_id, pest_slug, image_filename, predicted_label, confidence, detection_count, model_name, created_at)
             VALUES (:user_id, :pest_slug, :image, :label, :confidence, :count, :model, UTC_TIMESTAMP())'
        );
        $insert->execute([
            ':user_id' => $userId, ':pest_slug' => $pestSlug,
            ':image' => $upload['url'], ':label' => $label, ':confidence' => $confidence,
            ':count' => count($prediction['detections']), ':model' => (string)($prediction['mode'] ?? 'YOLOv8 CNN'),
        ]);
        $recordId = (int)$pdo->lastInsertId();
        audit_event($userId, 'IDENTIFICATION_CREATED', (string)$user['username'], 'record_id=' . $recordId);
        return ['prediction' => $prediction, 'record' => ['id' => $recordId], 'image_url' => $upload['url']];
    }
    if ($action === 'admin/security' && $method === 'GET') {
        api_admin();
        audit_event($userId, 'ADMIN_SECURITY_VIEWED', (string)$user['username'], 'Application security dashboard.');
        return api_security_dashboard($pdo);
    }
    if ($action === 'admin/users' && $method === 'GET') {
        api_admin();
        audit_event($userId, 'ADMIN_USERS_VIEWED', (string)$user['username']);
        return $pdo->query(
            "SELECT id, CONCAT_WS(' ', first_name, NULLIF(middle_name, ''), family_name) AS full_name,
                    username, email, user_type, location, created_at, email_verified, role
             FROM users ORDER BY created_at DESC LIMIT 500"
        )->fetchAll();
    }
    if ($action === 'admin/identifications' && $method === 'GET') {
        api_admin();
        audit_event($userId, 'ADMIN_IDENTIFICATIONS_VIEWED', (string)$user['username']);
        return $pdo->query(
            "SELECT i.id, i.predicted_label, i.confidence, i.created_at, i.image_filename,
                    CONCAT_WS(' ', u.first_name, NULLIF(u.middle_name, ''), u.family_name) AS full_name,
                    p.common_name
             FROM identifications i JOIN users u ON u.id = i.user_id
             LEFT JOIN pests p ON p.slug = i.pest_slug
             ORDER BY i.created_at DESC LIMIT 100"
        )->fetchAll();
    }
    if ($action === 'admin/tips' && $method === 'POST') {
        api_admin();
        api_check_csrf();
        $body = api_body();
        $title = trim((string)($body['title'] ?? ''));
        $content = trim((string)($body['content'] ?? ''));
        $category = trim((string)($body['category'] ?? 'Pest Control'));
        if ($title === '' || mb_strlen($title, 'UTF-8') > 180 || $content === '' || mb_strlen($content, 'UTF-8') > 10000) {
            throw new ApiError(422, 'Enter a title and content for the agricultural tip.');
        }
        $statement = $pdo->prepare(
            'INSERT INTO tips (title, content, category, is_published)
             VALUES (:title, :content, :category, 1)
             ON DUPLICATE KEY UPDATE content = VALUES(content), category = VALUES(category), is_published = 1'
        );
        $statement->execute([':title' => $title, ':content' => $content, ':category' => $category]);
        audit_event($userId, 'ADMIN_TIP_UPDATED', (string)$user['username'], $title);
        return ['message' => 'Agricultural tip saved.'];
    }
    if ($action === 'admin/alerts' && $method === 'POST') {
        api_admin();
        api_check_csrf();
        $body = api_body();
        $title = trim((string)($body['title'] ?? ''));
        $content = trim((string)($body['content'] ?? ''));
        $severity = strtoupper(trim((string)($body['severity'] ?? 'INFO')));
        if ($title === '' || mb_strlen($title, 'UTF-8') > 180 || $content === '' || mb_strlen($content, 'UTF-8') > 10000
            || !in_array($severity, ['INFO', 'IMPORTANT', 'HIGH'], true)) {
            throw new ApiError(422, 'Enter an alert title, content, and valid severity.');
        }
        $statement = $pdo->prepare(
            'INSERT INTO alerts (title, content, severity, is_active)
             VALUES (:title, :content, :severity, 1)
             ON DUPLICATE KEY UPDATE content = VALUES(content), severity = VALUES(severity), is_active = 1'
        );
        $statement->execute([':title' => $title, ':content' => $content, ':severity' => $severity]);
        audit_event($userId, 'ADMIN_ALERT_UPDATED', (string)$user['username'], $title);
        return ['message' => 'Pest alert saved.'];
    }
    throw new ApiError(404, 'The requested API resource was not found.');
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = trim((string)($_GET['action'] ?? ''));
if (!in_array($method, ['GET', 'POST'], true)) {
    api_json(405, ['message' => 'This method is not supported.']);
}
if ($action === 'media' && $method === 'GET') {
    try {
        $user = api_user();
        $path = (string)($_GET['path'] ?? '');
        $ownerId = null;
        if (preg_match('#^uploads/identifications/[a-f0-9]{40}\.(?:jpg|png|webp)$#D', $path)) {
            $query = db()->prepare('SELECT user_id FROM identifications WHERE image_filename = :path LIMIT 1');
            $query->execute([':path' => $path]);
            $ownerId = $query->fetchColumn();
            if ($ownerId === false || ((int)$ownerId !== (int)$user['id'] && ($user['role'] ?? '') !== 'admin')) {
                api_json(404, ['message' => 'The requested image was not found.']);
            }
        } elseif (preg_match('#^uploads/community/[a-f0-9]{40}\.(?:jpg|png|webp)$#D', $path)) {
            $query = db()->prepare('SELECT id FROM community_posts WHERE image_path = :path LIMIT 1');
            $query->execute([':path' => $path]);
            if (!$query->fetchColumn()) {
                api_json(404, ['message' => 'The requested image was not found.']);
            }
        } else {
            api_json(404, ['message' => 'The requested image was not found.']);
        }

        $uploadsRoot = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'uploads');
        $filePath = $uploadsRoot === false
            ? false
            : realpath($uploadsRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, substr($path, strlen('uploads/'))));
        if ($uploadsRoot === false || $filePath === false
            || !str_starts_with(strtolower($filePath), strtolower($uploadsRoot . DIRECTORY_SEPARATOR))
            || !is_file($filePath) || !is_readable($filePath)) {
            api_json(404, ['message' => 'The requested image was not found.']);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($filePath);
        $contentTypes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!is_string($mime) || !in_array($mime, $contentTypes, true)) {
            api_json(404, ['message' => 'The requested image was not found.']);
        }
        $content = file_get_contents($filePath);
        if ($content === false) {
            app_log('Unable to read an authorized application image.');
            api_json(500, ['message' => 'The image could not be loaded.']);
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($content));
        header('Content-Disposition: inline');
        header('Cache-Control: private, no-store');
        echo $content;
        exit;
    } catch (ApiError $error) {
        api_json($error->status, ['message' => $error->getMessage()]);
    } catch (Throwable $error) {
        app_log('Application media failure: ' . $error->getMessage());
        api_json(500, ['message' => 'The request could not be completed. Please try again later.']);
    }
}
try {
    if ($method === 'POST') {
        api_check_csrf();
    }
    $data = api_dispatch($action, $method);
    api_json(200, ['data' => $data]);
} catch (ApiError $error) {
    api_json($error->status, ['message' => $error->getMessage()]);
} catch (Throwable $error) {
    app_log('Application API failure: ' . $error->getMessage());
    api_json(500, ['message' => 'The request could not be completed. Please try again later.']);
}
