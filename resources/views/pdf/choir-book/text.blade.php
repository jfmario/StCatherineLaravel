@use('App\Enums\TextComponentType')
@use('App\Support\TextLibraryMarkdown')
<h1>{{ $entry->getPdfDisplayName() }}</h1>
@foreach ($entry->components as $component)
    @if ($component->type === TextComponentType::Header)
        <h2>{{ $component->text }}</h2>
    @elseif ($component->type === TextComponentType::PlainText)
        {!! TextLibraryMarkdown::toHtml($component->text) !!}
    @else
        <table class="speech">
            <tr>
                <td class="speaker">{{ $component->speaker ? $component->speaker->label().':' : '' }}</td>
                <td>{!! TextLibraryMarkdown::toHtml($component->text) !!}</td>
            </tr>
            @if ($component->type->hasResponse())
                <tr>
                    <td class="speaker">{{ $component->response_speaker ? $component->response_speaker->label().':' : '' }}</td>
                    <td>{!! TextLibraryMarkdown::toHtml($component->response_text) !!}</td>
                </tr>
            @endif
        </table>
    @endif
@endforeach
