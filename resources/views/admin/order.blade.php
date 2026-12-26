@extends('admin.layout')
@section('title', $order->reference)
@section('content')
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="panel stack">
            <h2>{{ usd($order->total) }} USD</h2><span>{{ $order->name }} · {{ $order->email }}</span>
            @foreach ($order->items as $item)
                <div class="data-row">{{ $item->title }} · {{ $item->platform }} <b>× {{ $item->quantity }}</b></div>
            @endforeach
            <p>{{ $order->payment->method }} · {{ $order->status }} · {{ $order->payment->bank_reference }}
                {{ $order->payment->note }}</p>
            <small>Transaction ID · {{ $order->payment->transaction_id ?? $order->payment->bank_reference ?? $order->reference }}</small>
            <small>Provider · {{ strtoupper($order->payment->provider) }}</small>
        </div>
        @if ($order->status === 'paid')
            <form method="post" action="/admin/orders/{{ $order->id }}/refund" class="panel stack"
                data-confirm="Record this full refund and revoke download access?">@csrf
                <h3>Record full refund</h3>
                <p>Return the funds through the payment provider first. Recording a refund revokes access to this order's games and keeps used keys retired.</p>
                <label>Note to customer<textarea name="note" required maxlength="240"></textarea></label>
                <label><input type="checkbox" name="verified" value="1" required> The full amount was returned.</label>
                <button class="btn secondary">Record refund</button>
            </form>
        @endif
    </div>
@endsection
