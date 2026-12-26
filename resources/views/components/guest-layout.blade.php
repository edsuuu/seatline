@props(['title'])
<x-layout :title="$title" class="flex flex-col p-2 sm:p-4 lg:p-6">
    <main class="menu-card relative flex flex-1 flex-col p-5 sm:p-8 lg:p-12">{{ $slot }}</main>
    <footer class="flex justify-end pt-2"><x-theme-switch class="button border-transparent" /></footer>
</x-layout>
