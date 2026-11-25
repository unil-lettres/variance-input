<?php

namespace App\Services;

/** Read the published legacy mirror until the reader/storage cutover. */
class PublicCatalogueStorage
{
    public const COMPONENTS = ['d.xhtml', 'i.xhtml', 'r.xhtml', 's.xhtml', 'source.xhtml', 'target.xhtml'];

    public static function allowsPublicScope(?string $scope): bool
    {
        return $scope === null || $scope === 'prod';
    }

    public function hasComparison(string $author, string $work, string $comparison): bool
    {
        return $this->comparisonFiles($author, $work, $comparison) !== null;
    }

    /** @return array<string, string>|null Checked paths, never executable includes. */
    public function comparisonFiles(string $author, string $work, string $comparison): ?array
    {
        foreach ([$author, $work, $comparison] as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || preg_match('~[/\\\\\x00]~', $segment)) {
                return null;
            }
        }
        $files = [];
        foreach (self::COMPONENTS as $file) {
            $path = $this->publishedFile("$author/$work/$comparison/$file");
            if ($path === null) {
                return null;
            }
            $files[$file] = $path;
        }
        return $files;
    }

    public function notice(array $work): ?string
    {
        $file = trim((string) ($work['w_pdf'] ?? ''));
        if ($file === '' && $work['w_is_legacy']) {
            $file = $work['w_id'].'.pdf';
        }
        $file = basename($file);
        return $file !== '' && $this->publishedFile('pdf/'.$file) ? '/uploads/pdf/'.rawurlencode($file) : null;
    }

    private function publishedFile(string $relative): ?string
    {
        $configuredRoot = config('public_catalogue.published_root');
        // An absent/relative root must never fall back to the process directory.
        if (! is_string($configuredRoot) || ! str_starts_with($configuredRoot, DIRECTORY_SEPARATOR)
            || str_contains($configuredRoot, "\0")) {
            return null;
        }
        $root = realpath($configuredRoot);
        if ($root === false || ! is_dir($root)) {
            return null;
        }
        $path = realpath($root.'/'.$relative);
        return $path !== false && str_starts_with($path, $root.DIRECTORY_SEPARATOR)
            && is_file($path) && is_readable($path) ? $path : null;
    }
}
