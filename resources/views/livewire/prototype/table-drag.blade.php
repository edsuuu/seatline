<div>
    <h1>Protótipo: arrastar</h1>
    <svg class="plan" viewBox="0 0 400 240" x-data="tableDrag" role="group" aria-label="Planta de teste">
        <g
            tabindex="0"
            role="button"
            aria-label="Mesa 1. Use as setas para mover."
            data-testid="table"
            transform="translate({{ $x }} {{ $y }})"
            x-bind:transform="transform"
            x-on:pointerdown="grab"
            x-on:pointermove="drag"
            x-on:pointerup="drop"
            x-on:pointercancel="drop"
            x-on:keydown="nudge"
        >
            <rect width="80" height="80" rx="4"></rect>
            <text x="40" y="46" text-anchor="middle">1</text>
        </g>
    </svg>
    <p>Salvo no servidor: <output data-testid="saved">{{ $x }},{{ $y }}</output></p>
</div>
