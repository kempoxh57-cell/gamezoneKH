<?php

namespace App\Http\Controllers;

use App\Models\GamePlatform;
use App\Models\User;
use App\Services\Basket;
use App\Services\Fulfillment;
use App\Services\GoogleSignIn;
use App\Services\Media;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    private function rules()
    {
        return ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()];
    }

    public function login(Request $r, Basket $basket)
    {
        $data = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attemptWhen($data + ['active' => true], fn (User $user) => app()->environment('local') || ! $user->isLocalDemo(), $r->boolean('remember'))) {
            return redirect()->route('login')->withErrors(['email' => __('auth.failed')])->onlyInput('email');
        }
        return $this->finishLogin($r, $basket);
    }

    private function googleOAuthConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    public function redirectToGoogle(Request $request)
    {
        if (! $this->googleOAuthConfigured()) {
            return redirect()->route('login')->withErrors([
                'google' => __('Google OAuth is not configured yet. Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in .env.'),
            ]);
        }

        if ($request->user()) {
            if ($request->boolean('connect') && $request->user()->hasVerifiedEmail() && $request->user()->active) {
                $request->session()->put('google_oauth_connect_user', $request->user()->id);
            } else {
                return redirect($request->user()->isAdmin() ? '/admin' : '/account');
            }
        }

        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback(Request $request, Basket $basket)
    {
        $connectId = $request->session()->pull('google_oauth_connect_user');
        $isConnecting = $connectId && $request->user() && (int) $request->user()->id === (int) $connectId;
        $errorRedirect = $isConnecting ? '/account/settings' : '/login';

        if (! $this->googleOAuthConfigured()) {
            return redirect($errorRedirect)->withErrors(['google' => __('Google OAuth is not configured yet.')]);
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect($errorRedirect)->withErrors(['google' => __('Google sign-in was cancelled or denied.')]);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable) {
            return redirect($errorRedirect)->withErrors(['google' => __('Google sign-in failed. Please try again or use your password.')]);
        }

        $googleId = trim((string) $googleUser->getId());
        $email = Str::lower(trim((string) $googleUser->getEmail()));
        $rawUser = is_array($googleUser->user ?? null) ? $googleUser->user : [];
        $emailVerified = array_key_exists('email_verified', $rawUser)
            ? (bool) $rawUser['email_verified']
            : (array_key_exists('verified_email', $rawUser) ? (bool) $rawUser['verified_email'] : true);

        if ($googleId === '' || strlen($googleId) > 255 || ! $emailVerified
            || $email === '' || strlen($email) > 160 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect($errorRedirect)->withErrors(['google' => __('Google sign-in failed. Please try again or use your password.')]);
        }

        $rawAvatar = $googleUser->getAvatar();
        $avatar = (is_string($rawAvatar) && str_starts_with($rawAvatar, 'https://') && strlen($rawAvatar) <= 255)
            ? $rawAvatar
            : null;
        $name = Str::substr(trim((string) ($googleUser->getName() ?: Str::before($email, '@'))), 0, 90);

        $identity = [
            'id' => $googleId,
            'email' => $email,
            'name' => $name,
            'avatar' => $avatar,
            'authoritative' => str_ends_with($email, '@gmail.com') || ! empty($rawUser['hd']),
        ];

        if ($isConnecting) {
            return $this->linkGoogleIdentity($request, $request->user(), $identity);
        }

        if ($request->user()) {
            return redirect($request->user()->isAdmin() ? '/admin' : '/account');
        }

        return $this->completeGoogleLogin($request, $identity, $basket);
    }

    public function google(Request $request, GoogleSignIn $google, Basket $basket)
    {
        $identity = $google->verify($request);
        if (! $identity) {
            return redirect('/login')->withErrors(['google' => __('Google sign-in failed. Please try again or use your password.')]);
        }

        return $this->completeGoogleLogin($request, $identity, $basket);
    }

    private function completeGoogleLogin(Request $request, array $identity, Basket $basket)
    {
        $failed = fn () => redirect('/login')->withErrors(['google' => __('Google sign-in failed. Please try again or use your password.')]);

        try {
            $user = DB::transaction(function () use ($identity) {
                $user = User::withTrashed()->where('google_id', $identity['id'])->lockForUpdate()->first();
                if ($user) {
                    if (! $user->avatar && ! empty($identity['avatar'])) {
                        $user->forceFill(['avatar' => $identity['avatar']])->save();
                    }

                    return $user;
                }

                // Match an existing account by email if it has not been linked to another Google ID.
                $existing = User::withTrashed()->whereRaw('LOWER(email) = ?', [$identity['email']])->lockForUpdate()->first();
                if ($existing) {
                    if ($existing->trashed() || ! $existing->active || $existing->google_id !== null
                        || $existing->role === 'admin' || ! $identity['authoritative']
                        || ($existing->isLocalDemo() && ! app()->environment('local'))) {
                        return null;
                    }

                    $existing->forceFill([
                        'google_id' => $identity['id'],
                        'avatar' => $existing->avatar ?: ($identity['avatar'] ?? null),
                        'email_verified_at' => $existing->email_verified_at ?: now(),
                    ])->save();

                    return $existing;
                }

                $user = new User;
                $user->forceFill([
                    'name' => $identity['name'],
                    'email' => $identity['email'],
                    'google_id' => $identity['id'],
                    'avatar' => $identity['avatar'] ?? null,
                    'email_verified_at' => $identity['authoritative'] ? now() : null,
                    'password' => Str::random(64),
                    'role' => 'customer',
                ])->save();

                return $user;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return $failed();
        }

        if (! $user) {
            return redirect('/login')->withErrors(['google' => __('Sign in with your password first, then connect Google in Account Settings.')]);
        }
        if ($user->trashed() || ! $user->active || $user->google_id !== $identity['id']
            || Str::lower($user->email) !== $identity['email'] || ($user->isLocalDemo() && ! app()->environment('local'))) {
            return $failed();
        }
        if ($user->wasRecentlyCreated) {
            event(new Registered($user));
        }
        Auth::login($user);

        return $this->finishLogin($request, $basket);
    }

    public function connectGoogle(Request $request, GoogleSignIn $google)
    {
        $identity = $google->verify($request);
        if (! $identity) {
            return redirect('/account/settings')->withErrors(['google' => __('Use the Google account with the same email as your store account.')]);
        }

        return $this->linkGoogleIdentity($request, $request->user(), $identity);
    }

    private function linkGoogleIdentity(Request $request, User $user, array $identity)
    {
        $connected = false;
        if ($identity['email'] === Str::lower($user->email)) {
            $update = ['google_id' => $identity['id']];
            if (! $user->avatar && ! empty($identity['avatar'])) {
                $update['avatar'] = $identity['avatar'];
            }
            try {
                $connected = User::whereKey($user->id)->where('active', true)->where('email', $user->email)
                    ->whereNull('google_id')->update($update) === 1;
            } catch (UniqueConstraintViolationException) {
                // Another account already owns this Google identity.
            }
        }
        if (! $connected) {
            return redirect('/account/settings')->withErrors(['google' => __('Use the Google account with the same email as your store account.')]);
        }
        $user->refresh();
        $request->session()->regenerate();

        return redirect('/account/settings')->with('success', __('Google account connected.'));
    }

    private function finishLogin(Request $r, Basket $basket)
    {
        $r->session()->forget('google_challenge');
        $r->session()->regenerate();
        $basket->mergeGuest();
        if (! $r->user()->hasVerifiedEmail() && $r->user()->google_id) {
            return redirect('/email/verify');
        }

        return $this->afterLogin($r);
    }

    private function afterLogin(Request $request)
    {
        $isAdmin = $request->user()->isAdmin();
        if ($isAdmin) {
            $request->session()->forget('buy_now');
        } elseif ($redirect = $this->resumePurchase($request)) {
            return $redirect;
        }

        // Resume a protected page only when it belongs to this account's area.
        $intended = $request->session()->pull('url.intended', '');
        if (str_starts_with($intended, url('/').'/')) {
            $adminPage = Str::is([url('/admin'), url('/admin').'/*'], Str::before($intended, '?'));
            if ($adminPage === $isAdmin) {
                return redirect($intended);
            }
        }

        return redirect($isAdmin ? '/admin' : '/account');
    }

    public function register(Request $r, Basket $basket)
    {
        $data = $r->validate(['name' => 'required|string|max:90', 'email' => 'required|email|max:160|unique:users', 'password' => $this->rules()]);
        $user = User::create($data);
        event(new Registered($user));
        Auth::login($user);
        $r->session()->regenerate();
        $basket->mergeGuest();

        return redirect('/email/verify');
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect($r->input('next') === 'login' ? '/login' : '/');
    }

    public function forgot(Request $r)
    {
        Password::sendResetLink($r->validate(['email' => 'required|email']));

        return back()->with('success', 'If your account exists, a password reset link is on its way.');
    }

    public function reset(Request $r)
    {
        $data = $r->validate(['email' => 'required|email', 'token' => 'required|string', 'password' => $this->rules(), 'password_confirmation' => 'required']);
        $status = Password::reset($data, function (User $user, $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET ? redirect('/login')->with('success', __($status)) : back()->withErrors(['email' => __($status)]);
    }

    public function verify(EmailVerificationRequest $r)
    {
        $r->fulfill();

        return $this->afterLogin($r)->with('success', 'Email verified.');
    }

    private function resumePurchase(Request $request)
    {
        if (! $request->session()->has('buy_now')) {
            return null;
        }
        $customer = $request->user();
        if (! $customer->hasVerifiedEmail()) {
            return redirect('/email/verify');
        }
        $intent = $request->session()->pull('buy_now');
        $request->session()->forget('url.intended');
        $variant = GamePlatform::find($intent['variant']);
        if (! $variant || $intent['until'] < now()->timestamp) {
            return redirect('/store');
        }
        if ($customer->ownsGame($variant->game_id)) {
            return redirect('/account/library?game='.$variant->game_id);
        }
        try {
            $order = app(Fulfillment::class)->buyNow($customer, $variant->id, $intent['expected']);
        } catch (ValidationException $error) {
            return redirect('/games/'.$variant->game->slug)->withErrors($error->errors());
        }

        return redirect('/orders/'.$order->id);
    }

    public function resend(Request $r)
    {
        if (! $r->user()->hasVerifiedEmail()) {
            $r->user()->sendEmailVerificationNotification();
        }

        return back()->with('success', 'Check your inbox for your verification link.');
    }

    public function profile(Request $r)
    {
        $user = $r->user();
        $data = $r->validate(['name' => 'required|string|max:90', 'avatar' => 'nullable|'.Media::RULE]);
        unset($data['avatar']);
        if ($r->hasFile('avatar')) {
            $data['avatar'] = Media::store($r->file('avatar'), 'avatars');
        }
        $user->forceFill($data)->save();

        return back()->with('success', 'Profile updated.');
    }

    public function changePassword(Request $r)
    {
        $data = $r->validate(['current_password' => 'required|current_password', 'password' => $this->rules()]);
        $r->user()->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        $r->session()->regenerate();

        return back()->with('success', 'Password updated.');
    }
}
