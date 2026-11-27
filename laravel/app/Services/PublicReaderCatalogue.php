<?php

namespace App\Services;

/** Compact metadata only; every destination is qualified by the reader resolver. */
class PublicReaderCatalogue
{
    public function __construct(
        private readonly PublicCatalogue $catalogue,
        private readonly PublicComparisonResolver $resolver,
    ) {}

    public function forReader(ResolvedPublicComparison $current): array
    {
        $groups = ['main' => [], 'allographic' => []];
        foreach ($this->catalogue->groups() as $group => $works) {
            if (! array_key_exists($group, $groups)) continue;
            foreach ($works as $work) {
                $anchor = null;
                foreach ($work['comparisons'] as $comparison) {
                    $anchor = $this->resolver->resolve($work['a_folder'], $work['w_folder'], $comparison['c_folder']);
                    if ($anchor !== null) break;
                }
                if ($anchor === null) continue;
                $siblings = $this->resolver->forWork($anchor);
                if ($siblings['state'] !== 'available' || $siblings['items'] === []) continue;
                $items = $siblings['items'];
                foreach ($items as &$item) {
                    $item['current'] = $item['href'] === PublicUrls::reader($current->href);
                }
                unset($item);
                $groups[$group][] = [
                    'author_id' => $anchor->author['id'], 'author' => $anchor->author['name'],
                    'title' => $anchor->work['title'], 'items' => $items,
                ];
            }
        }
        return $groups;
    }
}
