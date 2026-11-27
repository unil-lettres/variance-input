@extends('public.design-layout')
@php($informationTitle = ['tutorial' => 'Tutoriel', 'about' => 'À propos', 'contact' => 'Contact', 'partners' => 'Partenaires', 'scientific' => 'Direction scientifique'][$activePage])
@section('title', $informationTitle.' — Variance')
@section('body-class', 'content-page information-page')
@section('content')
    @include('public.entry-menu', ['catalogueOpen' => false])
    <article class="information-content{{ in_array($activePage, ['contact', 'scientific'], true) ? ' contact-content' : '' }}{{ $activePage === 'partners' ? ' partners-content' : '' }}{{ $activePage === 'scientific' ? ' scientific-content' : '' }}" tabindex="0" aria-labelledby="information-title">
        <h1 id="information-title" class="visually-hidden">{{ $informationTitle }}</h1>
        @include('public.information.'.$activePage)
    </article>
@endsection
