@props(['text' => ''])

<div {{ $attributes->class('space-y-2 [&_a]:underline [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6') }}>
    {!! \App\Support\TextLibraryMarkdown::toHtml($text) !!}
</div>
