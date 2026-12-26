@extends('layout')
@section('title', __('Wishlist'))
@section('content')
    <div class="wrap page stack">
        <h1>{{ __('Wishlist') }}</h1>
        <div class="games">
            @forelse($games as $game)
                @include('partials.card')@empty
                <div class="empty"><i data-lucide="heart"></i>{{ __('Your wishlist is empty') }}<a href="/store"
                        class="btn primary">{{ __('Explore games') }}</a></div>
            @endforelse
        </div>
    </div>
@endsection
