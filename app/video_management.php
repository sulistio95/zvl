<?php
declare(strict_types=1);

require_once __DIR__ . '/audit.php';

/**
 * Update video metadata and revoke rights/publication approval when the
 * underlying YouTube video changes. The audit record is part of the transaction.
 */
function update_video_metadata(PDO $pdo, int $userId, int $videoId, array $current, array $data): bool
{
    $oldVideoId = (string) ($current['youtube_video_id'] ?? '');
    $newVideoId = (string) ($data['youtube_video_id'] ?? '');
    if ($videoId < 1 || preg_match('/^[A-Za-z0-9_-]{11}$/', $newVideoId) !== 1) {
        throw new InvalidArgumentException('Invalid video identifier.');
    }

    $sourceChanged = !hash_equals($oldVideoId, $newVideoId);
    if ($sourceChanged) {
        $sql = "UPDATE videos
                SET channel_id = :channel_id, title = :title, slug = :slug,
                    description = :description, youtube_url = :url, youtube_video_id = :video_id,
                    rights_status = 'unreviewed', rights_notes = NULL, rights_evidence_url = NULL,
                    reviewed_by = NULL, reviewed_at = NULL,
                    publication_status = 'draft', published_at = NULL,
                    embed_available = NULL, embed_checked_at = NULL
                WHERE id = :id";
    } else {
        $sql = 'UPDATE videos
                SET channel_id = :channel_id, title = :title, slug = :slug,
                    description = :description, youtube_url = :url
                WHERE id = :id';
    }

    $params = [
        'channel_id' => !empty($data['channel_id']) ? (int) $data['channel_id'] : null,
        'title' => (string) ($data['title'] ?? ''),
        'slug' => (string) ($data['slug'] ?? ''),
        'description' => ($data['description'] ?? '') !== '' ? (string) $data['description'] : null,
        'url' => (string) ($data['youtube_url'] ?? ''),
        'id' => $videoId,
    ];
    if ($sourceChanged) {
        $params['video_id'] = $newVideoId;
    }

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Video metadata update did not affect one row.');
        }

        write_audit_log($pdo, $userId, 'video.metadata_updated', 'video', $videoId, [
            'changed_fields' => ['title', 'slug', 'description', 'channel_id', 'youtube_url'],
            'source_changed' => $sourceChanged,
            'previous_youtube_video_id' => $sourceChanged ? $oldVideoId : null,
            'youtube_video_id' => $newVideoId,
        ]);

        if ($ownsTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return $sourceChanged;
}
