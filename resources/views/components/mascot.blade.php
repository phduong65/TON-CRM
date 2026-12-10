{{-- Six poses share one transparent sprite; each cell occupies one third by one half. --}}
@props(['pose' => 'welcome', 'outlined' => false])
@php
    $positions = [
        'welcome' => '0% 0%',
        'success' => '50% 0%',
        'search' => '100% 0%',
        'sorry' => '0% 100%',
        'thinking' => '50% 100%',
        'celebrate' => '100% 100%',
    ];
    $position = $positions[$pose] ?? $positions['welcome'];
@endphp
<span {{ $attributes->merge(['class' => 'inline-block shrink-0']) }}
      aria-hidden="true"
      style="background-image: url('{{ asset('assets/images/mascot/pcrm-mascot-sprite.png') }}'); background-size: 300% 200%; background-position: {{ $position }}; background-repeat: no-repeat; @if ($outlined) filter: drop-shadow(1px 0 0 rgba(255,255,255,.8)) drop-shadow(-1px 0 0 rgba(255,255,255,.8)) drop-shadow(0 1px 0 rgba(255,255,255,.8)) drop-shadow(0 -1px 0 rgba(255,255,255,.8)); @endif"></span>
