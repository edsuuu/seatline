@props(['title', 'interactive' => true])
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <link rel="icon" href="data:,">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($interactive) @livewireStyles @endif
</head>
<body>
    <main>{{ $slot }}</main>
    @if ($interactive) @livewireScripts @endif
</body>
</html>
