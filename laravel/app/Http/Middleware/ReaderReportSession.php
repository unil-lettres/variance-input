<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Scope the report's web session before cookie/session middleware runs. */
class ReaderReportSession
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->is('reader-preview/*/signaler')) return $next($request);
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_if((string) $request->header('X-Forwarded-Prefix', '') !== '', 404);
        abort_unless(preg_match('~\A/reader-preview/[A-Za-z0-9_-]{1,255}/[A-Za-z0-9_-]{1,255}/comparaison/[A-Za-z0-9_-]{1,255}/signaler\z~', explode('?', $request->getRequestUri(), 2)[0]), 404);
        $original = config('session');
        config(['session.cookie' => $original['cookie'].'_reader_reports', 'session.path' => '/reader-preview/',
            'session.http_only' => true, 'session.same_site' => 'lax']);
        // Explicit name also supports a session store resolved before this middleware.
        $session = app('session')->driver();
        $name = $session->getName();
        $session->setName(config('session.cookie'));
        try { return $next($request); }
        finally { config(['session' => $original]); $session->setName($name); }
    }
}
