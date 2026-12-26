<?php

namespace App\Support;

final class DownloadLink
{
    private const DRIVE_HOSTS = ['drive.google.com', 'drive.usercontent.google.com', 'docs.google.com'];

    // Only the file ID is used to construct a request to the Drive API.
    public static function driveFileId(string $url): ?string
    {
        $parts = parse_url($url);
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));
        if (! in_array($host, self::DRIVE_HOSTS, true) || ($parts['port'] ?? 443) !== 443) {
            return null;
        }

        $path = $parts['path'] ?? '';
        if (preg_match('~^/file/(?:u/\d+/)?d/([A-Za-z0-9_-]+)(?:/view|/preview|/edit)?/?$~D', $path, $match)) {
            return $match[1];
        }
        if (in_array($path, ['/open', '/uc', '/download'], true)) {
            parse_str($parts['query'] ?? '', $query);
            if (is_string($query['id'] ?? null) && preg_match('/^[A-Za-z0-9_-]+$/D', $query['id'])) {
                return $query['id'];
            }
        }

        return null;
    }

    // Only accept Drive's file links. API and temporary delivery URLs can contain credentials.
    public static function valid(?string $url): bool
    {
        if (! $url || strlen($url) > 4096 || ! str_starts_with(strtolower($url), 'https://')
            || ! filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, '\\')
            || preg_match('/%(?:0a|0d|00)/i', $url)) {
            return false;
        }

        $parts = parse_url($url);
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));
        if (isset($parts['user']) || isset($parts['pass']) || ! str_contains($host, '.')
            || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            return false;
        }

        // Never fall back to a public redirect for an unsupported Drive URL.
        if (in_array($host, self::DRIVE_HOSTS, true)) {
            return self::driveFileId($url) !== null;
        }
        if (preg_match('/(?:^|[.-])(?:drive|docs)\.googleusercontent\.com$/D', $host) || $host === 'drive.googleapis.com'
            || (str_ends_with($host, '.googleapis.com') && str_starts_with($parts['path'] ?? '', '/drive/'))) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE);
        }

        return (bool) preg_match('/\.[a-z][a-z0-9-]*$/D', $host);
    }
}
