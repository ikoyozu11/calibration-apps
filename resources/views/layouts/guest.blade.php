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

        <link rel="icon" href="{{ asset('images/icon/instruments-desk-logo-icon.svg') }}?v=2" type="image/svg+xml">
        <meta name="theme-color" content="#142e4c">

        @fonts
        @vite('resources/css/app.css')
        @vite('resources/js/app.js')
    </head>
    <body class="bg-white font-sans text-ink antialiased">
        <div class="min-h-screen">
            @yield('content')
        </div>
    </body>
</html>
