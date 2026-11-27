<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Resolve the published mirror without touching editorial datasets or caches. */
class PublicComparisonResolver
{
    public const MAX_WORK_COMPARISONS = 500;

    public function __construct(private readonly PublicCatalogueStorage $storage) {}

    public function resolve(string $author, string $work, string $comparison): ?ResolvedPublicComparison
    {
        // Inputs are already decoded by the caller. Never decode them a second time.
        foreach ([$author, $work, $comparison] as $segment) {
            if (strlen($segment) > 255 || ! preg_match('/\A[A-Za-z0-9_-]+\z/', $segment)) {
                return null;
            }
        }

        // Count identity candidates before scope/target validation: filtering first
        // could hide a conflicting draft or a corrupt cross-work relationship.
        $rows = $this->workQuery($author, $work)->where('c.folder', $comparison)->limit(2)->get();
        return $rows->count() === 1 ? $this->fromRow($rows->first(), $author, $work, $comparison) : null;
    }

    /** Published siblings of this exact work, without reading any XHTML body. */
    public function forWork(ResolvedPublicComparison $current): array
    {
        $author = $current->author['folder'];
        $work = $current->work['folder'];
        // Count identities using the same DB collation as resolve(), before
        // scope/relationship filters or LIMIT. A conflicting draft still counts.
        $rows = $this->workQuery($author, $work)
            ->selectRaw('COUNT(*) OVER (PARTITION BY c.folder) as identity_count')
            ->orderByRaw('CASE WHEN COALESCE(c.sort_order, c.number) IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('COALESCE(c.sort_order, c.number)')->orderBy('c.id')
            ->limit(self::MAX_WORK_COMPARISONS + 1)->get();
        if ($rows->count() > self::MAX_WORK_COMPARISONS) return ['state' => 'unavailable', 'items' => []];
        $items = [];
        foreach ($rows as $row) {
            if ((int) $row->identity_count !== 1 || (int) $row->work_id !== $current->work['id']
                || (int) $row->author_id !== $current->author['id'] || ! is_string($row->comparison_folder)
                || ! preg_match('/\A[A-Za-z0-9_-]{1,255}\z/', $row->comparison_folder)) continue;
            $resolved = $this->fromRow($row, $author, $work, $row->comparison_folder);
            if ($resolved === null) continue;
            $items[] = [
                'href' => PublicUrls::reader($resolved->href),
                'current' => $resolved->comparison['id'] === $current->comparison['id'],
                'source' => PublicComparisonLabels::source($resolved->work['is_legacy'],
                    $resolved->comparison['number'], $resolved->comparison['prefix_label'],
                    $resolved->source['name'], count($items) + 1),
                'target' => $resolved->target['name'],
            ];
        }
        return ['state' => 'available', 'items' => $items];
    }

    private function workQuery(string $author, string $work): Builder
    {
        return DB::table('comparisons as c')
            ->join('versions as s', 's.id', '=', 'c.source_id')
            ->join('works as w', 'w.id', '=', 's.work_id')
            ->join('authors as a', 'a.id', '=', 'w.author_id')
            ->leftJoin('versions as t', 't.id', '=', 'c.target_id')
            ->where('a.folder', $author)->where('w.folder', $work)
            ->select(['a.id as author_id', 'a.name as author_name', 'a.folder as author_folder',
                'w.id as work_id', 'w.title as work_title', 'w.folder as work_folder',
                'w.pdf_url', 'w.is_legacy as work_is_legacy',
                'c.id as comparison_id', 'c.folder as comparison_folder', 'c.number',
                'c.prefix_label', 'c.sort_order', 'c.publication_scope',
                's.id as source_id', 's.name as source_name', 's.folder as source_folder',
                't.id as target_id', 't.name as target_name', 't.folder as target_folder',
                't.work_id as target_work_id']);
    }

    private function fromRow(object $row, string $author, string $work, string $comparison): ?ResolvedPublicComparison
    {
        // SQL collations may ignore case or trailing spaces; filesystem identity cannot.
        if ($row->author_folder !== $author || $row->work_folder !== $work
            || $row->comparison_folder !== $comparison || $row->target_id === null
            || (int) $row->target_work_id !== (int) $row->work_id
            || ! PublicCatalogueStorage::allowsPublicScope($row->publication_scope)) {
            return null;
        }
        $files = $this->storage->comparisonFiles($author, $work, $comparison);
        if ($files === null) {
            return null;
        }

        return new ResolvedPublicComparison(
            author: ['id' => (int) $row->author_id, 'name' => $row->author_name, 'folder' => $author],
            work: ['id' => (int) $row->work_id, 'title' => $row->work_title, 'folder' => $work,
                'is_legacy' => (bool) $row->work_is_legacy],
            comparison: ['id' => (int) $row->comparison_id, 'folder' => $comparison,
                'number' => $row->number, 'prefix_label' => $row->prefix_label,
                'sort_order' => $row->sort_order, 'publication_scope' => $row->publication_scope],
            source: ['id' => (int) $row->source_id, 'name' => $row->source_name, 'folder' => $row->source_folder],
            target: ['id' => (int) $row->target_id, 'name' => $row->target_name, 'folder' => $row->target_folder],
            href: PublicUrls::comparison($author, $work, $comparison),
            notice: $this->storage->notice(['w_id' => $row->work_id, 'w_pdf' => $row->pdf_url,
                'w_is_legacy' => $row->work_is_legacy]),
            componentPaths: $files,
        );
    }
}
