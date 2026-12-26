<!doctype html>
<html lang="en">

<head>@include('partials.head')</head>

<body class="admin" x-data="{ mini: false, menu: false }" :class="{ 'collapsed': mini, 'menu-open': menu }" @keydown.escape.window="menu=false">
    <aside class="sidebar">
        @include('partials.logo')
        <nav>
            @foreach (['' => 'layout-dashboard', 'games' => 'gamepad-2', 'versions' => 'upload', 'ownerships' => 'shield-check', 'downloads' => 'download', 'categories' => 'layout-grid', 'platforms' => 'monitor', 'keys' => 'key-round', 'orders' => 'package', 'payments' => 'receipt-text', 'users' => 'users', 'coupons' => 'ticket', 'flash-sales' => 'zap', 'reviews' => 'star', 'banners' => 'images', 'reports' => 'chart-column', 'subscribers' => 'bell', 'activity' => 'clock', 'settings' => 'settings'] as $path => $icon)
                <a href="/admin{{ $path ? '/' . $path : '' }}" class="{{ (request()->segment(2) ?? '') === $path ? 'selected' : '' }}"
                    title="{{ $path ?: 'Overview' }}"><i
                        data-lucide="{{ $icon }}"></i><span>{{ $path ? ucwords(str_replace('-', ' ', $path)) : 'Overview' }}</span></a>
            @endforeach
        </nav>
    </aside>
    <div class="admin-area">
        <header class="between"><button class="icon" aria-label="Toggle sidebar"
                @click="innerWidth<=900 ? menu=!menu : mini=!mini"><i data-lucide="menu"></i></button><a href="/"
                class="accent ml-auto">Storefront</a>
            <form action="/logout" method="post">@csrf<button class="icon" aria-label="Log out"><i
                        data-lucide="log-out"></i></button></form>
        </header>
        @include('partials.messages')
        <main class="stack" @click="menu=false">
            <div class="eyebrow"><span></span>GameZone KH · Admin</div>
            <h1>@yield('title')</h1>@yield('content')
        </main>
    </div>
</body>

</html>
