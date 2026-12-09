<div class="cover">
    <div class="name">{{ $booklet->name }}</div>
    @if (filled($booklet->subtitle))
        <div class="subtitle">{{ $booklet->subtitle }}</div>
    @endif
    <div class="meta">Version {{ $booklet->semantic_version }}</div>
    <div class="meta">{{ $booklet->date->format('F j, Y') }}</div>
</div>
