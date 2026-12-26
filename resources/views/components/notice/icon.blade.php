@props(['status'])
@switch($status)
    @case('sent') <x-icon.check /> @break
    @case('failed') <x-icon.triangle-alert /> @break
    @case('pending') <x-icon.clock /> @break
    @default <x-icon.link />
@endswitch
