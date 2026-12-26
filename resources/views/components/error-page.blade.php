@props(['title'])
<x-layout :title="$title" :interactive="false">
    <h1>{{ $title }}</h1>
    <p>{{ $slot }}</p>
    <p><a href="/reservar">Fazer uma reserva</a></p>
</x-layout>
