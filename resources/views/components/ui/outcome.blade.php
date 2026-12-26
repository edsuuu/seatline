@props(['notice', 'problem'])
<div aria-live="polite">
    @if ($notice !== '') <x-ui.notice icon="check">{{ $notice }}</x-ui.notice> @endif
    @if ($problem !== '') <x-ui.notice role="alert">{{ $problem }}</x-ui.notice> @endif
</div>
