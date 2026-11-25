<?php

namespace App\Http\Controllers;

use App\Services\PublicComparisonResolver;
use App\Services\PublicReaderMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PublicReaderMediaController extends Controller
{
    public function __invoke(Request $request, PublicComparisonResolver $resolver, PublicReaderMedia $media,
        string $author, string $work, string $comparison, string $role, string $index): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_if($request->headers->get('X-Forwarded-Prefix') !== null && $request->headers->get('X-Forwarded-Prefix') !== '', 404);
        $path = explode('?', $request->getRequestUri(), 2)[0];
        abort_unless(preg_match('~\A/reader-preview/[A-Za-z0-9_-]{1,255}/[A-Za-z0-9_-]{1,255}/comparaison/[A-Za-z0-9_-]{1,255}/facsimiles/(?:source|target)/[1-9][0-9]{0,3}\z~', $path), 404);
        abort_if((int) $index > PublicReaderMedia::MAX_PAGES, 404);
        $resolved = $resolver->resolve($author, $work, $comparison);
        abort_if($resolved === null, 404);
        $image = $media->image($resolved, $role, (int) $index);
        abort_if($image === null, 404);
        return response($image['bytes'], 200, ['Content-Type' => $image['mime'], 'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
