<div class="description">
    @if (filled($description))
        @foreach (preg_split('/\R{2,}/', trim($description)) as $paragraph)
            <p>{!! nl2br(e($paragraph)) !!}</p>
        @endforeach
    @endif
</div>
