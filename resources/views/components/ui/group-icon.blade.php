@props(['group'])
@switch($group)
    @case('late') <x-icon.clock-alert /> @break
    @case('called') <x-icon.bell-ring /> @break
    @case('arriving') <x-icon.clock /> @break
    @case('seated') <x-icon.utensils /> @break
    @case('completed') <x-icon.check /> @break
    @case('cancelled') <x-icon.x /> @break
    @default <x-icon.user-x />
@endswitch
