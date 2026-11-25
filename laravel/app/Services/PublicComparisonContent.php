<?php

namespace App\Services;

/** A complete checked fragment set; templates request validated content explicitly. */
final readonly class PublicComparisonContent
{
    public function __construct(
        private array $html,
        public array $sha256,
        public array $byteSizes,
    ) {}

    public function componentHtml(string $component): ?string
    {
        return $this->html[$component] ?? null;
    }
}
