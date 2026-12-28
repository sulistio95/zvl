<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

if (!$pdo instanceof PDO) {
    throw new RuntimeException('Test database is not configured.');
}

$checks = 0;
function http_role_check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $checks++;
    echo "PASS: {$message}\n";
}

$tag = bin2hex(random_bytes(6));
$adminEmail = 'http-admin-' . $tag . '@example.test';
$editorEmail = 'http-editor-' . $tag . '@example.test';
$hash = password_hash('HTTP-Test-Password-123!', PASSWORD_DEFAULT);

$insertUser = $pdo->prepare(
    'INSERT INTO users (name, email, password_hash, role, is_active)
     VALUES (:name, :email, :hash, :role, 1)'
);
$insertUser->execute(['name' => 'HTTP Admin', 'email' => $adminEmail, 'hash' => $hash, 'role' => 'admin']);
$adminId = (int) $pdo->lastInsertId();
$insertUser->execute(['name' => 'HTTP Editor', 'email' => $editorEmail, 'hash' => $hash, 'role' => 'editor']);
$editorId = (int) $pdo->lastInsertId();

$videoSlug = 'http-role-' . $tag;
$videoInsert = $pdo->prepare(
    "INSERT INTO videos (title, slug, youtube_video_id, youtube_url, publication_status, rights_status)
     VALUES ('HTTP Role Video', :slug, 'RoleTest1234', 'https://www.youtube.com/watch?v=RoleTest1234', 'draft', 'unreviewed')"
);
$videoInsert->execute(['slug' => $videoSlug]);
$videoId = (int) $pdo->lastInsertId();

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($socket === false) {
    throw new RuntimeException('Could not allocate HTTP test port: ' . $errstr);
}
$address = stream_socket_get_name($socket, false);
fclose($socket);
$port = (int) substr(strrchr($address, ':'), 1);
$root = dirname(__DIR__);
$router = __DIR__ . '/http-role-router.php';
$log = tempnam(sys_get_temp_dir(), 'zvl-http-');
$process = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root, $router],
    [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
    $pipes,
    $root
);
if (!is_resource($process)) {
    @unlink($log);
    throw new RuntimeException('Could not start PHP HTTP test server.');
}
fclose($pipes[0]);

function http_request(string $url, ?string $cookie = null, ?array $post = null): array
{
    $headers = [];
    if ($cookie !== null) {
        $headers[] = 'Cookie: ' . $cookie;
    }
    $options = [
        'http' => [
            'method' => $post === null ? 'GET' : 'POST',
            'ignore_errors' => true,
            'timeout' => 5,
            'header' => implode("\r\n", $headers),
        ],
    ];
    if ($post !== null) {
        $options['http']['header'] .= ($headers === [] ? '' : "\r\n") . 'Content-Type: application/x-www-form-urlencoded';
        $options['http']['content'] = http_build_query($post);
    }
    $context = stream_context_create($options);
    $body = file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];
    $status = 0;
    foreach ($responseHeaders as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $match)) {
            $status = (int) $match[1];
        }
    }
    return ['status' => $status, 'body' => $body === false ? '' : $body, 'headers' => $responseHeaders];
}

function seed_http_session(string $base, int $userId): array
{
    $response = http_request($base . '/__test/session?user_id=' . $userId);
    if ($response['status'] !== 200) {
        throw new RuntimeException('Could not seed HTTP test session: ' . $response['body']);
    }
    $cookie = null;
    foreach ($response['headers'] as $header) {
        if (stripos($header, 'Set-Cookie: ZVLSESSID=') === 0) {
            $cookie = explode(';', substr($header, strlen('Set-Cookie: ')))[0];
            break;
        }
    }
    $data = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
    if ($cookie === null) {
        throw new RuntimeException('Session cookie was not issued by the HTTP test server.');
    }
    return [$cookie, (string) $data['csrf_token']];
}

try {
    $base = 'http://127.0.0.1:' . $port;
    $ready = false;
    for ($attempt = 0; $attempt < 40; $attempt++) {
        $probe = @file_get_contents($base . '/__test/session?user_id=' . $adminId);
        if ($probe !== false) {
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        throw new RuntimeException('HTTP test server did not become ready. ' . (string) file_get_contents($log));
    }

    [$editorCookie, $editorCsrf] = seed_http_session($base, $editorId);
    $editorUsers = http_request($base . '/admin/users.php', $editorCookie);
    http_role_check($editorUsers['status'] === 403, 'editor is denied access to admin-only account management');
    $editorVideos = http_request($base . '/admin/videos.php', $editorCookie);
    http_role_check($editorVideos['status'] === 200, 'editor can access video management');

    $editorReview = http_request($base . '/admin/videos.php', $editorCookie, [
        'csrf_token' => $editorCsrf,
        'action' => 'review',
        'id' => (string) $videoId,
        'rights_status' => 'approved',
        'rights_notes' => 'Should not be accepted from editor',
        'rights_evidence_url' => 'https://example.test/permission',
    ]);
    $status = $pdo->prepare('SELECT rights_status FROM videos WHERE id = :id');
    $status->execute(['id' => $videoId]);
    http_role_check($status->fetchColumn() === 'unreviewed', 'editor cannot approve video rights through a forged POST');
    $editorPublish = http_request($base . '/admin/videos.php', $editorCookie, [
        'csrf_token' => $editorCsrf,
        'action' => 'publish',
        'id' => (string) $videoId,
    ]);
    $publication = $pdo->prepare('SELECT publication_status FROM videos WHERE id = :id');
    $publication->execute(['id' => $videoId]);
    http_role_check($publication->fetchColumn() === 'draft', 'editor cannot publish through a forged POST');

    [$adminCookie, $adminCsrf] = seed_http_session($base, $adminId);
    $adminUsers = http_request($base . '/admin/users.php', $adminCookie);
    http_role_check($adminUsers['status'] === 200, 'admin can access account management');
    $adminReview = http_request($base . '/admin/videos.php', $adminCookie, [
        'csrf_token' => $adminCsrf,
        'action' => 'review',
        'id' => (string) $videoId,
        'rights_status' => 'approved',
        'rights_notes' => 'Verified rights evidence for CI',
        'rights_evidence_url' => 'https://example.test/permission',
    ]);
    $status->execute(['id' => $videoId]);
    http_role_check($status->fetchColumn() === 'approved', 'admin can approve rights with evidence');
    $adminPublish = http_request($base . '/admin/videos.php', $adminCookie, [
        'csrf_token' => $adminCsrf,
        'action' => 'publish',
        'id' => (string) $videoId,
    ]);
    $publication->execute(['id' => $videoId]);
    http_role_check($publication->fetchColumn() === 'published', 'admin can publish a video after rights approval');

    $adminReject = http_request($base . '/admin/videos.php', $adminCookie, [
        'csrf_token' => $adminCsrf,
        'action' => 'review',
        'id' => (string) $videoId,
        'rights_status' => 'rejected',
        'rights_notes' => 'Rights evidence withdrawn for regression test',
        'rights_evidence_url' => 'https://example.test/withdrawn',
    ]);
    $status->execute(['id' => $videoId]);
    $publication->execute(['id' => $videoId]);
    http_role_check(
        $status->fetchColumn() === 'rejected' && $publication->fetchColumn() === 'draft',
        'withdrawing video rights automatically returns publication to draft'
    );

    $adminReapprove = http_request($base . '/admin/videos.php', $adminCookie, [
        'csrf_token' => $adminCsrf,
        'action' => 'review',
        'id' => (string) $videoId,
        'rights_status' => 'approved',
        'rights_notes' => 'Rights evidence re-verified for regression test',
        'rights_evidence_url' => 'https://example.test/permission',
    ]);
    $status->execute(['id' => $videoId]);
    $publication->execute(['id' => $videoId]);
    http_role_check(
        $status->fetchColumn() === 'approved' && $publication->fetchColumn() === 'draft',
        're-approval does not republish a video without a new explicit publish action'
    );

    $invalidReview = http_request($base . '/admin/videos.php', $adminCookie, [
        'csrf_token' => $adminCsrf,
        'action' => 'review',
        'id' => (string) $videoId,
        'rights_status' => 'invalid-status',
        'rights_notes' => 'Invalid status regression test',
        'rights_evidence_url' => 'https://example.test/permission',
    ]);
    $status->execute(['id' => $videoId]);
    http_role_check(
        $status->fetchColumn() === 'approved'
        && str_contains($invalidReview['body'], 'Status pemeriksaan tidak valid')
        && !str_contains($invalidReview['body'], 'Persetujuan hak publikasi membutuhkan'),
        'invalid video rights status preserves the specific validation error without changing approval'
    );

    echo "Completed {$checks} HTTP role checks.\n";
} finally {
    proc_terminate($process);
    proc_close($process);
    @unlink($log);
    $pdo->prepare("DELETE FROM audit_logs WHERE entity_type = 'video' AND entity_id = :id")->execute(['id' => $videoId]);
    $pdo->prepare('DELETE FROM videos WHERE id = :id')->execute(['id' => $videoId]);
    $pdo->prepare('DELETE FROM users WHERE id IN (?, ?)')->execute([$adminId, $editorId]);
}
