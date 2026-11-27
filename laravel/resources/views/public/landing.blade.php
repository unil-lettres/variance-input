@extends('public.design-layout')
@section('body-class', 'content-page landing-page')
@section('content')
    <h1 id="landing-title" class="visually-hidden">Variance — bibliothèque des réécritures</h1>
    @include('public.entry-menu', ['catalogueOpen' => false])
    <article class="information-content landing-introduction" aria-labelledby="landing-title" tabindex="0">
        <p>Variance met à la disposition des éditeurs, philologues ou généticiens, une plateforme simple, efficace, fiable et gratuite, pour la publication des œuvres ayant circulé en plusieurs versions.</p>
        <p>L’objectif de la collection est d’offrir un support qui permette de réunir toutes les versions d’une même œuvre, moderne ou ancienne, et d’assister l’interprétation des transformations, d’une édition à l’autre.</p>
        <a href="/a-propos">En savoir plus !</a>
    </article>
@endsection
