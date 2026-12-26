@extends('admin.layout')
@section('title', 'Remove account')
@section('content')
    <section class="panel stack max-w-2xl">
        <div class="flex items-center gap-4">
            <span class="avatar">{{ mb_substr($customer->name, 0, 1) }}</span>
            <div>
                <h3>{{ $customer->name }}</h3>
                <p>{{ $customer->email }}</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-3">
            <span class="tag">{{ $customer->orders_count }} {{ Str::plural('order', $customer->orders_count) }}</span>
            <span class="tag">{{ $customer->active_ownerships_count }} {{ Str::plural('game', $customer->active_ownerships_count) }} in library</span>
        </div>
        @if ($pending)
            <h3>Payment pending</h3>
            <p>Wait for order <a class="accent" href="/admin/orders/{{ $pending->id }}">{{ $pending->reference }}</a>
                to settle or expire before removing this account.</p>
            <a class="btn secondary self-start" href="/admin/users">Back to users</a>
        @else
            <div class="stack">
                <h3>Permanently remove this customer?</h3>
                <p>This signs the customer out and removes their profile, library access, cart and wishlist.
                    Orders, invoices and payment history remain available for refunds. Reviews stay under “Removed customer”.</p>
                <p>To pause access temporarily, uncheck <strong>Active</strong> on the Users page instead.</p>
            </div>
            <form class="flex flex-wrap gap-3" method="post" action="{{ route('admin.users.destroy', $customer, false) }}">
                @csrf
                @method('DELETE')
                <a class="btn secondary" href="/admin/users">Cancel</a>
                <button type="submit" class="btn remove-account" name="confirm_removal" value="1">
                    <i data-lucide="trash-2"></i>Remove account
                </button>
            </form>
        @endif
    </section>
@endsection
