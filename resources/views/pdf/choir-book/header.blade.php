<div class="section-title">
    <h1>{{ $title }}</h1>
    @if (filled($content))
        <div class="section-content">{!! nl2br(e($content)) !!}</div>
    @endif
</div>
