<?php

namespace App\Services;

class PublicReaderMedia
{
    public const MAX_PAGES = 5000;

    public function __construct(private readonly PublicReaderFile $files) {}

    /** Preserve every manifest position. One invalid entry rejects the role, not the text. */
    public function manifest(ResolvedPublicComparison $comparison, string $role): array
    {
        if (! in_array($role, ['source', 'target'], true)) return ['state' => 'unavailable', 'files' => []];
        $version = $comparison->{$role}['folder'];
        if (! is_string($version) || ! preg_match('/\A[A-Za-z0-9_-]{1,255}\z/', $version)) return ['state' => 'unavailable', 'files' => []];
        $directory = $comparison->author['folder'].'/'.$comparison->work['folder'].'/'.$version;
        $base = strtolower($comparison->author['folder'].'--'.$comparison->work['folder'].'--'.$comparison->comparison['folder']);
        $bytes = $this->files->read($directory.'/images_'.$role.'_'.$base.'.json', 1024 * 1024);
        if ($bytes === null) return ['state' => 'unavailable', 'files' => []];
        try { $entries = json_decode($bytes, false, 8, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return ['state' => 'unavailable', 'files' => []]; }
        if (! is_array($entries) || count($entries) > self::MAX_PAGES) return ['state' => 'unavailable', 'files' => []];
        $files = [];
        foreach ($entries as $entry) {
            if (! is_object($entry)) return ['state' => 'unavailable', 'files' => []];
            $url = $entry->big ?? $entry->small ?? null;
            $prefix = '/uploads/'.$directory.'/';
            if (! is_string($url) || ! str_starts_with($url, $prefix)) return ['state' => 'unavailable', 'files' => []];
            $name = substr($url, strlen($prefix));
            if (str_contains($name, '..') || ! preg_match('/\A[A-Za-z0-9_][A-Za-z0-9_.-]{0,199}\.(?:jpe?g|png)\z/i', $name)) return ['state' => 'unavailable', 'files' => []];
            $files[] = $directory.'/'.$name;
        }
        return ['state' => $files === [] ? 'empty' : 'available', 'files' => $files];
    }

    /** Only generated ordinal URLs enter the view, never paths from a manifest. */
    public function describe(ResolvedPublicComparison $comparison): array
    {
        $result = [];
        foreach (['source', 'target'] as $role) {
            $manifest = $this->manifest($comparison, $role);
            $result[$role] = ['state' => $manifest['state'], 'count' => count($manifest['files']),
                'base' => '/reader-preview'.$comparison->href.'/facsimiles/'.$role.'/'];
        }
        return $result;
    }

    public function image(ResolvedPublicComparison $comparison, string $role, int $index): ?array
    {
        $manifest = $this->manifest($comparison, $role);
        $file = $manifest['files'][$index - 1] ?? null;
        if ($file === null) return null;
        $bytes = $this->files->read($file, 24 * 1024 * 1024);
        if ($bytes === null) return null;
        $size = @getimagesizefromstring($bytes);
        if ($size === false || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
            || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 100000000) return null;
        $mime = $size[2] === IMAGETYPE_PNG ? 'image/png' : 'image/jpeg';
        if ((new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime) return null;
        return ['bytes' => $bytes, 'mime' => $mime];
    }
}
