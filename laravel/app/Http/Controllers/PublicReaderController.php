<?php

namespace App\Http\Controllers;

use App\Services\PublicComparisonContentException;
use App\Services\PublicComparisonContentLoader;
use App\Services\PublicComparisonResolver;
use App\Services\PublicReaderMedia;
use App\Services\PublicReaderChapters;
use App\Services\PublicReaderCatalogue;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PublicReaderController extends Controller
{
    public function __invoke(Request $request, PublicComparisonResolver $resolver, PublicComparisonContentLoader $loader,
        PublicReaderMedia $mediaLoader, PublicReaderChapters $chapterLoader, PublicReaderCatalogue $readerCatalogue,
        string $author, string $work, string $comparison): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_if($request->headers->get('X-Forwarded-Prefix') !== null && $request->headers->get('X-Forwarded-Prefix') !== '', 404);
        // The proxy preserves the original URI. Reject encoded aliases and
        // normalization tricks, even when the framework decoded valid segments.
        $path = explode('?', $request->getRequestUri(), 2)[0];
        abort_unless(preg_match('~\A/reader-preview/[A-Za-z0-9_-]{1,255}/[A-Za-z0-9_-]{1,255}/comparaison/[A-Za-z0-9_-]{1,255}\z~', $path), 404);
        $resolved = $resolver->resolve($author, $work, $comparison);
        abort_if($resolved === null, 404);
        $content = null;
        $status = 200;
        try {
            $content = $loader->load($resolved);
        } catch (PublicComparisonContentException $error) {
            $status = in_array($error->reason, ['file_unavailable', 'publication_changed'], true) ? 503 : 422;
        }
        $media = $content === null ? [] : $mediaLoader->describe($resolved);
        $chapters = $content === null ? ['state' => 'empty', 'rows' => []] : $chapterLoader->forComparison($resolved);
        $comparisons = $resolver->forWork($resolved);
        $catalogue = $content === null ? [] : $readerCatalogue->forReader($resolved);
        $response = response()->view('public.reader', compact('resolved', 'content', 'status', 'media', 'chapters', 'comparisons', 'catalogue'), $status);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; connect-src 'none'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        if ($status === 503) {
            $response->headers->set('Retry-After', '5');
        }
        return $response;
    }
}
