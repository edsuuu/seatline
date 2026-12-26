@props(['title', 'interactive' => true])
<!DOCTYPE html>
<html lang="pt-BR" data-theme="{{ request()->cookie('theme') === 'light' ? 'light' : 'dark' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <link rel="icon" href="data:,">
    <link rel="preload" href="/fonts/bodoni-moda.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($interactive) @livewireStyles @endif
</head>
<body {{ $attributes }}>
    {{ $slot }}
    @if ($interactive) @livewireScripts @endif
</body>
</html>
