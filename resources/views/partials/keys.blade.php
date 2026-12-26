@foreach ($item->keys as $key)
    @if ($key->sold_at)
        <div class="data-row"><code>{{ $key->code }}</code><button class="icon copy" aria-label="Copy game key"><i
                    data-lucide="copy"></i></button></div>
    @endif
@endforeach
