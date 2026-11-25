@extends('public.design-layout')
@section('title', 'Catalogue — Variance')
@section('body-class', 'catalogue-page')
@section('content')
    <h1 class="visually-hidden">Catalogue</h1>
    @include('public.entry-menu', ['catalogueOpen' => true])
@endsection
