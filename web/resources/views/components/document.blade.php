@props(['title','bodyClass'=>''])
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ config('school.primary') }}">
    <title>{{ $title }} · {{ config('app.name') }} · {{ config('school.short') }}</title>
    <link rel="icon" href="{{ config('school.logo') }}">
    @vite(['resources/css/app.css','resources/js/app.js'])
    <style>:root{--primary:{{ config('school.primary') }};--secondary:{{ config('school.secondary') }}}</style>
    @stack('head')
</head>
<body class="{{ $bodyClass }}">
    <a class="visually-hidden-focusable skip" href="#utama">Langsung ke isi utama</a>
    {{ $slot }}
</body>
</html>
