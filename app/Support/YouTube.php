<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class YouTube
{
    public static function id(?string $url): ?string
    {
        if (! $url || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['port'])) {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');
        $path = rtrim($parts['path'] ?? '', '/');
        $id = null;
        if ($host === 'youtu.be') {
            $id = substr($path, 1);
        } elseif (in_array($host, ['www.youtube.com', 'youtube.com', 'm.youtube.com', 'www.youtube-nocookie.com', 'youtube-nocookie.com'], true)) {
            if ($path === '/watch') {
                parse_str($parts['query'] ?? '', $query);
                $id = $query['v'] ?? null;
            } elseif (preg_match('~^/(?:embed|shorts|live)/([^/]+)$~D', $path, $match)) {
                $id = $match[1];
            }
        }

        return is_string($id) && preg_match('/^[a-zA-Z0-9_-]{11}$/D', $id) ? $id : null;
    }

    public static function url(string $id): string
    {
        return 'https://www.youtube.com/watch?v='.$id;
    }

    public static function preview(string $url): array
    {
        $id = self::id($url);
        if (! $id) {
            throw ValidationException::withMessages(['trailer' => 'Enter a valid HTTPS YouTube video link.']);
        }

        return Cache::remember("youtube-preview-$id", 900, function () use ($id) {
            try {
                $res = Http::connectTimeout(3)->timeout(6)->get('https://www.youtube.com/oembed', [
                    'url' => self::url($id), 'format' => 'json',
                ]);
                if ($res->ok() && $res->json('title') && $res->json('author_name')) {
                    return ['id' => $id, 'title' => $res->json('title'), 'channel' => $res->json('author_name')];
                }
            } catch (ConnectionException) {
                // A failed lookup must not replace a known trailer.
            }
            throw ValidationException::withMessages(['trailer' => 'YouTube could not verify this video. Check the link or try again later.']);
        });
    }
}
