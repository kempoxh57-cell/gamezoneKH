@extends('layout')
@section('title', __('Admin access required'))
@section('content')
    <div class="auth-bg" style="--poster:url(/art/h0.webp)">
        <div class="panel auth-box stack">
            <h2>{{ __('Admin access required') }}</h2>
            <p>{{ __('You are signed in as :email. This account does not have admin access.', ['email' => auth()->user()->email]) }}</p>
            <form action="/logout" method="post">
                @csrf
                <input type="hidden" name="next" value="login">
                <button class="btn primary w-full">{{ __('Log out and switch accounts') }}</button>
            </form>
            <a class="accent text-center" href="/account">{{ __('My account') }}</a>
        </div>
    </div>
@endsection
