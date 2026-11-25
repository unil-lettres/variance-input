<?php

namespace App\Services;

/** Read a bounded complete copy; no PHP includes, regeneration or cache writes. */
class PublicComparisonContentLoader
{
    public function __construct(
        private readonly PublicCatalogueStorage $storage,
        private readonly PublicComparisonMarkup $markup,
        private readonly int $maxComponentBytes = 4 * 1024 * 1024,
        private readonly int $maxComparisonBytes = 16 * 1024 * 1024,
    ) {}

    public function load(ResolvedPublicComparison $comparison): PublicComparisonContent
    {
        $paths = $this->paths($comparison);
        $stats = [];
        $handles = [];
        $bytes = [];
        $hashes = [];
        $sizes = [];
        $total = 0;
        try {
            foreach ($paths as $name => $path) {
                $stats[$name] = $this->stat($path);
                $total += $stats[$name]['size'];
                if ($stats[$name]['size'] > $this->maxComponentBytes || $total > $this->maxComparisonBytes) {
                    throw new PublicComparisonContentException('content_too_large');
                }
            }
            foreach ($paths as $name => $path) {
                $handle = @fopen($path, 'rb');
                if ($handle === false) {
                    throw new PublicComparisonContentException('file_unavailable');
                }
                $handles[$name] = $handle;
                $this->unchanged($stats[$name], fstat($handle));
                // Recheck containment after opening and before reading any bytes.
                if ($this->paths($comparison) !== $paths) {
                    throw new PublicComparisonContentException('publication_changed');
                }
                $content = @stream_get_contents($handle, $this->maxComponentBytes + 1);
                if ($content === false) {
                    throw new PublicComparisonContentException('file_unavailable');
                }
                $this->unchanged($stats[$name], fstat($handle));
                if (strlen($content) !== $stats[$name]['size']) {
                    throw new PublicComparisonContentException('publication_changed');
                }
                if (! mb_check_encoding($content, 'UTF-8')) {
                    throw new PublicComparisonContentException('invalid_encoding');
                }
                if (in_array($name, ['source.xhtml', 'target.xhtml'], true) && trim($content) === '') {
                    throw new PublicComparisonContentException('empty_text');
                }
                $bytes[$name] = $content;
                $hashes[$name] = hash('sha256', $content);
                $sizes[$name] = strlen($content);
            }
            // Re-reading held descriptors also detects same-size in-place changes
            // hidden by second-resolution filesystem timestamps.
            foreach ($handles as $name => $handle) {
                if (! @rewind($handle)) {
                    throw new PublicComparisonContentException('file_unavailable');
                }
                $again = @stream_get_contents($handle, $this->maxComponentBytes + 1);
                if ($again === false || hash('sha256', $again) !== $hashes[$name]) {
                    throw new PublicComparisonContentException('publication_changed');
                }
                $this->unchanged($stats[$name], fstat($handle));
                $this->unchanged($stats[$name], $this->stat($paths[$name]));
            }
            if ($this->paths($comparison) !== $paths) {
                throw new PublicComparisonContentException('publication_changed');
            }
        } finally {
            foreach ($handles as $handle) {
                fclose($handle);
            }
        }
        $html = [];
        foreach ($bytes as $name => $content) {
            $html[$name] = $this->markup->present($content);
        }
        return new PublicComparisonContent($html, $hashes, $sizes);
    }

    private function paths(ResolvedPublicComparison $comparison): array
    {
        clearstatcache(true);
        $paths = $this->storage->comparisonFiles($comparison->author['folder'], $comparison->work['folder'], $comparison->comparison['folder']);
        if ($paths === null) {
            throw new PublicComparisonContentException('file_unavailable');
        }
        foreach (PublicCatalogueStorage::COMPONENTS as $name) {
            if (($paths[$name] ?? null) !== $comparison->componentPath($name)) {
                throw new PublicComparisonContentException('publication_changed');
            }
        }
        return $paths;
    }

    private function stat(string $path): array
    {
        clearstatcache(true, $path);
        $stat = @stat($path);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000) {
            throw new PublicComparisonContentException('file_unavailable');
        }
        return $stat;
    }

    private function unchanged(array $before, array|false $after): void
    {
        foreach (['dev', 'ino', 'mode', 'size', 'mtime', 'ctime'] as $key) {
            if ($after === false || $before[$key] !== $after[$key]) {
                throw new PublicComparisonContentException('publication_changed');
            }
        }
    }
}
