<div class="cover">
    <div class="name">{{ $book->name }}</div>
    <div class="meta">Version {{ $book->semantic_version }}</div>
    <div class="meta">{{ $book->date->format('F j, Y') }}</div>
</div>
