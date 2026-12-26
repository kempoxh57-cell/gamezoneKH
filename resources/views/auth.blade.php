@extends('layout')
@section('title', __($heading))
@section('content')
    <div class="auth-bg" style="--poster:url(/art/h0.webp)">
        <div class="panel auth-box stack">
            <h2>{{ __($heading) }}</h2>
            @if ($mode === 'verify')
                <p>{{ __('Check your inbox for the verification link to unlock checkout.') }}</p>
                <form method="post" action="/email/verification-notification">@csrf<button
                        class="btn primary">{{ __('Resend email') }}</button></form>
            @else
                <form method="post" action="/{{ $mode }}" class="stack" x-data="{ showPassword: false }">
                    @csrf
                    @if ($mode === 'login' && $errors->any())
                        <p role="alert" class="text-pink-300">{{ $errors->first() }}</p>
                    @endif
                    @if ($mode === 'reset-password')
                        <input type="hidden" name="token" value="{{ request()->route('token') }}">
                    @endif
                    @if ($mode === 'register')
                        <label>{{ __('Name') }}<input name="name" value="{{ old('name') }}" required
                                autocomplete="name"></label>
                    @endif
                    <label>{{ __('Email') }}<input type="email" name="email" value="{{ old('email', request('email')) }}"
                            autocomplete="{{ $mode === 'login' ? 'username' : 'email' }}" autocapitalize="none" spellcheck="false" required></label>
                    @if ($mode !== 'forgot-password')<label>{{ __('Password') }}<input
                                type="password" name="password" :type="showPassword ? 'text' : 'password'"
                                autocomplete="{{ $mode === 'login' ? 'current-password' : 'new-password' }}" required></label>
                        @if ($mode === 'login')
                            <label><input type="checkbox" x-model="showPassword"> {{ __('Show password') }}</label>
                            <div class="between"><label><input type="checkbox" name="remember"> {{ __('Remember me') }}</label><a
                                    class="accent" href="/forgot-password">{{ __('Forgot password?') }}</a></div>
                        @else<label>{{ __('Confirm password') }}<input type="password" name="password_confirmation"
                                    autocomplete="new-password" required></label>
                        @endif
                    @endif
                    <button type="submit" class="btn primary">{{ __($heading) }}</button>
                </form>
                @if (in_array($mode, ['login', 'register'], true))
                    <div class="auth-divider"><span>{{ __('or') }}</span></div>
                    @if (\App\Services\GoogleSignIn::clientId() && blank(config('services.google.client_secret')))
                        @include('partials.google-signin', [
                            'action' => route('auth.google', [], false),
                            'text' => $mode === 'register' ? 'signup_with' : 'signin_with',
                        ])
                    @else
                        <a href="{{ route('auth.google.redirect', [], false) }}" class="btn secondary google-oauth-btn">
                            <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
                                <path fill="#EA4335" d="M12 10.2v3.9h5.5c-.24 1.27-.96 2.34-2.04 3.06l3.3 2.56c1.92-1.77 3.04-4.38 3.04-7.48 0-.72-.06-1.41-.19-2.04H12z"/>
                                <path fill="#34A853" d="M12 22c2.7 0 4.96-.9 6.61-2.44l-3.3-2.56c-.91.61-2.08.98-3.31.98-2.55 0-4.71-1.72-5.48-4.04H3.11v2.64A9.99 9.99 0 0 0 12 22z"/>
                                <path fill="#4A90E2" d="M6.52 13.94A5.99 5.99 0 0 1 6.2 12c0-.67.12-1.33.32-1.94V7.42H3.11A9.99 9.99 0 0 0 2 12c0 1.61.39 3.13 1.11 4.58l3.41-2.64z"/>
                                <path fill="#FBBC05" d="M12 6.02c1.47 0 2.78.51 3.82 1.5l2.86-2.86C16.95 3.05 14.7 2 12 2a9.99 9.99 0 0 0-8.89 5.42l3.41 2.64C7.29 7.74 9.45 6.02 12 6.02z"/>
                            </svg>
                            <span>{{ __($mode === 'register' ? 'Sign up with Google' : 'Sign in with Google') }}</span>
                        </a>
                    @endif
                @endif
                <a class="accent text-center"
                    href="{{ $mode === 'login' ? '/register' : '/login' }}">{{ __($mode === 'login' ? 'Create an account' : 'Back to login') }}</a>
            @endif
        </div>
    </div>
@endsection
