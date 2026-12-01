<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — AyilArc</title>
    <link rel="stylesheet" href="/css/app.css?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<div class="app">
    @include('partials.sidebar')

    <div class="main">
        @include('partials.topbar')

        <div class="content">
            @yield('content')
        </div>
    </div>
</div>

<div class="toast-wrap" id="toasts"></div>
@if (session('status'))
    <span id="flash" data-message="{{ session('status') }}" hidden></span>
@endif

@stack('modals')

<script src="/js/app.js?v={{ filemtime(public_path('js/app.js')) }}"></script>
@stack('scripts')
</body>
</html>
