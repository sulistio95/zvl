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

function youtube_embed_url(string $videoId): ?string
{
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
        return null;
    }

    return 'https://www.youtube-nocookie.com/embed/' . $videoId;
}
