@extends('layouts.app')

@section('title', 'Desktop')

@section('desktop')
    @include('partials.desktop.surface', ['icons' => $icons, 'widgets' => $widgets])
@endsection
