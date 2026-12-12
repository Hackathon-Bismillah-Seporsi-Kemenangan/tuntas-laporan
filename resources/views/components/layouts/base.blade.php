@props(['title' => null, 'script' => 'resources/js/app.js'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ isset($title) ? $title.' · ' : '' }}Tuntas Laporan</title>
        @fonts
        @vite(['resources/css/app.css', $script])
    </head>
    <body class="bg-white font-sans text-gray-900 antialiased">
        {{ $slot }}
    </body>
</html>
