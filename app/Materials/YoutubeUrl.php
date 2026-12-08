<?php

namespace App\Materials;

final class YoutubeUrl
{
    public const MESSAGE = 'Tautan YouTube tidak valid. Gunakan tautan watch, youtu.be, embed, atau shorts.';

    public static function isId(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[A-Za-z0-9_-]{11}\z/', $id) === 1;
    }

    public static function extract(string $url): ?string
    {
        $url = trim($url);

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $host = (string) preg_replace('/^www\./', '', $host);
        $path = (string) ($parts['path'] ?? '');

        if (in_array($host, ['youtube.com', 'm.youtube.com', 'youtube-nocookie.com'], true)) {
            if (isset($parts['query'])) {
                parse_str((string) $parts['query'], $query);
                $id = $query['v'] ?? null;

                if (self::isId(is_string($id) ? $id : null)) {
                    return $id;
                }
            }

            if (preg_match('#/(?:embed|shorts|live)/([A-Za-z0-9_-]{11})(?:/|\z)#', $path, $matches) === 1) {
                return $matches[1];
            }

            return null;
        }

        if ($host === 'youtu.be') {
            $id = explode('/', trim($path, '/'))[0] ?? '';

            return self::isId($id) ? $id : null;
        }

        return null;
    }
}
