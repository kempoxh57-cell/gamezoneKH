<div class="my-6 muted">
    {{ $games->total() }} {{ __('games') }}</div>
<div class="games {{ request('view') === 'list' ? 'listing' : '' }}">
    @forelse($games as $game)
        @include('partials.card', ['linkToDetails' => true])@empty
        <div class="empty"><i data-lucide="search"></i>{{ __('No matching games') }} <a class="accent"
                href="/store">{{ __('Clear all') }}</a></div>
    @endforelse
</div>
<div class="mt-8">{{ $games->onEachSide(1)->links() }}</div>
