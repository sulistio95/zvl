<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/helpers.php';
require_once dirname(__DIR__) . '/app/audit.php';
require_once dirname(__DIR__) . '/app/video_management.php';

if (!$pdo instanceof PDO) {
    throw new RuntimeException('Test database is not configured.');
}

$checks = 0;
function video_check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $checks++;
    echo "PASS: {$message}\n";
}

$email = 'video-ci-' . bin2hex(random_bytes(6)) . '@example.test';
$hash = password_hash('Video-Test-Password-123!', PASSWORD_DEFAULT);
$pdo->prepare(
    "INSERT INTO users (name, email, password_hash, role, is_active)
     VALUES ('Video CI', :email, :hash, 'admin', 1)"
)->execute(['email' => $email, 'hash' => $hash]);
$userId = (int) $pdo->lastInsertId();

$categorySlug = 'video-ci-' . bin2hex(random_bytes(5));
$pdo->prepare('INSERT INTO categories (name, slug, is_active) VALUES (:name, :slug, 1)')
    ->execute(['name' => 'Video CI Category', 'slug' => $categorySlug]);
$categoryId = (int) $pdo->lastInsertId();

$videoIds = [];
try {
    $insert = $pdo->prepare(
        'INSERT INTO videos (title, slug, youtube_video_id, youtube_url, publication_status, rights_status)
         VALUES (:title, :slug, :youtube_id, :youtube_url, :publication, :rights)'
    );

    $fixtures = [
        ['draft-approved', 'draft', 'approved'],
        ['published-unreviewed', 'published', 'unreviewed'],
        ['published-rejected', 'published', 'rejected'],
        ['published-approved', 'published', 'approved'],
    ];

    foreach ($fixtures as $index => [$slugSuffix, $publication, $rights]) {
        $insert->execute([
            'title' => 'Video CI ' . $slugSuffix,
            'slug' => 'video-ci-' . $slugSuffix . '-' . bin2hex(random_bytes(3)),
            'youtube_id' => sprintf('Abcdefgh%03d', $index),
            'youtube_url' => 'https://www.youtube.com/watch?v=' . sprintf('Abcdefgh%03d', $index),
            'publication' => $publication,
            'rights' => $rights,
        ]);
        $videoIds[$slugSuffix] = (int) $pdo->lastInsertId();
    }

    $link = $pdo->prepare('INSERT INTO video_categories (video_id, category_id) VALUES (:video_id, :category_id)');
    $link->execute(['video_id' => $videoIds['published-approved'], 'category_id' => $categoryId]);

    $publicRows = $pdo->query(
        "SELECT id FROM videos
         WHERE publication_status = 'published' AND rights_status = 'approved'"
    )->fetchAll(PDO::FETCH_COLUMN);
    video_check(count($publicRows) === 1 && (int) $publicRows[0] === $videoIds['published-approved'],
        'public catalog query excludes drafts and videos without approved rights');

    $attempt = $pdo->prepare(
        "UPDATE videos SET publication_status = 'published', published_at = NOW()
         WHERE id = :id AND rights_status = 'approved'"
    );
    $attempt->execute(['id' => $videoIds['published-unreviewed']]);
    video_check($attempt->rowCount() === 0, 'publication gate refuses a video without rights approval');

    $attempt->execute(['id' => $videoIds['draft-approved']]);
    video_check($attempt->rowCount() === 1, 'publication gate permits a video with approved rights');

    $watch = $pdo->prepare(
        "SELECT id FROM videos
         WHERE slug = (SELECT slug FROM videos WHERE id = :id)
           AND publication_status = 'published'
           AND rights_status = 'approved'
         LIMIT 1"
    );
    $watch->execute(['id' => $videoIds['published-approved']]);
    video_check((int) $watch->fetchColumn() === $videoIds['published-approved'],
        'watch-page lookup returns approved published video');

    $watch->execute(['id' => $videoIds['published-rejected']]);
    video_check($watch->fetchColumn() === false, 'watch-page lookup hides rejected video');

    $categoryCheck = $pdo->prepare(
        'SELECT COUNT(*) FROM video_categories vc
         INNER JOIN categories c ON c.id = vc.category_id
         WHERE vc.video_id = :video_id AND c.is_active = 1'
    );
    $categoryCheck->execute(['video_id' => $videoIds['published-approved']]);
    video_check((int) $categoryCheck->fetchColumn() === 1, 'video-category association is queryable');

    video_check(
        youtube_embed_url('Abcdefghijk') === 'https://www.youtube-nocookie.com/embed/Abcdefghijk',
        'valid YouTube ID generates privacy-enhanced official embed URL'
    );
    video_check(youtube_embed_url('not-valid') === null, 'invalid YouTube ID cannot generate an embed URL');

    $pdo->beginTransaction();
    write_audit_log($pdo, $userId, 'video.categories_updated', 'video', $videoIds['published-approved'], [
        'category_ids' => [$categoryId],
    ]);
    $pdo->commit();
    $audit = $pdo->prepare(
        "SELECT COUNT(*) FROM audit_logs
         WHERE user_id = :user_id AND action = 'video.categories_updated' AND entity_id = :entity_id"
    );
    $audit->execute(['user_id' => $userId, 'entity_id' => $videoIds['published-approved']]);
    video_check((int) $audit->fetchColumn() === 1, 'video category update audit entry is persisted');


    $channelSlug = 'video-ci-channel-' . bin2hex(random_bytes(4));
    $pdo->prepare('INSERT INTO channels (channel_name, channel_url) VALUES (:name, :url)')
        ->execute(['name' => 'Video CI Channel', 'url' => 'https://www.youtube.com/@' . $channelSlug]);
    $channelId = (int) $pdo->lastInsertId();
    $approvedVideoId = $videoIds['published-approved'];
    $current = $pdo->query('SELECT * FROM videos WHERE id = ' . $approvedVideoId)->fetch();
    update_video_metadata($pdo, $userId, $approvedVideoId, $current, [
        'channel_id' => $channelId,
        'title' => $current['title'],
        'slug' => $current['slug'],
        'description' => $current['description'],
        'youtube_url' => $current['youtube_url'],
        'youtube_video_id' => $current['youtube_video_id'],
    ]);
    $channelCheck = $pdo->prepare('SELECT channel_id FROM videos WHERE id = :id');
    $channelCheck->execute(['id' => $approvedVideoId]);
    video_check((int) $channelCheck->fetchColumn() === $channelId, 'video metadata accepts an existing channel reference');
    try {
        update_video_metadata($pdo, $userId, $approvedVideoId, $current, [
            'channel_id' => 999999999,
            'title' => 'Invalid channel must not save',
            'slug' => $current['slug'],
            'description' => $current['description'],
            'youtube_url' => $current['youtube_url'],
            'youtube_video_id' => $current['youtube_video_id'],
        ]);
        throw new RuntimeException('Invalid channel ID was accepted.');
    } catch (InvalidArgumentException $exception) {
        video_check($exception->getMessage() === 'Kanal tidak ditemukan.', 'video metadata rejects a channel ID that does not exist');
    }
    $channelCheck->execute(['id' => $approvedVideoId]);
    video_check((int) $channelCheck->fetchColumn() === $channelId, 'invalid channel reference leaves the saved video association unchanged');
    try {
        update_video_metadata($pdo, $userId, $approvedVideoId, $current, [
            'channel_id' => 'not-a-number',
            'title' => 'Malformed channel must not save',
            'slug' => $current['slug'],
            'description' => $current['description'],
            'youtube_url' => $current['youtube_url'],
            'youtube_video_id' => $current['youtube_video_id'],
        ]);
        throw new RuntimeException('Malformed channel ID was accepted.');
    } catch (InvalidArgumentException $exception) {
        video_check($exception->getMessage() === 'Kanal tidak valid.', 'video metadata rejects a non-numeric channel ID');
    }

    $seedApproval = $pdo->prepare(
        "UPDATE videos
         SET rights_status = 'approved', rights_notes = 'Reviewed rights evidence',
             rights_evidence_url = 'https://example.test/permission',
             reviewed_by = :reviewer, reviewed_at = NOW(),
             publication_status = 'published', published_at = NOW(),
             embed_available = 1, embed_checked_at = NOW()
         WHERE id = :id"
    );
    $seedApproval->execute(['reviewer' => $userId, 'id' => $approvedVideoId]);
    $current = $pdo->query('SELECT * FROM videos WHERE id = ' . $approvedVideoId)->fetch();
    $sourceChanged = update_video_metadata($pdo, $userId, $approvedVideoId, $current, [
        'channel_id' => null,
        'title' => 'Video CI changed source',
        'slug' => $current['slug'],
        'description' => 'Changed source test',
        'youtube_url' => 'https://www.youtube.com/watch?v=NewVideoID1',
        'youtube_video_id' => 'NewVideoID1',
    ]);
    video_check($sourceChanged, 'changing the YouTube source is detected');
    $afterSourceChange = $pdo->query('SELECT * FROM videos WHERE id = ' . $approvedVideoId)->fetch();
    video_check(
        $afterSourceChange['rights_status'] === 'unreviewed'
        && $afterSourceChange['publication_status'] === 'draft'
        && $afterSourceChange['rights_notes'] === null
        && $afterSourceChange['rights_evidence_url'] === null
        && $afterSourceChange['reviewed_by'] === null
        && $afterSourceChange['reviewed_at'] === null
        && $afterSourceChange['published_at'] === null
        && $afterSourceChange['embed_available'] === null
        && $afterSourceChange['embed_checked_at'] === null,
        'changing the YouTube source clears prior rights, publication, and embed approval'
    );

    $restoreApproval = $pdo->prepare(
        "UPDATE videos
         SET rights_status = 'approved', rights_notes = 'Reviewed rights evidence',
             rights_evidence_url = 'https://example.test/permission',
             reviewed_by = :reviewer, reviewed_at = NOW(),
             publication_status = 'published', published_at = NOW()
         WHERE id = :id"
    );
    $restoreApproval->execute(['reviewer' => $userId, 'id' => $approvedVideoId]);
    $current = $pdo->query('SELECT * FROM videos WHERE id = ' . $approvedVideoId)->fetch();
    $sourceChanged = update_video_metadata($pdo, $userId, $approvedVideoId, $current, [
        'channel_id' => null,
        'title' => 'Video CI metadata only',
        'slug' => $current['slug'],
        'description' => 'Metadata-only edit',
        'youtube_url' => 'https://www.youtube.com/watch?v=NewVideoID1',
        'youtube_video_id' => 'NewVideoID1',
    ]);
    $afterMetadataEdit = $pdo->query('SELECT * FROM videos WHERE id = ' . $approvedVideoId)->fetch();
    video_check(
        !$sourceChanged
        && $afterMetadataEdit['rights_status'] === 'approved'
        && $afterMetadataEdit['publication_status'] === 'published'
        && $afterMetadataEdit['rights_evidence_url'] === 'https://example.test/permission',
        'metadata-only edits preserve existing rights approval and publication'
    );

    // Changing only the channel association must not be treated as a new video source.
    $secondChannelSlug = 'video-ci-channel-second-' . bin2hex(random_bytes(4));
    $pdo->prepare('INSERT INTO channels (channel_name, channel_url) VALUES (:name, :url)')
        ->execute(['name' => 'Video CI Second Channel', 'url' => 'https://www.youtube.com/@' . $secondChannelSlug]);
    $secondChannelId = (int) $pdo->lastInsertId();
    $seedApproval->execute(['reviewer' => $userId, 'id' => $approvedVideoId]);
    $current = $pdo->query('SELECT * FROM videos WHERE id = ' . $approvedVideoId)->fetch();
    $sourceChanged = update_video_metadata($pdo, $userId, $approvedVideoId, $current, [
        'channel_id' => $secondChannelId,
        'title' => $current['title'],
        'slug' => $current['slug'],
        'description' => $current['description'],
        'youtube_url' => $current['youtube_url'],
        'youtube_video_id' => $current['youtube_video_id'],
    ]);
    $afterChannelChange = $pdo->query('SELECT * FROM videos WHERE id = ' . $approvedVideoId)->fetch();
    video_check(
        !$sourceChanged
        && (int) $afterChannelChange['channel_id'] === $secondChannelId
        && $afterChannelChange['rights_status'] === 'approved'
        && $afterChannelChange['publication_status'] === 'published'
        && $afterChannelChange['rights_evidence_url'] === 'https://example.test/permission'
        && (int) $afterChannelChange['embed_available'] === 1
        && $afterChannelChange['embed_checked_at'] !== null,
        'changing only the channel association preserves video rights, publication, and embed review'
    );

    // Simulate another editor changing the source after this form loaded.
    // The stale form still submits NewVideoID1, so the service must compare it
    // with the locked database row rather than the stale page snapshot.
    $staleCurrent = $pdo->query('SELECT * FROM videos WHERE id = ' . $approvedVideoId)->fetch();
    $pdo->prepare(
        "UPDATE videos
         SET youtube_video_id = 'RaceVideo01',
             youtube_url = 'https://www.youtube.com/watch?v=RaceVideo01'
         WHERE id = :id"
    )->execute(['id' => $approvedVideoId]);
    $sourceChanged = update_video_metadata($pdo, $userId, $approvedVideoId, $staleCurrent, [
        'channel_id' => null,
        'title' => 'Video CI concurrent source edit',
        'slug' => $staleCurrent['slug'],
        'description' => 'Concurrent source edit test',
        'youtube_url' => 'https://www.youtube.com/watch?v=NewVideoID1',
        'youtube_video_id' => 'NewVideoID1',
    ]);
    $afterConcurrentEdit = $pdo->query('SELECT * FROM videos WHERE id = ' . $approvedVideoId)->fetch();
    video_check(
        $sourceChanged
        && $afterConcurrentEdit['youtube_video_id'] === 'NewVideoID1'
        && $afterConcurrentEdit['rights_status'] === 'unreviewed'
        && $afterConcurrentEdit['publication_status'] === 'draft',
        'concurrent source changes are detected from the locked database row and revoke approval'
    );

    echo "Completed {$checks} video publication checks.\n";
} finally {
    if (isset($secondChannelId)) {
        $pdo->prepare('DELETE FROM channels WHERE id = :id')->execute(['id' => $secondChannelId]);
    }
    if (isset($channelId)) {
        $pdo->prepare('DELETE FROM channels WHERE id = :id')->execute(['id' => $channelId]);
    }
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($videoIds !== []) {
        $ids = array_values($videoIds);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM audit_logs WHERE entity_type = 'video' AND entity_id IN ({$marks})")->execute($ids);
        $pdo->prepare("DELETE FROM videos WHERE id IN ({$marks})")->execute($ids);
    }
    $pdo->prepare('DELETE FROM categories WHERE id = :id')->execute(['id' => $categoryId]);
    $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $userId]);
}
