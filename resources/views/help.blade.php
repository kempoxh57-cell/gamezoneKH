@extends('layout')
@section('content')
    <div class="wrap page stack">
        <h1>{{ __('How to buy') }}</h1>
        <section class="panel stack">
            <p>Open a game from Home or Store to check its price, platform and availability.</p>
            <p>For a game marked Free, sign in and choose Download. The game is added to your library automatically. You can download it again there.</p>
            <p>Choose a game, check the PC platform and activation region, then add the game to your cart. Sign in with a verified
                email to check out.</p>
            <h2 id="payments">KHQR payments</h2>
            <p>Choose Buy Now on a paid game's page or check out your cart. Confirm the price and merchant before scanning a live KHQR. After payment, use Download in your library to download again. Some downloads open on the file host selected by the store.</p>
            <h2 id="activation">Key activation</h2>
            <p>Open your game library after payment. Copy the key and use the activation or redeem option in the indicated PC client.
                Keep your key private.</p>
            @if (!empty($site['support']))
                <a class="accent" href="mailto:{{ $site['support'] }}">{{ $site['support'] }}</a>
            @endif
        </section>
    </div>
@endsection
