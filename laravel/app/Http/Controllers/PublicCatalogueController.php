<?php

namespace App\Http\Controllers;

use App\Services\PublicCatalogue;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicCatalogueController extends Controller
{
    public function __invoke(Request $request, PublicCatalogue $catalogue): View
    {
        $this->assertLocalPublicRequest($request);
        // Legacy-parity preview and designed catalogue share the same data contract.
        $page = $request->query('page', 1);
        abort_unless(is_scalar($page), 400);
        return view($request->routeIs('public.catalogue') ? 'public.designed-catalogue' : 'public.catalogue', $catalogue->page(max(1, (int) $page)));
    }
    public function landing(Request $request): View
    {
        $this->assertLocalPublicRequest($request);
        return view('public.landing');
    }

    public function information(Request $request): View
    {
        $this->assertLocalPublicRequest($request);
        return view('public.information', [
            'activePage' => match ($request->route()->getName()) {
                'public.tutorial' => 'tutorial',
                'public.about' => 'about',
                'public.contact' => 'contact',
                'public.partners' => 'partners',
                'public.scientific' => 'scientific',
                default => abort(404),
            },
        ]);
    }

    private function assertLocalPublicRequest(Request $request): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_if($request->headers->get('X-Forwarded-Prefix') !== null && $request->headers->get('X-Forwarded-Prefix') !== '', 404);
    }
}
