<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PublicReaderChapters
{
    public function forComparison(ResolvedPublicComparison $comparison): array
    {
        // Historical chapters have only a folder key, not a comparison FK.
        // A folder shared by different works/drafts cannot safely identify chapters.
        $owners = DB::table('comparisons')->where('folder', $comparison->comparison['folder'])->limit(2)->get(['id', 'folder']);
        if ($owners->count() !== 1 || (int) $owners[0]->id !== $comparison->comparison['id']
            || $owners[0]->folder !== $comparison->comparison['folder']) return ['state' => 'ambiguous', 'rows' => []];
        $rows = DB::table('chapters')->where('folder', $comparison->comparison['folder'])->orderBy('id')->limit(2001)
            ->get(['id', 'folder', 'level', 'chapter_parent', 'label_source', 'label_target',
                'start_line_source', 'start_line_target', 'id_tome_source', 'id_tome_target']);
        if ($rows->count() > 2000) return ['state' => 'unavailable', 'rows' => []];
        $children = [];
        foreach ($rows as $row) {
            if ($row->folder !== $comparison->comparison['folder']) return ['state' => 'unavailable', 'rows' => []];
            foreach (['level', 'label_source', 'label_target', 'start_line_source', 'start_line_target'] as $field) {
                if (! is_string($row->{$field}) || ! mb_check_encoding($row->{$field}, 'UTF-8') || strlen($row->{$field}) > 1000) return ['state' => 'unavailable', 'rows' => []];
            }
            foreach (['id_tome_source', 'id_tome_target'] as $field) {
                if (! preg_match('/\A[0-9]{1,3}\z/', (string) $row->{$field})) return ['state' => 'unavailable', 'rows' => []];
            }
            $children[(int) $row->chapter_parent][] = $row;
        }
        $ordered = []; $seen = [];
        $visit = function (int $parent, int $depth) use (&$visit, &$ordered, &$seen, $children): bool {
            if ($depth > 20) return false;
            foreach ($children[$parent] ?? [] as $row) {
                if (isset($seen[$row->id])) return false;
                $seen[$row->id] = true;
                $ordered[] = (array) $row;
                if (! $visit((int) $row->id, $depth + 1)) return false;
            }
            return true;
        };
        if (! $visit(0, 0) || count($seen) !== $rows->count()) return ['state' => 'unavailable', 'rows' => []];
        return ['state' => $ordered === [] ? 'empty' : 'available', 'rows' => $ordered];
    }
}
