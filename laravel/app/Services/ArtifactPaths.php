<?php

namespace App\Services;

/**
 * Compatibility paths over the existing layout; no moves or file selection.
 * Consumers retain their own authorization, existence and symlink policies.
 */
final class ArtifactPaths
{
    /** Internal relative names only; adapters preserve distinct mounts and spelling. */
    public function editorialPath(string $relative): string
    {
        return storage_path('app/public/'.$relative);
    }

    public function editorialRoot(): string
    {
        return storage_path('app/public');
    }

    public function publicAliasPath(string $relative): string
    {
        return public_path($relative);
    }

    public function legacyMirrorPath(string $relative): string
    {
        return base_path('../variance/'.$relative);
    }

    /** Default input for the historical import command; --assets-root still wins. */
    public function legacyImportRoot(): string
    {
        return base_path('../variance');
    }

    /** Historical fixed mount alias; do not merge with the app-relative mirror. */
    public function legacyRuntimePath(string $relative): string
    {
        return '/var/www/variance/'.$relative;
    }

    public function privatePath(string $relative): string
    {
        return storage_path('app/private/'.$relative);
    }

    public function facsimileRelative(?string $author, ?string $work, ?string $version): string
    {
        return "uploads/{$author}/{$work}/{$version}";
    }

    public function facsimileQueueRelative(?string $author, ?string $work, ?string $version): string
    {
        return "facsimile_queue/{$author}/{$work}/{$version}";
    }

    public function facsimileCancelMarker(int $versionId): string
    {
        return $this->privatePath('facsimile_cancel/'.$versionId.'.flag');
    }

    public function facsimileBackup(int $versionId): string
    {
        return $this->privatePath('facsimile_backups/'.$versionId);
    }

    public function versionSourceRelative(?string $folder, string $extension): string
    {
        return "uploads/versions/{$folder}.{$extension}";
    }

    public function versionSource(?string $folder, string $extension): string
    {
        return $this->editorialPath($this->versionSourceRelative($folder, $extension));
    }

    /** Ordered locations only; each caller retains its existing fallback policy. */
    public function versionXmlLocations(?string $folder): array
    {
        $relative = $this->versionSourceRelative($folder, 'xml');

        return [
            $this->editorialPath($relative),
            $this->publicAliasPath($relative),
            $this->legacyMirrorPath($relative),
        ];
    }

    public function comparisonDraftRelative(?string $author, ?string $work, int $comparisonId): string
    {
        return "uploads/{$author}/{$work}/comparisons/{$comparisonId}";
    }

    public function comparisonDraft(?string $author, ?string $work, int $comparisonId): string
    {
        return $this->editorialPath($this->comparisonDraftRelative($author, $work, $comparisonId));
    }

    public function mediteInputsRelative(?int $comparisonId = null): string
    {
        return 'uploads/__medite_inputs'.($comparisonId === null ? '' : '/'.$comparisonId);
    }

    /** Same shared file viewed by Laravel and Medite; do not realpath a remote path. */
    public function mediteInputPaths(?string $folder, int $comparisonId): array
    {
        $directory = $this->mediteInputsRelative($comparisonId);
        $relative = $directory."/{$folder}.xml";

        return [
            'local_directory' => $this->legacyMirrorPath($directory),
            'local' => $this->legacyMirrorPath($relative),
            'remote' => '/app/'.$relative,
        ];
    }

    /** Names match the existing Flask request contract; Python keeps its mirrors. */
    public function mediteOutputPaths(?string $author, ?string $work, int $comparisonId, ?string $source, ?string $target): array
    {
        $directory = '/app/'.$this->comparisonDraftRelative($author, $work, $comparisonId);

        return [
            'xhtml_output_dir' => $directory,
            'output_xml' => "{$directory}/{$source}-{$target}.xml",
        ];
    }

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
