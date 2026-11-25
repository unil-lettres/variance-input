@extends('public.design-layout')
@section('body-class', 'landing-page')
@section('content')
    <h1 class="visually-hidden">Variance — bibliothèque des réécritures</h1>
    @include('public.entry-menu', ['catalogueOpen' => false])
@endsection
