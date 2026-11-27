@extends('public.design-layout')
@section('body-class', 'landing-page')
@section('content')
    <h1 class="visually-hidden">Variance — bibliothèque des réécritures</h1>
    @include('public.entry-menu', ['catalogueOpen' => false])
    <div class="landing-introduction">
        <p>Variance met à la disposition des éditeurs, philologues ou généticiens, une plateforme simple, efficace, fiable et gratuite, pour la publication des œuvres ayant circulé en plusieurs versions.</p>
        <p>L’objectif de la collection est d’offrir un support qui permette de réunir toutes les versions d’une même œuvre, moderne ou ancienne, et d’assister l’interprétation des transformations, d’une édition à l’autre.</p>
        <a href="/a-propos">En savoir plus !</a>
    </div>
@endsection
