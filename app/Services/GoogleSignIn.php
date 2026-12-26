<?php

namespace App\Services;

use App\Models\Setting;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class GoogleSignIn
{
    public const CLIENT_PATTERN = '/\A[0-9]+(?:-[A-Za-z0-9_-]+)?\.apps\.googleusercontent\.com\z/';

    private const CERTS = 'https://www.googleapis.com/oauth2/v3/certs';

    public static function clientId(): ?string
    {
        $id = config('services.google.client_id') ?: Setting::read('google_client_id');

        return is_string($id) && preg_match(self::CLIENT_PATTERN, $id) ? $id : null;
    }

    public static function nonce(Request $request): string
    {
        $session = $request->session();
        $challenge = $session->get('google_challenge');
        $user = $request->user()?->id;
        if (! $challenge || $challenge['expires'] <= time() || $challenge['user'] !== $user) {
            $challenge = ['nonce' => Str::random(48), 'expires' => time() + 900, 'user' => $user];
            $session->put('google_challenge', $challenge);
        }

        return $challenge['nonce'];
    }

    public function verify(Request $request): ?array
    {
        $challenge = $request->session()->pull('google_challenge');
        $id = self::clientId();
        $token = $request->post('credential');
        if (! $id || ! $challenge || $challenge['expires'] <= time() || $challenge['user'] !== $request->user()?->id
            || ! is_string($token) || strlen($token) > 8192 || substr_count($token, '.') !== 2) {
            return null;
        }

        try {
            $keys = $this->keys();
            $claims = JWT::decode($token, $keys);
        } catch (\Exception) {
            // Never log credentials or include the provider response in an error.
            return null;
        }

        if (! in_array($claims->iss ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)
            || ($claims->aud ?? null) !== $id || ($claims->azp ?? $id) !== $id
            || ! is_int($claims->exp ?? null) || $claims->exp <= time()
            || ! is_int($claims->iat ?? null) || $claims->iat > time()
            || ! is_string($claims->nonce ?? null) || ! hash_equals($challenge['nonce'], $claims->nonce)
            || ! is_string($claims->sub ?? null) || $claims->sub === '' || strlen($claims->sub) > 255
            || ($claims->email_verified ?? false) !== true || ! is_string($claims->email ?? null)
            || strlen($claims->email) > 160 || ! filter_var($claims->email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $email = Str::lower($claims->email);
        $name = is_string($claims->name ?? null) ? trim($claims->name) : '';

        return [
            'id' => $claims->sub,
            'email' => $email,
            'name' => Str::substr($name ?: Str::before($email, '@'), 0, 90),
            // Third-party mailboxes still need the store's email verification.
            'authoritative' => str_ends_with($email, '@gmail.com') || ! empty($claims->hd),
        ];
    }

    private function keys(): array
    {
        $cacheKey = 'google-sign-in:public-keys';
        $jwks = Cache::get($cacheKey);
        if (! $jwks) {
            $response = Http::withoutRedirecting()->connectTimeout(3)->timeout(6)->get(self::CERTS);
            if (! $response->ok() || ! is_array($response->json('keys'))) {
                throw new \RuntimeException('Google signing keys unavailable.');
            }
            $jwks = ['keys' => array_filter($response->json('keys'),
                fn ($key) => ($key['alg'] ?? null) === 'RS256' && ($key['use'] ?? null) === 'sig')];
            preg_match('/max-age=(\d+)/i', $response->header('Cache-Control'), $match);
            $ttl = min(3600, (int) ($match[1] ?? 300) - (int) $response->header('Age'));
            if ($jwks['keys'] && $ttl > 0) {
                Cache::put($cacheKey, $jwks, $ttl);
            }
        }

        return JWK::parseKeySet($jwks);
    }
}
