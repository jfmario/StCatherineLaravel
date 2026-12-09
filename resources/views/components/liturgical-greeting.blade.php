@props(['moment' => null])

@php
    $greeting = app(\App\Support\LiturgicalCalendar::class)->greetingAt($moment ?? now());
@endphp

<p {{ $attributes->class('font-bold text-accent') }}>{{ $greeting->text() }}</p>
