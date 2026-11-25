<?php

namespace App\Services;

/** Bounded reads of exact published paths; never follow a manifest URL or symlink. */
class PublicReaderFile
{
    public function read(string $relative, int $limit): ?string
    {
        $path = $this->path($relative);
        if ($path === null) return null;
        $before = @stat($path);
        if (! $this->regular($before) || $before['size'] > $limit) return null;
        $handle = @fopen($path, 'rb');
        if ($handle === false) return null;
        try {
            if (! $this->same($before, fstat($handle)) || $this->path($relative) !== $path) return null;
            $bytes = stream_get_contents($handle, $limit + 1);
            if ($bytes === false || strlen($bytes) !== $before['size'] || ! rewind($handle)) return null;
            $again = stream_get_contents($handle, $limit + 1);
            clearstatcache(true, $path);
            if ($again !== $bytes || ! $this->same($before, fstat($handle)) || ! $this->same($before, @stat($path))
                || $this->path($relative) !== $path) return null;
            return $bytes;
        } finally {
            fclose($handle);
        }
    }

    private function path(string $relative): ?string
    {
        foreach (explode('/', $relative) as $segment) {
            if (! preg_match('/\A[A-Za-z0-9_][A-Za-z0-9_.-]{0,254}\z/', $segment) || str_contains($segment, '..')) return null;
        }
        $configured = config('public_catalogue.published_root');
        if (! is_string($configured) || ! str_starts_with($configured, '/') || str_contains($configured, "\0")) return null;
        clearstatcache(true);
        $root = realpath($configured);
        if ($root === false || ! is_dir($root)) return null;
        $expected = $root.'/'.$relative;
        $actual = realpath($expected);
        return $actual === $expected && is_file($actual) && is_readable($actual) ? $actual : null;
    }

    private function regular(array|false $stat): bool
    {
        return $stat !== false && ($stat['mode'] & 0170000) === 0100000;
    }

    private function same(array $before, array|false $after): bool
    {
        if (! $this->regular($after)) return false;
        foreach (['dev', 'ino', 'mode', 'size', 'mtime', 'ctime'] as $key) {
            if ($before[$key] !== $after[$key]) return false;
        }
        return true;
    }
}
