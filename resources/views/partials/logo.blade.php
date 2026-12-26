<a href="/" class="brand">
    <img width="40" height="38" src="/mark.svg" alt=""><span class="truncate max-w-44">
        @if (($site['name'] ?? 'GameZone KH') === 'GameZone KH')
            GameZone
            <b>KH</b>@else{{ $site['name'] }}
        @endif
    </span></a>
