<form method="post" action="{{ route('theme') }}">
    @csrf
    @if (request()->cookie('theme') === 'light')
        <button name="theme" value="dark" {{ $attributes }}><x-icon.moon />Tema escuro</button>
    @else
        <button name="theme" value="light" {{ $attributes }}><x-icon.sun />Tema claro</button>
    @endif
</form>
