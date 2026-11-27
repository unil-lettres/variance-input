@extends('public.design-layout')
@section('title', 'Catalogue — Variance')
@section('body-class', 'content-page catalogue-page')
@section('content')
    @include('public.entry-menu', ['catalogueOpen' => true])
    <section class="catalogue-content" aria-labelledby="catalogue-title">
        <h1 id="catalogue-title" class="visually-hidden">Catalogue</h1>
        <div class="catalogue-tree">
            @include('public.designed-section', ['elements' => $main, 'group' => 'main', 'heading' => 'Réécritures autographiques'])
            @if(count($allographic))
                @include('public.designed-section', ['elements' => $allographic, 'group' => 'allographic', 'heading' => 'Réécritures allographiques'])
            @endif
            @include('public.design-pagination')
        </div>
    </section>
@endsection
