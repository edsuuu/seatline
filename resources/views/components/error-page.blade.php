@props(['title'])
<x-layout :title="$title" :interactive="false" class="flex flex-col p-2 sm:p-4 lg:p-6">
    <main class="menu-card grid flex-1 content-center gap-8 p-6 sm:p-10 lg:grid-cols-2 lg:p-16">
        <div class="grid content-center justify-items-start gap-6">
            <h1 class="text-menu">{{ $title }}</h1>
            <p class="max-w-prose">{{ $slot }}</p>
            <a class="button button-primary" href="/reservar">Fazer uma reserva</a>
        </div>
        <x-floor.still class="hidden h-full max-h-180 w-full lg:block" />
    </main>
</x-layout>
