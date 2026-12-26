<x-layout :title="$title.' | '.$venueName" @class(['relative', 'floor-page' => $isFloor])>
    <header class="staff-menu print:hidden">
        <details class="house">
            <summary>
                <x-icon.menu class="md:hidden" />
                <span class="house-name xl:text-[2.375rem]">{{ $venueName }}</span>
                <x-icon.chevron-down class="house-chevron hidden md:block" />
            </summary>
            <div class="house-options">
                @can('manage-venue')
                    <a href="{{ route('staff.floor.edit') }}"><x-icon.pencil-ruler />Editar a planta</a>
                    <a href="{{ route('staff.settings') }}"><x-icon.settings />Ajustes da casa</a>
                @endcan
                <a href="{{ route('staff.poster') }}"><x-icon.qr-code />Cartaz da porta</a>
                <a href="{{ route('booking.form') }}"><x-icon.link />Página de reserva</a>
                <x-theme-switch />
                <form method="post" action="{{ route('staff.logout') }}">
                    @csrf
                    <button><x-icon.log-out />Sair</button>
                </form>
            </div>
        </details>
        <nav aria-label="Vistas do painel">
            <ul>
                <li><a class="xl:gap-4" href="{{ route('staff.floor') }}" @if (request()->routeIs('staff.floor')) aria-current="page" @endif>Salão</a></li>
                <li><a class="xl:gap-4" href="{{ route('staff.reservations') }}" @if (request()->routeIs('staff.reservations*')) aria-current="page" @endif>Reservas</a></li>
                <li><a class="xl:gap-4" href="{{ route('staff.report') }}" @if (request()->routeIs('staff.report')) aria-current="page" @endif>Relatório</a></li>
            </ul>
        </nav>
    </header>
    <main @class(['min-w-0', 'staff-page' => ! $isFloor, 'min-h-0' => $isFloor])>{{ $slot }}</main>
</x-layout>
