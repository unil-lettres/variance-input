<?php

namespace App\Services;

/** Read the published legacy mirror until the reader/storage cutover. */
class PublicCatalogueStorage
{
    public const COMPONENTS = ['d.xhtml', 'i.xhtml', 'r.xhtml', 's.xhtml', 'source.xhtml', 'target.xhtml'];

    public function hasComparison(string $author, string $work, string $comparison): bool
    {
        foreach ([$author, $work, $comparison] as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || preg_match('~[/\\\\\x00]~', $segment)) {
                return false;
            }
        }
        foreach (self::COMPONENTS as $file) {
            if (! $this->publishedFile("$author/$work/$comparison/$file")) {
                return false;
            }
        }
        return true;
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

    private function publishedFile(string $relative): bool
    {
        $root = realpath(config('public_catalogue.published_root'));
        if ($root === false) {
            return false;
        }
        $path = realpath($root.'/'.$relative);
        return $path !== false && str_starts_with($path, $root.DIRECTORY_SEPARATOR) && is_file($path);
    }
}
