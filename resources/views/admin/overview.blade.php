@extends('admin.layout')
@section('title', 'Overview')
@section('content')
    <div class="stat-grid">
        @foreach ($stats as $label => $value)
            <article class="panel"><i
                    data-lucide="{{ ['circle-dollar-sign', 'users', 'gamepad-2', 'package', 'clock', 'shopping-cart', 'key-round', 'bell', 'trending-up', 'chart-column', 'shield-check', 'download'][$loop->index % 12] }}"></i><small>{{ $label }}</small>
                <h2 @if (is_numeric($value)) data-counter="{{ $value }}" @endif>{{ $value }}</h2>
            </article>
        @endforeach
    </div>
    <div class="grid gap-5 lg:grid-cols-2">
        @foreach ($charts as $label => [$type, $data])
            <section class="panel">
                <h3>{{ $label }}</h3>
                <div class="relative mt-6 h-60"><canvas title="{{ $label }}" data-type="{{ $type }}"
                        data-chart="{{ $data->toJson() }}"></canvas></div>
            </section>
        @endforeach
        <div class="panel">
            <h3>Low stock alerts</h3>
            @forelse($low as $v)
                <a class="data-row" href="/admin/keys">{{ $v->game->title }} · {{ $v->platform->name }} <b>{{ $v->available_count }}
                    left</b></a>@empty<p>All active games are above the threshold.</p>
            @endforelse
        </div>
    </div>
@endsection
