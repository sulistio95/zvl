<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/helpers.php';

$valid = [
    'https://www.youtube.com/watch?v=AbCdEf_1234' => 'AbCdEf_1234',
    'https://youtube.com/watch?feature=share&v=AbCdEf_1234' => 'AbCdEf_1234',
    'https://m.youtube.com/watch?v=AbCdEf_1234' => 'AbCdEf_1234',
    'https://youtu.be/AbCdEf_1234' => 'AbCdEf_1234',
    'https://www.youtu.be/AbCdEf_1234' => 'AbCdEf_1234',
    'https://youtube.com/embed/AbCdEf_1234' => 'AbCdEf_1234',
    'https://youtube.com/shorts/AbCdEf_1234' => 'AbCdEf_1234',
    'https://youtu.be/AbCdEf_1234?si=share' => 'AbCdEf_1234',
    'https://youtube.com:443/watch?v=AbCdEf_1234' => 'AbCdEf_1234',
];

$invalid = [
    'http://youtube.com/watch?v=AbCdEf_1234',
    '//youtube.com/watch?v=AbCdEf_1234',
    'https://youtube.com.evil.test/watch?v=AbCdEf_1234',
    'https://evil.test/watch?v=AbCdEf_1234',
    'https://user:pass@youtube.com/watch?v=AbCdEf_1234',
    'https://youtube.com:8443/watch?v=AbCdEf_1234',
    'https://youtube.com/watch?v=short',
    'https://youtu.be/AbCdEf_1234/extra',
    'https://youtube.com/embed/AbCdEf_1234/extra',
    'javascript://youtube.com/watch?v=AbCdEf_1234',
];

foreach ($valid as $url => $expected) {
    $actual = youtube_video_id_from_url($url);
    if ($actual !== $expected) {
        fwrite(STDERR, "Expected {$expected} for {$url}; got " . var_export($actual, true) . PHP_EOL);
        exit(1);
    }
}

foreach ($invalid as $url) {
    if (youtube_video_id_from_url($url) !== null) {
        fwrite(STDERR, "Unexpectedly accepted URL: {$url}" . PHP_EOL);
        exit(1);
    }
}


$validEvidence = [
    'https://example.org/permission',
    'https://creativecommons.org/licenses/by/4.0/',
];
$invalidEvidence = [
    'http://example.org/permission',
    'javascript://example.org/permission',
    'https://user:pass@example.org/permission',
    'not-a-url',
    '',
];
foreach ($validEvidence as $url) {
    if (!is_valid_https_evidence_url($url)) {
        fwrite(STDERR, "Unexpectedly rejected evidence URL: {$url}" . PHP_EOL);
        exit(1);
    }
}
foreach ($invalidEvidence as $url) {
    if (is_valid_https_evidence_url($url)) {
        fwrite(STDERR, "Unexpectedly accepted evidence URL: {$url}" . PHP_EOL);
        exit(1);
    }
}
$validChannels = [
    'https://www.youtube.com/@example_channel',
    'https://youtube.com/channel/UC1234567890123456789012',
    'https://www.youtube.com/c/example',
    'https://m.youtube.com/user/example',
];
$invalidChannels = [
    'http://www.youtube.com/@example_channel',
    'https://youtube.com.evil.test/@example_channel',
    'https://evil.test/@example_channel',
    'https://user:pass@youtube.com/@example_channel',
    'https://youtube.com:8443/@example_channel',
    'https://youtube.com/',
    'https://youtube.com/watch?v=AbCdEf_1234',
    'https://youtube.com/@ab',
    'https://youtube.com/@example_channel/extra',
    'https://youtube.com/@example_channel?feature=share',
];
foreach ($validChannels as $url) {
    if (!is_valid_youtube_channel_url($url)) {
        fwrite(STDERR, "Unexpectedly rejected channel URL: {$url}" . PHP_EOL);
        exit(1);
    }
}
foreach ($invalidChannels as $url) {
    if (is_valid_youtube_channel_url($url)) {
        fwrite(STDERR, "Unexpectedly accepted channel URL: {$url}" . PHP_EOL);
        exit(1);
    }
}

$validChannelIds = [
    'UC1234567890123456789012',
    'UCabcdefghijABCDEFGHIJ_12',
];
$invalidChannelIds = [
    '',
    '123456789012345678901234',
    'UC123',
    'UC12345678901234567890123',
    'UC123456789012345678901!',
];
foreach ($validChannelIds as $channelId) {
    if (!is_valid_youtube_channel_id($channelId)) {
        fwrite(STDERR, "Unexpectedly rejected channel ID: {$channelId}" . PHP_EOL);
        exit(1);
    }
}
foreach ($invalidChannelIds as $channelId) {
    if (is_valid_youtube_channel_id($channelId)) {
        fwrite(STDERR, "Unexpectedly accepted channel ID: {$channelId}" . PHP_EOL);
        exit(1);
    }
}
$channelUrl = 'https://www.youtube.com/channel/UC1234567890123456789012';
if (youtube_channel_id_from_url($channelUrl) !== 'UC1234567890123456789012') {
    fwrite(STDERR, 'Failed to extract channel ID from canonical channel URL.' . PHP_EOL);
    exit(1);
}
if (youtube_channel_id_from_url('https://www.youtube.com/@example_channel') !== null) {
    fwrite(STDERR, 'Unexpectedly extracted an ID from a handle URL.' . PHP_EOL);
    exit(1);
}

echo 'YouTube URL, channel URL, and rights-evidence validation tests passed (' . count($valid) . ' valid video URLs, ' . count($invalid) . ' invalid video URLs, ' . count($validEvidence) . ' valid evidence URLs, ' . count($invalidEvidence) . ' invalid evidence URLs).' . PHP_EOL;
