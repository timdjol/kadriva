<ul>
    @foreach ($titles as $item)
    <li><a href="{{ $item->path() }}">{{ $item->name }}</a>@if ($item->release_year) ({{ $item->release_year }})@endif</li>
    @endforeach
</ul>
