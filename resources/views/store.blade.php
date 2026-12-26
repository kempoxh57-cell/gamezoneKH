@extends('layout')
@section('title', __('Store'))
@section('content')
    <section class="wrap page">
        <div class="section-head flex-wrap">
            <h1>{{ __(['offers' => 'Special Offers', 'new' => 'New Releases', 'flash' => 'Flash Sale', 'best' => 'Best Selling Games', 'featured' => 'Featured Games', 'popular' => 'Trending Games'][request('show')] ?? 'Game Store') }}
            </h1>
        </div>
        <form id="filters" class="filters panel" action="/store" method="get">
            <input type="hidden" name="show" value="{{ request('show') }}">
            <input type="search" name="q" value="{{ request('q') }}" maxlength="100" placeholder="{{ __('Search games...') }}">
            @foreach ([
                'category' => ['Category', $categories->pluck('name', 'id')],
                'platform' => ['Platform', $platforms->pluck('name', 'id')],
                'sort' => ['Sort by', ['popular' => 'Popularity', 'new' => 'Newest', 'low' => 'Price ↑', 'high' => 'Price ↓', 'best' => 'Best sellers']],
            ] as $field => [$label, $list])
                <select name="{{ $field }}" aria-label="{{ __($label) }}">
                    <option value="">{{ __($label) }}</option>
                    @foreach ($list as $value => $text)
                        <option value="{{ $value }}" @selected(request($field) == $value)>{{ __($text) }}</option>
                    @endforeach
                </select>
            @endforeach
            <div class="flex items-center gap-3"><a href="/store" class="accent mr-auto">{{ __('Clear all') }}</a>
                @foreach (['grid' => 'layout-grid', 'list' => 'list'] as $v => $icon)
                    <label class="icon option"><input type="radio" name="view" class="sr-only" value="{{ $v }}"
                            @checked(request('view', 'grid') === $v)><i data-lucide="{{ $icon }}"></i></label>
                @endforeach
            </div>
            <noscript><button class="btn primary">Search</button></noscript>
        </form>
        <div id="catalog">@include('catalog')</div>
    </section>
@endsection
