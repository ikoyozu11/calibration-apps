@php
    $applicationName = trim((string) config('app.name', ''));

    if ($applicationName === '' || strcasecmp($applicationName, 'Laravel') === 0) {
        $applicationName = 'Instruments Desk';
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Login | {{ $applicationName }}</title>

        <meta property="og:title" content="Instruments Desk">
        <meta property="og:description" content="Calibration Management System">
        <meta property="og:site_name" content="Instruments Desk">
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ url('/') }}">
        <meta property="og:image" content="{{ asset('images/social/instruments-desk-og.png') }}">
        <meta property="og:image:secure_url" content="{{ asset('images/social/instruments-desk-og.png') }}">
        <meta property="og:image:type" content="image/png">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="Instruments Desk stacked-layers logo">

        <link rel="icon" href="{{ asset('images/icon/instruments-desk-logo-icon.svg') }}?v=2" type="image/svg+xml">
        <meta name="theme-color" content="#142e4c">

        @fonts
        @vite('resources/css/app.css')
        @vite('resources/js/app.js')
    </head>
    <body class="bg-canvas font-sans text-ink antialiased">
        <div class="min-h-screen">
            @yield('content')
        </div>
    </body>
</html>
