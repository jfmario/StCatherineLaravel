<div class="cover">
    <div class="name">{{ $book->name }}</div>
    @if (filled($book->subtitle))
        <div class="subtitle">{{ $book->subtitle }}</div>
    @endif
    <div class="meta">Version {{ $book->semantic_version }}</div>
    <div class="meta">{{ $book->date->format('F j, Y') }}</div>
</div>
