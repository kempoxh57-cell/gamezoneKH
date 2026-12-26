<!doctype html>
<html lang="{{ app()->getLocale() }}">

<head>@include('partials.head')</head>

<body x-data="{ mobile: false, search: false, cart: false }" @keydown.escape.window="mobile=search=cart=false" @open-cart.window="cart=true"
    @keydown.window.slash="if(!['INPUT','TEXTAREA'].includes($event.target.tagName)){ $event.preventDefault();search=true }"
    x-effect="if(search) $nextTick(()=>$refs.searchbox.focus());document.body.classList.toggle('locked',!!(mobile||search||cart))">
    <header id="navbar">
        <div class="wrap bar">
            <button class="icon mobile-toggle" aria-label="Menu" @click="mobile=!mobile"><i data-lucide="menu"></i></button>
            @include('partials.logo')
            <nav class="links" :class="{ expanded: mobile }"
                @click.outside="if(!$event.target.closest('.mobile-toggle'))mobile=false">
                <a class="{{ request()->is('/') ? 'current' : '' }}" href="/">{{ __('Home') }}</a>
                <a class="{{ request()->is('store') && !request('show') ? 'current' : '' }}" href="/store">{{ __('Store') }}</a>
                <a href="/account/library" @if (request()->is('account/library')) class="current" aria-current="page" @endif>{{ __('Game Library') }}</a>
                <a href="/store?show=offers" class="{{ request('show') === 'offers' ? 'current' : '' }}">{{ __('Special Offers') }}</a>
                <a href="/store?show=new" class="{{ request('show') === 'new' ? 'current' : '' }}">{{ __('New Releases') }}</a>
                <div class="mobile-only"><a href="/wishlist">{{ __('Wishlist') }}</a><a
                        href="/locale/{{ app()->isLocale('en') ? 'km' : 'en' }}">English / ខ្មែរ</a>
                    @guest<a href="/login">{{ __('Log in') }}</a><a href="/register">{{ __('Register') }}</a>@endguest
                </div>
            </nav>
            <div class="tools">
                <button class="search-trigger" aria-label="Search" @click="search=true"><i
                        data-lucide="search"></i><span>{{ __('Search games...') }}</span><kbd>/</kbd></button>
                <a class="lang" href="/locale/{{ app()->isLocale('en') ? 'km' : 'en' }}" title="English / ខ្មែរ"><i
                        data-lucide="globe"></i>{{ app()->isLocale('en') ? 'EN' : 'ខ្មែរ' }}</a>
                <a href="/wishlist" aria-label="Wishlist" class="nav-heart icon"><i data-lucide="heart"></i></a>
                <a href="/cart" class="icon cart-icon" aria-label="Cart" @click.prevent="cart=true"><i data-lucide="shopping-cart"></i><b
                        id="quantity">{{ $basket['count'] }}</b></a>
                <span class="split"></span>
                @guest<a href="/login" class="login-link">{{ __('Log in') }}</a><a class="btn primary compact"
                        href="/register">{{ __('Register') }}</a>
                @else
                    <div class="dropdown" x-data="{ open: false }" @click.outside="open=false" @keydown.escape="open=false">
                        <button aria-label="Profile" @click="open=!open"><span class="avatar">
                                @if (auth()->user()->avatar)
                                    <img src="{{ auth()->user()->avatar }}"
                                        alt="">@else{{ mb_substr(auth()->user()->name, 0, 1) }}
                                @endif
                            </span><i data-lucide="chevron-down"></i></button>
                        <div class="menu" x-cloak x-show="open" x-transition>
                            @if (auth()->user()->isAdmin())
                                <a href="/admin">Admin dashboard</a>
                            @endif
                            <a href="/account">{{ __('My account') }}</a><a href="/account/library">{{ __('Game Library') }}</a><a
                                href="/account/orders">{{ __('Orders') }}</a>
                            <form action="/logout" method="post">@csrf<button>{{ __('Log out') }}</button></form>
                        </div>
                    </div>
                @endguest
            </div>
        </div>
    </header>
    @include('partials.messages')
    <main>@yield('content')</main>
    <footer>
        <div class="wrap">
            <div class="foot">
                <div>@include('partials.logo')<p>{{ __('Digital PC games and activation keys for Cambodia.') }}</p>
                </div>
                <div>
                    <h3>{{ __('Explore') }}</h3><a href="/store">{{ __('Store') }}</a><a
                        href="/store?show=offers">{{ __('Special Offers') }}</a><a
                        href="/store?show=new">{{ __('New Releases') }}</a>
                </div>
                <div>
                    <h3>{{ __('Account') }}</h3><a href="/account/library">{{ __('Game Library') }}</a><a
                        href="/account/orders">{{ __('Orders') }}</a><a href="/wishlist">{{ __('Wishlist') }}</a>
                </div>
                <div>
                    <h3>{{ __('Support') }}</h3><a href="/help">{{ __('How to buy') }}</a><a
                        href="/help#activation">{{ __('Key activation') }}</a><a
                        href="/help#payments">{{ __('KHQR payments') }}</a>
                </div>
            </div>
            <div class="copyright">© {{ date('Y') }} {{ $site['name'] ?? 'GameZone KH' }} <span>Phnom Penh, Cambodia</span>
            </div>
        </div>
    </footer>
    <div x-cloak x-show="cart||search" x-transition.opacity class="shade" @click="cart=search=false"></div>
    <aside x-cloak x-show="cart" x-transition:enter="slide" x-transition:enter-start="off-right" x-transition:leave="slide"
        x-transition:leave-end="off-right" class="drawer">
        <div class="between">
            <h2>{{ __('Shopping cart') }}</h2><button class="icon" @click="cart=false" aria-label="Close cart"><i
                    data-lucide="x"></i></button>
        </div>
        <div id="basket">@include('basket')</div>
    </aside>
    <section class="search-modal panel" x-show="search" x-transition x-cloak>
        <form action="/store" class="flex gap-3 items-center"><i data-lucide="search"></i><input type="search"
                placeholder="{{ __('Search games...') }}" x-ref="searchbox" id="suggest" maxlength="100" name="q"
                autocomplete="off"><button class="icon" type="button" aria-label="Close search" @click="search=false"><i
                    data-lucide="x"></i></button></form>
        <div id="matches"></div>
    </section>
    <dialog id="viewer" aria-label="{{ __('Game Preview') }}"><button class="icon" aria-label="Close" onclick="this.closest('dialog').close()"><i
                data-lucide="x"></i></button>
        <div></div>
    </dialog>
</body>

</html>
