@extends('public.design-layout')
@section('title', ($activePage === 'tutorial' ? 'Tutoriel' : 'À propos').' — Variance')
@section('body-class', 'information-page')
@section('content')
    @include('public.entry-menu', ['catalogueOpen' => false])
    <article class="information-content" tabindex="0" aria-labelledby="information-title">
        <h1 id="information-title">{{ $activePage === 'tutorial' ? 'Tutoriel' : 'À propos' }}</h1>
        @if($activePage === 'tutorial')
            @include('public.information.tutorial')
        @else
            @include('public.information.about')
        @endif
    </article>
@endsection
