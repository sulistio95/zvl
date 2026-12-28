<?php
declare(strict_types=1);

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_name(array $config): string
{
    return (string) ($config['name'] ?? 'ZVL');
}

/**
 * Extract a YouTube video ID only from canonical HTTPS YouTube URLs.
 */
function youtube_video_id_from_url(string $url): ?string
{
    $parts = parse_url($url);
    if (!is_array($parts)
        || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
        || isset($parts['user'])
        || isset($parts['pass'])
        || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
        return null;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));
    $path = (string) ($parts['path'] ?? '');
    $id = null;

    if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
        $id = trim($path, '/');
    } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
        if ($path === '/watch') {
            parse_str((string) ($parts['query'] ?? ''), $query);
            $id = $query['v'] ?? null;
        } elseif (preg_match('~^/(?:embed|shorts)/([A-Za-z0-9_-]{11})$~', $path, $match)) {
            $id = $match[1];
        }
    }

    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) === 1 ? $id : null;
}

function youtube_embed_url(string $videoId): ?string
{
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
        return null;
    }

    return 'https://www.youtube-nocookie.com/embed/' . $videoId;
}

/**
 * Accept only recognizable HTTPS YouTube channel URL formats.
 */
function is_valid_youtube_channel_url(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts)
        || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
        || isset($parts['user'])
        || isset($parts['pass'])
        || (isset($parts['port']) && (int) $parts['port'] !== 443)
        || isset($parts['query'])
        || isset($parts['fragment'])) {
        return false;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));
    if (!in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
        return false;
    }

    $path = (string) ($parts['path'] ?? '');
    return preg_match(
        '~^/(?:@[A-Za-z0-9._-]{3,30}|channel/UC[A-Za-z0-9_-]{22}|c/[A-Za-z0-9._-]{1,100}|user/[A-Za-z0-9._-]{1,100})/?$~',
        $path
    ) === 1;
}

/**
 * Validate the canonical 24-character YouTube channel ID format.
 */
function is_valid_youtube_channel_id(string $channelId): bool
{
    return preg_match('/^UC[A-Za-z0-9_-]{22}$/', $channelId) === 1;
}

/**
 * Extract a channel ID only from a canonical /channel/ URL.
 */
function youtube_channel_id_from_url(string $url): ?string
{
    if (!is_valid_youtube_channel_url($url)) {
        return null;
    }

    $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
    if (preg_match('~^/channel/(UC[A-Za-z0-9_-]{22})/?$~', $path, $match) !== 1) {
        return null;
    }

    return $match[1];
}

/**
 * Validate an absolute HTTPS URL for rights evidence.
 */
function is_valid_https_evidence_url(string $url): bool
{
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }

    $parts = parse_url($url);
    return is_array($parts)
        && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
        && isset($parts['host'])
        && trim((string) $parts['host']) !== ''
        && !isset($parts['user'])
        && !isset($parts['pass']);
}
