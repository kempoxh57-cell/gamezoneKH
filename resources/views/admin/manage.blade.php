@extends('admin.layout')
@section('title', ucwords(str_replace('-', ' ', $section)))
@section('content')
    @if ($fields)
        <form class="panel flex flex-wrap gap-4 items-end" method="post"
            action="/admin/{{ $section }}/save{{ $edit ? '/' . $edit->id : '' }}">
            @csrf
            @foreach ($fields as $name => $type)
                <label>{{ ucfirst(str_replace('_', ' ', $name)) }}
                    @if ($type === 'game')
                        <select name="game_id" required>
                            @foreach ($games as $game)
                                <option value="{{ $game->id }}" @selected(old('game_id', $edit?->game_id) == $game->id)>{{ $game->title }}</option>
                            @endforeach
                        </select>
                    @elseif($type === 'checkbox')
                        <input name="{{ $name }}" type="checkbox" value="1" @checked($edit?->$name ?? true)>
                    @else<input name="{{ $name }}" type="{{ $type }}" required
                            value="{{ old($name, $type === 'datetime-local' ? $edit?->$name?->format('Y-m-d\TH:i') : $edit?->$name) }}">
                    @endif
                </label>
            @endforeach
            <button class="btn primary compact">{{ $edit ? 'Update' : 'Create' }}</button>
            @if ($edit)
                <a href="/admin/{{ $section }}">Cancel</a>
            @endif
        </form>
    @elseif($section === 'settings')
        <form class="stack panel" action="/admin/settings" method="post" enctype="multipart/form-data">@csrf
            <label>Store name<input name="name" maxlength="70" required value="{{ $site['name'] ?? 'GameZone KH' }}"></label>
            <label>Support email<input type="email" name="support" value="{{ $site['support'] ?? '' }}"></label>
            <label>Low stock threshold<input type="number" name="threshold" required value="{{ $site['threshold'] ?? 3 }}"></label>
            <label>Google Client ID (Sign in with Google)
                <input name="google_client_id" maxlength="255"
                    placeholder="1234567890-example.apps.googleusercontent.com"
                    value="{{ old('google_client_id', config('services.google.client_id') ?: ($site['google_client_id'] ?? '')) }}"
                    @disabled(filled(config('services.google.client_id')))>
                <small>
                    @if (filled(config('services.google.client_id')))
                        Configured via <code>GOOGLE_CLIENT_ID</code> in <code>.env</code> (overrides this setting).
                    @else
                        Public Web OAuth client ID from Google Cloud Console. Add <code>{{ url('/') }}</code> to Authorized JavaScript origins.
                    @endif
                </small>
            </label>
            @php($gateway = app(\App\Services\PaymentGateway::class))
            <div class="notice">KHQR · {{ match ($gateway->provider()) {
                'test' => 'Local simulation',
                'bakong' => 'Bakong KHQR ('.($gateway->merchant() ?: 'unconfigured').')',
                default => 'ABA PayWay',
            } }}
                <small>Payment mode and credentials are configured on the server.</small>
            </div>
            <button class="btn primary">Save settings</button>
        </form>
    @elseif(in_array($section, ['orders', 'payments']))
        <form class="panel flex gap-3 flex-wrap">
            <input name="q" class="max-w-xs" value="{{ request('q') }}" placeholder="Order reference"><select name="status"
                class="max-w-52">
                <option value="">All statuses</option>
                @foreach (\App\Models\Payment::STATUSES as $state)
                    <option @selected(request('status') === $state) value="{{ $state }}">{{ ucfirst(str_replace('_', ' ', $state)) }}
                    </option>
                @endforeach
            </select>
            <button class="btn primary compact">Filter</button>
        </form>
    @elseif($section === 'ownerships')
        <div class="panel between flex-wrap">
            <div>
                <h3>Lifetime Game Owners</h3>
                <small>Total downloads across all owners · <b>{{ $totalDownloads }}</b></small>
            </div>
            <a href="/admin/downloads" class="btn secondary compact">View download history →</a>
        </div>
        <form class="panel flex gap-3 flex-wrap">
            <input name="q" class="max-w-xs" value="{{ request('q') }}" placeholder="Customer, email, game or order ref">
            <select name="game_id" class="max-w-56">
                <option value="">All games</option>
                @foreach ($games as $g)
                    <option value="{{ $g->id }}" @selected(request('game_id') == $g->id)>{{ $g->title }}</option>
                @endforeach
            </select>
            <select name="status" class="max-w-44">
                <option value="">All statuses</option>
                <option value="active" @selected(request('status') === 'active')>Active</option>
                <option value="refunded" @selected(request('status') === 'refunded')>Refunded</option>
                <option value="removed" @selected(request('status') === 'removed')>Account removed</option>
            </select>
            <button class="btn primary compact">Filter</button>
        </form>
    @elseif($section === 'downloads')
        <div class="panel between flex-wrap">
            <div>
                <h3>Download History</h3>
                <small>Total recorded downloads: <b>{{ $totalDownloads }}</b></small>
            </div>
            <a href="/admin/ownerships" class="btn secondary compact">View game owners →</a>
        </div>
        <form class="panel flex gap-3 flex-wrap">
            <input name="q" class="max-w-xs" value="{{ request('q') }}" placeholder="Customer, email or game">
            <select name="game_id" class="max-w-56">
                <option value="">All games</option>
                @foreach ($games as $g)
                    <option value="{{ $g->id }}" @selected(request('game_id') == $g->id)>{{ $g->title }}</option>
                @endforeach
            </select>
            <button class="btn primary compact">Filter</button>
        </form>
    @elseif($section === 'versions')
        <form class="panel flex gap-3 flex-wrap">
            <select name="game_id" class="max-w-64">
                <option value="">All games</option>
                @foreach ($games as $g)
                    <option value="{{ $g->id }}" @selected(request('game_id') == $g->id)>{{ $g->title }} (v{{ $g->version ?: '1.0.0' }})</option>
                @endforeach
            </select>
            <button class="btn primary compact">Filter</button>
            <a href="/admin/games" class="btn secondary compact ml-auto">Manage games & upload updates →</a>
        </form>
    @elseif($section === 'keys')
        <p>Open a game to import one or multiple keys, one per line. Key values are hidden after import.</p>
    @endif
    @if ($section !== 'settings')
        @forelse($rows as $row)
            <article class="panel">
                @if ($fields)
                    <div class="between flex-wrap">
                        <div class="grow">
                            <h3>{{ $row->name ?? ($row->code ?? $row->game?->title) }}</h3>
                            <small>
                                @foreach ($fields as $key => $type)
                                    @if (!in_array($key, ['name', 'code', 'game_id']))
                                        {{ ucfirst(str_replace('_', ' ', $key)) }} ·
                                        {{ $type === 'checkbox' ? ($row->$key ? 'Yes' : 'No') : $row->$key }} &nbsp;
                                    @endif
                                @endforeach
                            </small>
                        </div>
                        <a href="/admin/{{ $section }}?edit={{ $row->id }}" class="btn compact secondary">Edit</a>
                        <form action="/admin/{{ $section }}/delete/{{ $row->id }}" method="post"
                            data-confirm="Delete this entry?">@csrf @method('delete')<button class="btn compact">Delete</button>
                        </form>
                    </div>
                @elseif($section === 'keys')
                    <details>
                        <summary class="cursor-pointer"><b>{{ $row->game->title }} · {{ $row->platform->name }}</b> &nbsp; <span
                                class="{{ $row->available_count <= ($site['threshold'] ?? 3) ? 'text-pink-400' : 'positive' }}">{{ $row->available_count }}
                                available</span> · {{ $row->sold_count }} sold</summary>
                        <form action="/admin/keys/import" method="post" class="stack mt-4">@csrf<input type="hidden" name="variant"
                                value="{{ $row->id }}"><label>Activation keys · up to 500
                                <textarea required name="codes" autocomplete="off" spellcheck="false"></textarea>
                            </label>
                            @if ($row->game->catalog_key)
                                <label><input type="checkbox" name="authorized" required value="1"> I am authorized to sell these authentic keys.</label>
                            @endif
                            <button class="btn primary">Import keys</button></form>
                        @foreach ($row->available as $key)
                            <form class="data-row" method="post" action="/admin/keys/{{ $key->id }}"
                                data-confirm="Permanently remove this key?">@csrf @method('delete') Key #{{ $key->id }}<button
                                    class="accent">Delete</button></form>
                        @endforeach
                    </details>
                @elseif($section === 'users')
                    <form class="between flex-wrap" method="post" action="/admin/users/{{ $row->id }}">@csrf<div
                            class="grow">{{ $row->name }}<small>{{ $row->email }}</small></div>
                        @if ($row->id !== auth()->id())
                            <select name="role" class="max-w-44">
                                <option value="customer">Customer</option>
                                <option value="admin" @selected($row->isAdmin() || $row->role === 'admin')>Admin</option>
                            </select><label><input type="checkbox" name="active" value="1" @checked($row->active)>
                                Active</label><button class="btn secondary compact">Save</button>
                            @if ($row->role === 'customer')
                                <a class="btn compact remove-account" href="{{ route('admin.users.remove', $row, false) }}"
                                    aria-label="Remove account for {{ $row->email }}">
                                    <i data-lucide="trash-2"></i>Remove account
                                </a>
                            @endif
                        @endif
                    </form>
                @elseif($section === 'reviews')
                    <div class="between flex-wrap">
                        <div><b>{{ $row->user->name }} · {{ $row->game->title }} · {{ $row->rating }} ★</b>
                            <p>{{ $row->body }}</p>
                        </div>
                        <form method="post" action="/admin/reviews/{{ $row->id }}">@csrf<button class="btn secondary compact"
                                name="approved" value="{{ $row->approved ? 0 : 1 }}">{{ $row->approved ? 'Hide' : 'Approve' }}</button>
                        </form>
                    </div>
                @elseif($section === 'ownerships')
                    <div class="between flex-wrap">
                        <div class="grow">
                            <h3>{{ $row->user?->name ?? 'Removed customer' }} <small class="inline">{{ $row->user?->email }}</small></h3>
                            <small>
                                <b>{{ $row->game?->title }}</b> ·
                                @if ($row->is_free)
                                    Free · Added {{ $row->purchased_at?->format('d M Y') }} ·
                                @else
                                    Order <a class="accent" href="/admin/orders/{{ $row->order_id }}">{{ $row->order?->reference }}</a> ·
                                    Purchased {{ $row->purchased_at?->format('d M Y') }} ·
                                @endif
                                Downloads: <b>{{ $row->download_count }}</b> ·
                                Last download: {{ $row->last_downloaded_at ? $row->last_downloaded_at->format('d M Y H:i') : 'Never' }}
                            </small>
                        </div>
                        <span class="tag">{{ $row->status === 'removed' ? 'Account removed' : ucfirst($row->status) }}</span>
                        @if ($row->order_id)
                            <a href="/admin/orders/{{ $row->order_id }}" class="btn secondary compact">
                                {{ $row->status === 'refunded' ? 'View refund' : 'Order & refund' }}
                            </a>
                        @endif
                    </div>
                @elseif($section === 'downloads')
                    <div class="between flex-wrap">
                        <div>
                            <b>{{ $row->game?->title }}</b> · v{{ $row->version }}
                            <small>{{ $row->user?->name ?? 'Removed customer' }} @if ($row->user) ({{ $row->user->email }}) @endif · IP: {{ $row->ip_address ?: '—' }}</small>
                        </div>
                        <small>{{ $row->downloaded_at?->format('d M Y H:i:s') }}</small>
                    </div>
                @elseif($section === 'versions')
                    <div class="between flex-wrap">
                        <div>
                            <b>{{ $row->game?->title }}</b> · <span class="tag">v{{ $row->version }}</span> · {{ $row->formatted_file_size }}
                            @if ($row->release_notes)
                                <small>{{ $row->release_notes }}</small>
                            @endif
                        </div>
                        <div class="flex items-center gap-3">
                            <small>{{ $row->created_at?->format('d M Y H:i') }} @if ($row->uploader) · {{ $row->uploader->name }} @endif</small>
                            @if ($row->game->trashed())
                                <a href="/admin/games?trash=1" class="btn secondary compact">View Trash</a>
                            @else
                                <a href="/admin/games/{{ $row->game_id }}/edit" class="btn secondary compact">Upload update</a>
                            @endif
                        </div>
                    </div>
                @elseif($section === 'activity')
                    {{ $row->user?->email ?? 'Removed account' }} · {{ $row->action }} · {{ $row->subject }}<small>{{ $row->created_at }}</small>
                @elseif($section === 'subscribers')
                    {{ $row->email }}<small>{{ $row->created_at }}</small>
                @else
                    <a href="/admin/orders/{{ $row->id }}" class="between flex-wrap">
                        <div>{{ $row->reference }}<small>{{ $row->email }} · {{ $row->created_at }}</small></div><span
                            class="tag">{{ str_replace('_', ' ', $section === 'payments' ? $row->payment->status : $row->status) }}</span><b>{{ usd($row->total) }}
                            →</b>
                    </a>
                @endif
            </article>
        @empty<div class="empty">No records found.</div>
        @endforelse
        {{ $rows->links() }}
    @endif
@endsection
