@use('App\Enums\CongregationBookletEntryType')
@use('App\Enums\Speaker')
@use('App\Enums\TextComponentType')
@use('App\Support\TextLibraryMarkdown')
@foreach ($entries as $entry)
    <div class="entry">
        @if ($entry->type === CongregationBookletEntryType::TextLibrary)
            @php($libraryEntry = $texts->get($entry->data['text_library_entry_id'] ?? 0))
            @if ($libraryEntry === null)
                <p>This entry is unavailable.</p>
            @else
                @if ($entry->data['show_title'] ?? true)
                    <div class="entry-title">{{ $libraryEntry->getPdfDisplayName() }}</div>
                @endif
                @foreach ($libraryEntry->components as $component)
                    @if ($component->type === TextComponentType::Header)
                        <div class="entry-title">{{ $component->text }}</div>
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
            @endif
        @elseif ($entry->type === CongregationBookletEntryType::PlainText)
            @if (filled($entry->data['title'] ?? null))
                <div class="entry-title">{{ $entry->data['title'] }}</div>
            @endif
            {!! TextLibraryMarkdown::toHtml($entry->data['text'] ?? '') !!}
        @else
            @php($speaker = Speaker::tryFrom($entry->data['speaker'] ?? ''))
            @if (filled($entry->data['title'] ?? null))
                <div class="entry-title">{{ $entry->data['title'] }}</div>
            @endif
            <table class="speech">
                <tr>
                    <td class="speaker">{{ $speaker ? $speaker->label().':' : '' }}</td>
                    <td>{!! TextLibraryMarkdown::toHtml($entry->data['text'] ?? '') !!}</td>
                </tr>
                @if ($entry->type === CongregationBookletEntryType::PrayerResponse)
                    @php($responseSpeaker = Speaker::tryFrom($entry->data['response_speaker'] ?? ''))
                    <tr>
                        <td class="speaker">{{ $responseSpeaker ? $responseSpeaker->label().':' : '' }}</td>
                        <td>{!! TextLibraryMarkdown::toHtml($entry->data['response_text'] ?? '') !!}</td>
                    </tr>
                @endif
            </table>
        @endif
    </div>
@endforeach
