@extends('layout')
@section('title', __('Download unavailable'))
@section('content')
    <div class="wrap page">
        <div class="empty" role="alert">
            <h1>{{ __('Download unavailable') }}</h1>
            <p>{{ match ($status) {
                403 => __('This link has expired or is unavailable for this account.'),
                416 => __('This download cannot resume. Start a new download from your library.'),
                default => __('File temporarily unavailable'),
            } }}</p>
            @if ($status !== 416)
                <p>{{ __('Open your library and select Download again to get a new link.') }}</p>
            @endif
            <a class="btn primary" href="/account/library">{{ __('Go to My Library') }}</a>
        </div>
    </div>
@endsection
