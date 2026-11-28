<h1>Contents</h1>
<table class="contents">
    @foreach ($entries as $entry)
        <tr>
            <td>{{ $entry['title'] }}</td>
            <td class="page">{{ $entry['page'] }}</td>
        </tr>
    @endforeach
</table>
