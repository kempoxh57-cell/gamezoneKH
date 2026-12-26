@extends('layout')
@section('title', $tab === 'library' ? __('My Game Library') : __('My account'))
@section('content')
    <div class="wrap page stack {{ $tab === 'library' ? 'library-page' : '' }}">
        @if ($tab !== 'library')
        <div class="between">
            <h1>{{ $user->name }}</h1>
            @if (!$user->hasVerifiedEmail())
                <a class="accent" href="/email/verify">{{ __('Verify email') }}</a>
            @endif
        </div>
        @endif
        <div class="tabs">
            @foreach (['overview' => 'Overview', 'library' => 'Game Library', 'orders' => 'Orders', 'payments' => 'Payments', 'notifications' => 'Notifications', 'settings' => 'Settings'] as $path => $label)
                <a class="{{ $tab === $path ? 'active' : '' }}" href="/account/{{ $path }}">{{ __($label) }} @if ($path === 'notifications')
                        {{ $user->unreadNotifications()->count() ?: '' }}
                    @endif
                </a>
            @endforeach
            <a href="/wishlist">
                {{ __('Wishlist') }}</a>
        </div>
        @if ($tab === 'settings')
            <div class="grid gap-5 md:grid-cols-2">
                <form method="post" enctype="multipart/form-data" action="/profile" class="panel stack">
                    @csrf<label>{{ __('Name') }}<input name="name" required
                            value="{{ $user->name }}"></label><label>{{ __('Profile picture') }}<input type="file" name="avatar"
                            accept="image/jpeg,image/png,image/webp"></label><button class="btn primary">{{ __('Save') }}</button>
                </form>
                <form method="post" action="/password" class="panel stack">@csrf
                    @foreach (['current_password' => 'Current password', 'password' => 'New password', 'password_confirmation' => 'Confirm password'] as $key => $label)
                        <label>{{ __($label) }}<input name="{{ $key }}" type="password" required></label>
                    @endforeach
                    <button class="btn primary">
                        {{ __('Change password') }}</button>
                </form>
            </div>
            <div class="panel stack mt-5">
                <h3>{{ __('Google Account') }}</h3>
                @if ($user->google_id)
                    <div class="between flex-wrap">
                        <div>
                            <span class="owned-badge"><i data-lucide="shield-check"></i>{{ __('Google account connected') }}</span>
                            <small class="mt-2">{{ $user->email }}</small>
                        </div>
                    </div>
                @elseif (! $user->hasVerifiedEmail())
                    <p>{{ __('Verify your email before connecting a Google account.') }} <a class="accent" href="/email/verify">{{ __('Verify email') }}</a></p>
                @elseif (\App\Services\GoogleSignIn::clientId() && filled(config('services.google.client_secret')))
                    <p>{{ __('Connect your Google account for one-click sign in.') }}</p>
                    <div>
                        <a href="{{ route('auth.google.redirect', ['connect' => 1], false) }}" class="btn secondary google-oauth-btn">
                            <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
                                <path fill="#EA4335" d="M12 10.2v3.9h5.5c-.24 1.27-.96 2.34-2.04 3.06l3.3 2.56c1.92-1.77 3.04-4.38 3.04-7.48 0-.72-.06-1.41-.19-2.04H12z"/>
                                <path fill="#34A853" d="M12 22c2.7 0 4.96-.9 6.61-2.44l-3.3-2.56c-.91.61-2.08.98-3.31.98-2.55 0-4.71-1.72-5.48-4.04H3.11v2.64A9.99 9.99 0 0 0 12 22z"/>
                                <path fill="#4A90E2" d="M6.52 13.94A5.99 5.99 0 0 1 6.2 12c0-.67.12-1.33.32-1.94V7.42H3.11A9.99 9.99 0 0 0 2 12c0 1.61.39 3.13 1.11 4.58l3.41-2.64z"/>
                                <path fill="#FBBC05" d="M12 6.02c1.47 0 2.78.51 3.82 1.5l2.86-2.86C16.95 3.05 14.7 2 12 2a9.99 9.99 0 0 0-8.89 5.42l3.41 2.64C7.29 7.74 9.45 6.02 12 6.02z"/>
                            </svg>
                            <span>{{ __('Connect Google Account') }}</span>
                        </a>
                    </div>
                @elseif (\App\Services\GoogleSignIn::clientId())
                    <p>{{ __('Connect your Google account for one-click sign in.') }}</p>
                    @include('partials.google-signin', [
                        'action' => route('account.google', [], false),
                        'text' => 'continue_with',
                    ])
                @else
                    <p class="muted">{{ __('Google Sign-In is not configured yet.') }}</p>
                @endif
            </div>
        @elseif($tab === 'notifications')
            @forelse($user->notifications as $n)
                <a class="panel" href="{{ $n->data['link'] }}">{{ $n->data['text'] }}
                <small>{{ $n->created_at->diffForHumans() }}</small></a>@empty<div class="empty">{{ __('No notifications') }}
                </div>
            @endforelse
        @elseif($tab === 'library')
            <section class="library-hero stack">
                <div class="between flex-wrap">
                    <div>
                        <div class="eyebrow"><span></span>{{ __('Lifetime Ownership') }}</div>
                        <h1>{{ __('My Game Library') }}</h1>
                    </div>
                    <div class="library-stats">
                        <div class="lib-stat">
                            <i data-lucide="library"></i><small>{{ __('Owned games') }}</small>
                            <strong data-counter="{{ $libraryStats['total_owned'] ?? 0 }}">{{ $libraryStats['total_owned'] ?? 0 }}</strong>
                        </div>
                        <div class="lib-stat">
                            <i data-lucide="download"></i><small>{{ __('Total downloads') }}</small>
                            <strong data-library-total data-counter="{{ $libraryStats['total_downloads'] ?? 0 }}">{{ $libraryStats['total_downloads'] ?? 0 }}</strong>
                        </div>
                        <div class="lib-stat">
                            <i data-lucide="refresh-cw"></i><small>{{ __('Updates ready') }}</small>
                            <strong data-library-updates data-counter="{{ $libraryStats['updates_available'] ?? 0 }}">{{ $libraryStats['updates_available'] ?? 0 }}</strong>
                        </div>
                    </div>
                </div>
                <form method="get" action="/account/library" class="library-filters">
                    <label class="library-search"><i data-lucide="search"></i><input type="search" name="q" aria-label="{{ __('Search your library...') }}" value="{{ request('q') }}" placeholder="{{ __('Search your library...') }}"></label>
                    <select name="filter" aria-label="{{ __('Filter library') }}">
                        <option value="">{{ __('All owned games') }}</option>
                        <option value="updates" @selected(request('filter') === 'updates')>{{ __('New Update Available') }}</option>
                        <option value="downloaded" @selected(request('filter') === 'downloaded')>{{ __('Downloaded') }}</option>
                        <option value="not_downloaded" @selected(request('filter') === 'not_downloaded')>{{ __('Not yet downloaded') }}</option>
                        <option value="archived" @selected(request('filter') === 'archived')>{{ __('Archived games') }}</option>
                    </select>
                    <select name="sort" aria-label="{{ __('Sort library') }}">
                        <option value="recent" @selected(request('sort', 'recent') === 'recent')>{{ __('Recently purchased') }}</option>
                        <option value="downloaded" @selected(request('sort') === 'downloaded')>{{ __('Last downloaded') }}</option>
                        <option value="most_downloaded" @selected(request('sort') === 'most_downloaded')>{{ __('Most downloaded') }}</option>
                        <option value="title" @selected(request('sort') === 'title')>{{ __('Game name A–Z') }}</option>
                    </select>
                    <div class="library-filter-actions">
                    <button class="btn secondary compact">{{ __('Filter') }}</button>
                    @if (request()->hasAny(['game', 'q', 'filter', 'sort']))
                        <a href="/account/library" class="accent">{{ __('Clear all') }}</a>
                    @endif
                    </div>
                </form>
            </section>

            <div class="library-grid">
                @forelse($ownerships as $ownership)
                    @php($g = $ownership->game)
                    @php($hasUpdate = $ownership->hasUpdate())
                    @php($orderItems = $ownership->order?->items->filter(fn ($i) => $i->variant?->game_id === $g->id) ?? collect())
                    <article class="library-card" data-library-card="{{ $g->id }}">
                        <a href="/games/{{ $g->slug }}" class="library-card-top">
                            <div class="library-cover">
                                <img src="{{ $g->cover }}" alt="{{ $g->title }}" loading="lazy">
                                <span class="shine"></span>
                            </div>
                            <div class="library-meta">
                                <div class="library-badges">
                                    <span class="badge-lifetime"><i data-lucide="infinity"></i>{{ __('Lifetime Access') }}</span>
                                    @if ($hasUpdate)
                                        <span class="badge-update" data-update-badge="{{ $g->id }}"><i data-lucide="sparkles"></i>{{ __('New Update Available') }}</span>
                                    @endif
                                    @if (! $g->active)
                                        <span class="badge-archived"><i data-lucide="archive"></i>{{ __('Archived') }}</span>
                                    @endif
                                </div>
                                <h3>{{ $g->title }}</h3>
                                <small>{{ $g->categories->pluck('name')->join(' · ') ?: __('PC Game') }}</small>
                            </div>
                        </a>

                        <div class="library-specs">
                            <div><small>{{ $ownership->is_free ? __('Date added') : __('Purchase date') }}</small><strong>{{ $ownership->purchased_at->format('d M Y') }}</strong></div>
                            <div><small>{{ __('Game version') }}</small><strong>v{{ $g->version ?: '1.0.0' }}</strong></div>
                            @if ($g->usesDownloadLink())
                                <div><small>{{ __('Access') }}</small><strong>{{ $g->driveFileId() !== null ? __('Unlimited downloads') : __('Download link') }}</strong></div>
                            @else
                                <div><small>{{ __('ZIP file size') }}</small><strong>{{ $g->formatted_file_size }}</strong></div>
                            @endif
                            <div><small>{{ __('Download count') }}</small><strong data-dl-count="{{ $g->id }}">{{ $ownership->download_count }}</strong></div>
                            <div class="col-span-2"><small>{{ __('Last download date') }}</small><strong data-dl-last="{{ $g->id }}">{{ $ownership->last_downloaded_at ? $ownership->last_downloaded_at->format('d M Y, H:i') : __('Never downloaded') }}</strong></div>
                        </div>

                        <div class="library-actions">
                            @include('partials.game-action', ['game' => $g, 'owned' => true])
                            <a href="/games/{{ $g->slug }}" class="btn secondary compact">
                                <i data-lucide="arrow-right"></i>{{ __('View Game Details') }}
                            </a>
                        </div>

                        <div class="library-extras">
                            @foreach ($orderItems as $item)
                                @if ($item->keys->whereNotNull('sold_at')->isNotEmpty())
                                    <details class="library-keys">
                                        <summary><i data-lucide="key-round"></i>{{ __('Activation keys') }} · {{ $item->platform }}<i data-lucide="chevron-down"></i></summary>
                                        @include('partials.keys')
                                    </details>
                                @endif
                            @endforeach
                            @if ($g->release_notes)
                                <details class="library-notes" @if ($hasUpdate) open @endif>
                                    <summary><i data-lucide="sparkles"></i>{{ __('What’s new in v:version', ['version' => $g->version]) }}<i data-lucide="chevron-down"></i></summary>
                                    <p>{{ $g->release_notes }}</p>
                                </details>
                            @endif
                            @if ($ownership->order?->invoice)
                                <a class="library-invoice" href="/orders/{{ $ownership->order_id }}/invoice"><i data-lucide="receipt-text"></i>{{ __('Download Invoice') }} · {{ $ownership->order->reference }}</a>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="empty">
                        <i data-lucide="package"></i>
                        @if (($libraryStats['total_owned'] ?? 0) > 0)
                            {{ __('No owned games match your search or filter.') }}
                            <a class="btn secondary" href="/account/library">{{ __('Clear all') }}</a>
                        @else
                            {{ __('No purchases yet') }}
                            <a class="btn primary" href="/store">{{ __('Explore games') }}</a>
                        @endif
                    </div>
                @endforelse
            </div>
            {{ $ownerships->links() }}
        @else
            @if ($tab === 'overview')
                <div class="panel account-profile-card between flex-wrap">
                    <div class="flex items-center gap-4">
                        <span class="profile-avatar">
                            @if ($user->avatar)
                                <img src="{{ $user->avatar }}" alt="{{ $user->name }}">
                            @else
                                {{ mb_substr($user->name, 0, 1) }}
                            @endif
                        </span>
                        <div class="stack gap-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3>{{ $user->name }}</h3>
                                @if ($user->google_id)
                                    <span class="owned-badge"><i data-lucide="shield-check"></i>{{ __('Google account connected') }}</span>
                                @endif
                            </div>
                            <small>{{ $user->email }}</small>
                            <p class="mt-1 mb-0">{{ $user->activeOwnerships()->count() }} {{ __('owned games') }} · {{ $user->orders()->whereStatus('paid')->count() }} {{ __('completed orders') }} ·
                                {{ $user->wishlist()->count() }} {{ __('games saved') }}</p>
                        </div>
                    </div>
                    <form action="/logout" method="post">@csrf<button class="btn secondary compact"><i data-lucide="log-out"></i>{{ __('Log out') }}</button></form>
                </div>
                <h2>{{ __('Order history') }}</h2>
            @endif
            @forelse($orders as $order)
                <a class="panel between flex-wrap" href="/orders/{{ $order->id }}">
                    <div><b>{{ $order->reference }}</b><small>{{ $order->created_at->format('d M Y') }} ·
                            {{ $tab === 'payments' ? $order->payment->method : $order->items->pluck('title')->join(', ') }}</small>
                    </div><span
                        class="tag">{{ __(ucwords(str_replace('_', ' ', $tab === 'payments' ? $order->payment->status : $order->status))) }}</span><strong>{{ usd($order->total) }}
                        →</strong>
                </a>
            @empty<div class="empty"><i data-lucide="package"></i>{{ __('No purchases yet') }}<a class="btn primary"
                        href="/store">{{ __('Explore games') }}</a></div>
            @endforelse
            {{ $orders->links() }}
        @endif
    </div>
@endsection
