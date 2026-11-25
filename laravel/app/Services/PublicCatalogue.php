<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PublicCatalogue
{
    public function __construct(private readonly PublicCatalogueStorage $storage) {}

    public function page(int $page = 1): array
    {
        $works = DB::table('works as w')->join('authors as a', 'a.id', '=', 'w.author_id')
            ->orderBy('a.order')->orderBy('a.id')
            ->select(['a.id as a_id', 'a.name as a_name', 'a.folder as a_folder',
                'w.id as w_id', 'w.title as w_title', 'w.folder as w_folder', 'w.desc as w_desc',
                'w.image_url as w_image', 'w.pdf_url as w_pdf', 'w.is_legacy as w_is_legacy', 'w.catalog_group'])
            ->get();
        $comparisons = DB::table('comparisons as c')
            ->join('versions as s', 's.id', '=', 'c.source_id')->join('versions as t', 't.id', '=', 'c.target_id')
            ->orderByRaw('CASE WHEN COALESCE(c.sort_order, c.number) IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('COALESCE(c.sort_order, c.number)')->orderBy('c.id')
            ->select(['s.work_id', 's.name as s_name', 't.name as t_name', 'c.folder as c_folder',
                'c.number as c_number', 'c.prefix_label as c_prefix_label', 'c.publication_scope'])
            ->get()->groupBy('work_id');
        $groups = ['main' => [], 'allographic' => []];
        // Keep the SQL author order, then the existing title-suffix year and ID order.
        foreach ($works->groupBy('a_id') as $authorWorks) {
            $authorWorks = $authorWorks->all();
            usort($authorWorks, fn ($a, $b) => [self::year($a->w_title), $a->w_id] <=> [self::year($b->w_title), $b->w_id]);
            foreach ($authorWorks as $row) {
                $work = (array) $row;
                $group = $work['catalog_group'] ?? 'main';
                if (! array_key_exists($group, $groups)) {
                    continue;
                }
                $work['comparisons'] = [];
                foreach ($comparisons->get($work['w_id'], []) as $comparison) {
                    // Draft/unknown scope never becomes public, even with a stale mirror.
                    if (! PublicCatalogueStorage::allowsPublicScope($comparison->publication_scope) || ! $this->storage->hasComparison($work['a_folder'], $work['w_folder'], $comparison->c_folder ?? '')) {
                        continue;
                    }
                    $item = (array) $comparison;
                    $prefix = (string) ($item['c_prefix_label'] ?? '');
                    if ($work['w_is_legacy']) {
                        $prefix .= $prefix !== '' && ! preg_match('/\s$/u', $prefix) ? ' ' : '';
                        $label = (isset($item['c_number']) ? $item['c_number'].'. ' : '').$prefix.$item['s_name'];
                    } else {
                        $prefix = trim($prefix);
                        if (stripos($prefix, 'auto') === 0) {
                            $prefix = '';
                        }
                        $label = ($item['c_number'] ?? count($work['comparisons']) + 1).'. '.trim(($prefix === '' ? '' : $prefix.' ').$item['s_name']);
                    }
                    $item['label'] = $label;
                    $item['short_source'] = self::shortLabel($label);
                    $item['short_target'] = self::shortLabel($item['t_name']);
                    $item['href'] = '/'.$work['a_folder'].'/'.$work['w_folder'].'/comparaison/'.$item['c_folder'];
                    $work['comparisons'][] = $item;
                }
                if ($work['comparisons'] === []) {
                    continue;
                }
                $work['notice'] = $this->storage->notice($work);
                $groups[$group][] = $work;
            }
        }
        $page = min(max(1, $page), intdiv(PHP_INT_MAX, 40));
        return ['main' => array_slice($groups['main'], ($page - 1) * 40, 40),
            'allographic' => $groups['allographic'], 'page' => $page,
            'pages' => max(1, (int) ceil(count($groups['main']) / 40))];
    }

    private static function year(string $title): int
    {
        return preg_match('/\(([0-9]{4})(?:[[:space:]]*[-–—][[:space:]]*[0-9]{4})?\)[[:space:]]*$/u', $title, $match) ? (int) $match[1] : PHP_INT_MAX;
    }

    private static function shortLabel(string $label): string
    {
        preg_match_all('/\X/u', $label, $characters);
        return count($characters[0]) > 40 ? implode('', array_slice($characters[0], 0, 39)).'…' : $label;
    }
}
