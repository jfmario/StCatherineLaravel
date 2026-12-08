<h1>Instructions</h1>
@foreach (preg_split('/\R{2,}/', trim($instructions)) as $paragraph)
    <p>{!! nl2br(e($paragraph)) !!}</p>
@endforeach
