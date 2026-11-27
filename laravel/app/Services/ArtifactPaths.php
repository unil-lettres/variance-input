<?php

namespace App\Services;

/** Physical roots only. Consumers retain their own file/access validation. */
final class ArtifactPaths
{
    /** Compatibility backend: the existing published mirror, resolved on every use. */
    public function publishedRoot(): ?string
    {
        $configured = config('public_catalogue.published_root');
        // Never interpret absent or relative configuration as the process directory.
        if (! is_string($configured) || ! str_starts_with($configured, DIRECTORY_SEPARATOR)
            || str_contains($configured, "\0")) {
            return null;
        }
        $root = realpath($configured);
        return $root !== false && is_dir($root) ? $root : null;
    }
}
