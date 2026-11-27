@extends('public.design-layout')
@php($informationTitle = ['tutorial' => 'Tutoriel', 'about' => 'À propos', 'contact' => 'Contact'][$activePage])
@section('title', $informationTitle.' — Variance')
@section('body-class', 'content-page information-page')
@section('content')
    @include('public.entry-menu', ['catalogueOpen' => false])
    <article class="information-content{{ $activePage === 'contact' ? ' contact-content' : '' }}" tabindex="0" aria-labelledby="information-title">
        <h1 id="information-title" class="visually-hidden">{{ $informationTitle }}</h1>
        @include('public.information.'.$activePage)
    </article>
@endsection
