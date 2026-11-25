<?php

namespace App\Services;

/** Metadata and checked paths only: no XHTML is read, executed or rendered here. */
final readonly class ResolvedPublicComparison
{
    public function __construct(
        public array $author,
        public array $work,
        public array $comparison,
        public array $source,
        public array $target,
        public string $href,
        public ?string $notice,
        private array $componentPaths,
    ) {}

    /** Internal storage paths must never be included in a public response. */
    public function componentPath(string $component): ?string
    {
        return $this->componentPaths[$component] ?? null;
    }
}
