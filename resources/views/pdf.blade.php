<!doctype html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        body {
            font: 12px DejaVu Sans;
            color: #182039
        }

        h1 {
            color: #7043cd
        }

        table {
            width: 100%;
            border-collapse: collapse
        }

        td,
        th {
            padding: 9px;
            text-align: left;
            border-bottom: 1px solid #ddd
        }

        th {
            background: #eee
        }

        h3 {
            text-align: right
        }
    </style>
</head>

<body>
    <h1>GameZone KH</h1>
    @isset($order)
        <h2>Invoice {{ $order->invoice }}</h2>
        <p>{{ $order->name }} · {{ $order->email }}</p>
        <p>{{ $order->reference }} · {{ $order->paid_at }} · {{ strtoupper($order->status) }}</p>
        <table>
            <tr>
                <th>Product</th>
                <th>Platform</th>
                <th>Qty</th>
                <th>Unit</th>
                <th>Amount</th>
            </tr>
            @foreach ($order->items as $item)
                <tr>
                    <td>{{ $item->title }}</td>
                    <td>{{ $item->platform }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ usd($item->price) }}</td>
                    <td>{{ usd($item->price * $item->quantity) }}</td>
                </tr>
            @endforeach
        </table>
        <h3>Discount {{ usd($order->discount) }} · Total {{ usd($order->total) }} USD</h3>
    @else
        <h2>Sales report</h2>
        <table>
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Payment date</th>
                    <th>Discount</th>
                    <th>Total</th>
                </tr>
            </thead>
            @foreach ($orders as $sale)
                <tr>
                    <td>{{ $sale->reference }}</td>
                    <td>{{ $sale->paid_at }}</td>
                    <td>{{ usd($sale->discount) }}</td>
                    <td>{{ usd($sale->total) }}</td>
                </tr>
            @endforeach
        </table>
        <h3>Total {{ usd($total) }} USD</h3>
    @endisset
</body>

</html>
