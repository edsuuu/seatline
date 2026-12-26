@props(['plan', 'label'])
<svg
    {{ $attributes->class(['plan']) }}
    width="{{ round($plan['width'] * 0.85) }}"
    height="{{ round($plan['height'] * 0.85) }}"
    viewBox="{{ $plan['x'] }} {{ $plan['y'] }} {{ $plan['width'] }} {{ $plan['height'] }}"
    role="group"
    aria-label="{{ $label }}"
>
    <defs>
        <symbol id="sign-free" viewBox="0 0 24 24"><x-icon.armchair /></symbol>
        <symbol id="sign-reserved" viewBox="0 0 24 24"><x-icon.clock /></symbol>
        <symbol id="sign-late" viewBox="0 0 24 24"><x-icon.clock-alert /></symbol>
        <symbol id="sign-called" viewBox="0 0 24 24"><x-icon.bell-ring /></symbol>
        <symbol id="sign-seated" viewBox="0 0 24 24"><x-icon.utensils /></symbol>
        <symbol id="sign-overdue" viewBox="0 0 24 24"><x-icon.hourglass /></symbol>
        <symbol id="sign-out_of_use" viewBox="0 0 24 24"><x-icon.ban /></symbol>
    </defs>
    <rect class="room" x="{{ $plan['x'] + 2 }}" y="{{ $plan['y'] + 2 }}" width="{{ $plan['width'] - 4 }}" height="{{ $plan['height'] - 4 }}" />
    {{ $slot }}
</svg>
