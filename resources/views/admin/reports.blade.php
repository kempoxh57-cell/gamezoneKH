@extends('admin.layout')
@section('title', 'Sales reports')
@section('content')
    <form class="panel flex gap-4 flex-wrap items-end">
        <label>From<input type="date" name="from" value="{{ request('from') }}"></label><label>To<input type="date" name="to"
                value="{{ request('to') }}"></label><button class="btn primary compact">Apply</button>
        @foreach (['csv', 'pdf'] as $format)
            <a class="btn secondary compact"
                href="/admin/reports/{{ $format }}?{{ http_build_query(request()->only('from', 'to')) }}">Export
                {{ strtoupper($format) }}</a>
        @endforeach
    </form>
    <h2>{{ usd($total) }} · {{ $orders->total() }} paid orders</h2>
    <div class="panel">
        @foreach ($orders as $o)
            <a class="data-row flex-wrap" href="/admin/orders/{{ $o->id }}">{{ $o->reference }} <span>{{ $o->paid_at }} ·
                    {{ usd($o->total) }}</span></a>
        @endforeach
    </div>
    {{ $orders->links() }}
@endsection
