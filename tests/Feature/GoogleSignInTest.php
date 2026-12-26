<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\GoogleSignIn;
use Firebase\JWT\JWT;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = '123456789012-gamezonekhweb.apps.googleusercontent.com';

    private string $privateKey;

    private array $jwks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['services.google.client_secret' => null]);
        Cache::forget('google-sign-in:public-keys');

        $opensslConfig = collect([
            getenv('OPENSSL_CONF') ?: null,
            'C:\\xampp\\php\\extras\\openssl\\openssl.cnf',
            'C:\\xampp\\php\\extras\\ssl\\openssl.cnf',
        ])->first(fn ($path) => $path && is_file($path));

        $args = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ] + ($opensslConfig ? ['config' => $opensslConfig] : []);

        $res = openssl_pkey_new($args);
        openssl_pkey_export($res, $privatePem, null, $opensslConfig ? ['config' => $opensslConfig] : []);
        $details = openssl_pkey_get_details($res);

        $this->privateKey = $privatePem;
        $this->jwks = [
            'keys' => [[
                'kty' => 'RSA',
                'alg' => 'RS256',
                'use' => 'sig',
                'kid' => 'test-key-1',
                'n' => rtrim(strtr(base64_encode($details['rsa']['n']), '+/', '-_'), '='),
                'e' => rtrim(strtr(base64_encode($details['rsa']['e']), '+/', '-_'), '='),
            ]],
        ];

        Http::fake([
            'https://www.googleapis.com/oauth2/v3/certs' => Http::response($this->jwks, 200, [
                'Cache-Control' => 'public, max-age=3600',
            ]),
        ]);
    }

    private function makeGoogleToken(string $nonce, array $overrides = []): string
    {
        $now = time();
        $payload = array_merge([
            'iss' => 'https://accounts.google.com',
            'aud' => self::CLIENT_ID,
            'azp' => self::CLIENT_ID,
            'sub' => 'google-sub-10001',
            'email' => 'player@gmail.com',
            'email_verified' => true,
            'name' => 'Sokha Dara',
            'nonce' => $nonce,
            'iat' => $now - 10,
            'exp' => $now + 300,
        ], $overrides);

        return JWT::encode($payload, $this->privateKey, 'RS256', 'test-key-1');
    }

    public function test_login_and_register_render_google_sign_in_only_when_configured(): void
    {
        config(['services.google.client_id' => null]);

        $this->get('/login')->assertOk()->assertDontSee('accounts.google.com/gsi/client', false);
        $this->get('/register')->assertOk()->assertDontSee('accounts.google.com/gsi/client', false);

        config(['services.google.client_id' => self::CLIENT_ID]);

        $this->get('/login')
            ->assertOk()
            ->assertSee('accounts.google.com/gsi/client', false)
            ->assertSee('data-client_id="'.self::CLIENT_ID.'"', false)
            ->assertSee('action="/auth/google"', false)
            ->assertSee('data-text="signin_with"', false);

        $this->get('/register')
            ->assertOk()
            ->assertSee('accounts.google.com/gsi/client', false)
            ->assertSee('data-client_id="'.self::CLIENT_ID.'"', false)
            ->assertSee('action="/auth/google"', false)
            ->assertSee('data-text="signup_with"', false);
    }

    public function test_admin_can_configure_google_client_id_in_settings(): void
    {
        config(['services.google.client_id' => null]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post('/admin/settings', [
                'name' => 'GameZone KH',
                'threshold' => 3,
                'google_client_id' => 'not-a-valid-client-id',
            ])
            ->assertSessionHasErrors('google_client_id');

        $this->actingAs($admin)
            ->post('/admin/settings', [
                'name' => 'GameZone KH',
                'threshold' => 3,
                'google_client_id' => ' '.self::CLIENT_ID.' ',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::CLIENT_ID, Setting::read('google_client_id'));
        $this->assertSame(self::CLIENT_ID, GoogleSignIn::clientId());
    }

    public function test_user_can_create_account_and_login_with_google(): void
    {
        Notification::fake();
        config(['services.google.client_id' => self::CLIENT_ID]);

        // Visit register page to initialize the session nonce
        $this->get('/register')->assertOk();
        $nonce = session('google_challenge.nonce');
        $this->assertNotEmpty($nonce);

        $credential = $this->makeGoogleToken($nonce);

        $this->post('/auth/google', ['credential' => $credential])
            ->assertRedirect('/account');

        $user = User::where('email', 'player@gmail.com')->firstOrFail();
        $this->assertSame('google-sub-10001', $user->google_id);
        $this->assertSame('Sokha Dara', $user->name);
        $this->assertSame('customer', $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        Notification::assertNothingSent();

        // Log out and sign in again with the same Google account (no duplicate user created)
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();

        $this->get('/login')->assertOk();
        $loginNonce = session('google_challenge.nonce');
        $this->post('/auth/google', ['credential' => $this->makeGoogleToken($loginNonce)])
            ->assertRedirect('/account');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_non_gmail_google_account_still_requires_email_verification(): void
    {
        Notification::fake();
        config(['services.google.client_id' => self::CLIENT_ID]);

        $this->get('/register')->assertOk();
        $nonce = session('google_challenge.nonce');

        $credential = $this->makeGoogleToken($nonce, [
            'sub' => 'google-sub-yahoo',
            'email' => 'player@yahoo.com',
        ]);

        $this->post('/auth/google', ['credential' => $credential])
            ->assertRedirect('/email/verify');

        $user = User::where('email', 'player@yahoo.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_existing_customer_account_logs_in_directly_with_google_without_duplication(): void
    {
        config([
            'services.google.client_id' => self::CLIENT_ID,
            'services.google.client_secret' => 'test-google-secret',
            'services.google.redirect' => 'http://localhost:8000/auth/google/callback',
        ]);

        $existing = User::factory()->create([
            'name' => 'Existing Customer',
            'email' => 'customer@gmail.com',
            'password' => 'Secret123!',
            'google_id' => null,
            'role' => 'customer',
        ]);

        $socialiteUser = (new SocialiteUser)->map([
            'id' => 'google-sub-existing-customer',
            'name' => 'Existing Customer',
            'email' => 'customer@gmail.com',
            'avatar' => 'https://lh3.googleusercontent.com/a/customer-pic',
        ]);
        $socialiteUser->user = ['email_verified' => true];

        $provider = \Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($socialiteUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $this->get('/auth/google/callback?code=sample-code&state=sample-state')
            ->assertRedirect('/account');

        $this->assertAuthenticatedAs($existing);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame('google-sub-existing-customer', $existing->fresh()->google_id);
        $this->assertSame('https://lh3.googleusercontent.com/a/customer-pic', $existing->fresh()->avatar);
    }

    public function test_existing_admin_account_must_connect_google_from_settings(): void
    {
        config(['services.google.client_id' => self::CLIENT_ID]);
        $existing = User::factory()->create([
            'email' => 'existing-admin@gmail.com',
            'password' => 'Secret123!',
            'google_id' => null,
            'role' => 'admin',
        ]);

        // Unlinked admin account cannot be taken over via /auth/google
        $this->get('/login')->assertOk();
        $nonce = session('google_challenge.nonce');
        $this->post('/auth/google', ['credential' => $this->makeGoogleToken($nonce, [
            'sub' => 'google-sub-existing',
            'email' => 'existing-admin@gmail.com',
        ])])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('google');
        $this->assertGuest();

        // Sign in with password, then connect Google in Account Settings
        $this->post('/login', ['email' => 'existing-admin@gmail.com', 'password' => 'Secret123!'])
            ->assertRedirect('/admin');

        $this->get('/account/settings')
            ->assertOk()
            ->assertSee('action="/account/google"', false)
            ->assertSee('Connect your Google account for one-click sign in.');

        $connectNonce = session('google_challenge.nonce');
        $this->post('/account/google', ['credential' => $this->makeGoogleToken($connectNonce, [
            'sub' => 'google-sub-existing',
            'email' => 'existing-admin@gmail.com',
        ])])
            ->assertRedirect('/account/settings')
            ->assertSessionHas('success', 'Google account connected.');

        $this->assertSame('google-sub-existing', $existing->fresh()->google_id);

        $this->get('/account/settings')
            ->assertOk()
            ->assertSee('Google account connected')
            ->assertDontSee('action="/account/google"', false);

        // Now Google Sign-In works after logout
        $this->post('/logout');
        $this->get('/login')->assertOk();
        $loginNonce = session('google_challenge.nonce');
        $this->post('/auth/google', ['credential' => $this->makeGoogleToken($loginNonce, [
            'sub' => 'google-sub-existing',
            'email' => 'existing-admin@gmail.com',
        ])])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($existing);
    }

    public function test_google_sign_in_rejects_invalid_nonce_and_unverified_email(): void
    {
        config(['services.google.client_id' => self::CLIENT_ID]);
        $this->get('/login')->assertOk();

        $this->post('/auth/google', ['credential' => $this->makeGoogleToken('wrong-nonce')])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('google');
        $this->assertGuest();

        $this->get('/login')->assertOk();
        $nonce = session('google_challenge.nonce');
        $this->post('/auth/google', ['credential' => $this->makeGoogleToken($nonce, ['email_verified' => false])])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    public function test_oauth_redirect_and_callback_creates_user_with_avatar_and_logs_out(): void
    {
        config([
            'services.google.client_id' => self::CLIENT_ID,
            'services.google.client_secret' => 'test-google-secret',
            'services.google.redirect' => 'http://localhost:8000/auth/google/callback',
        ]);

        $this->get('/login')
            ->assertOk()
            ->assertSee('Sign in with Google')
            ->assertSee('href="/auth/google"', false);

        $redirect = $this->get('/auth/google');
        $redirect->assertRedirect();
        $location = (string) $redirect->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/auth', $location);
        $this->assertStringContainsString(urlencode('http://localhost:8000/auth/google/callback'), $location);

        $socialiteUser = (new SocialiteUser)->map([
            'id' => 'oauth-sub-9001',
            'name' => 'Vannak Google',
            'email' => 'vannak@gmail.com',
            'avatar' => 'https://lh3.googleusercontent.com/a/avatar9001',
        ]);
        $socialiteUser->user = ['email_verified' => true];

        $provider = \Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($socialiteUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $this->get('/auth/google/callback?code=sample-auth-code&state=sample-state')
            ->assertRedirect('/account');

        $user = User::where('email', 'vannak@gmail.com')->firstOrFail();
        $this->assertSame('oauth-sub-9001', $user->google_id);
        $this->assertSame('https://lh3.googleusercontent.com/a/avatar9001', $user->avatar);
        $this->assertAuthenticatedAs($user);

        $this->get('/account')
            ->assertOk()
            ->assertSee('Vannak Google')
            ->assertSee('vannak@gmail.com')
            ->assertSee('https://lh3.googleusercontent.com/a/avatar9001', false)
            ->assertSee('action="/logout"', false);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_oauth_handles_cancelled_login_and_missing_config_gracefully(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $this->get('/auth/google')
            ->assertRedirect('/login')
            ->assertSessionHasErrors('google');

        config([
            'services.google.client_id' => self::CLIENT_ID,
            'services.google.client_secret' => 'test-google-secret',
            'services.google.redirect' => 'http://localhost:8000/auth/google/callback',
        ]);

        $this->get('/auth/google/callback?error=access_denied')
            ->assertRedirect('/login')
            ->assertSessionHasErrors('google');
        $this->assertGuest();

        $provider = \Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->once()->andThrow(new \RuntimeException('Invalid token'));
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $this->get('/auth/google/callback?code=bad-code')
            ->assertRedirect('/login')
            ->assertSessionHasErrors('google');
        $this->assertGuest();
    }
}
