<?php

namespace App\Services;

use Google\Auth\Credentials\ServiceAccountCredentials;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class GoogleDrive
{
    public static function configured(): bool
    {
        try {
            self::credentials();

            return true;
        } catch (DriveFailure) {
            return false;
        }
    }

    private static function credentials(): array
    {
        $path = config('services.google_drive.credentials');
        if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
            throw new DriveFailure('The service account JSON file is missing or unreadable. Check GOOGLE_DRIVE_CREDENTIALS.');
        }

        try {
            $json = trim(file_get_contents($path));
        } catch (\ErrorException) {
            throw new DriveFailure('Cannot read the service account JSON file.');
        }
        if ($json === '') {
            throw new DriveFailure('The service account JSON file is empty. Save the complete Google JSON key at the configured private path.');
        }
        if (str_starts_with($json, "\xEF\xBB\xBF")) {
            $json = substr($json, 3);
        }
        try {
            $key = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new DriveFailure('Invalid service account JSON (JSON error '.$error->getCode().').');
        }
        if (($key['type'] ?? null) !== 'service_account' || ! filter_var($key['client_email'] ?? null, FILTER_VALIDATE_EMAIL)
            || ! is_string($key['private_key'] ?? null) || trim($key['private_key']) === '') {
            throw new DriveFailure('Expected a Google service account JSON key with client_email and private_key.');
        }

        return $key;
    }

    private function accessToken(array $key, string $cacheKey, bool $refresh = false): string
    {
        if (! $refresh && ($cached = Cache::get($cacheKey))) {
            return Crypt::decryptString($cached);
        }

        if (! openssl_pkey_get_private($key['private_key'])) {
            throw new DriveFailure('OpenSSL cannot read the service account private key.');
        }
        $credentials = new ServiceAccountCredentials('https://www.googleapis.com/auth/drive.readonly', $key);
        $token = $credentials->fetchAuthToken(function (RequestInterface $request) {
            $response = Http::withoutRedirecting()->connectTimeout(5)->timeout(10)
                ->withBody((string) $request->getBody(), $request->getHeaderLine('Content-Type'))
                ->post((string) $request->getUri());
            if (! $response->successful()) {
                throw DriveFailure::fromResponse('Google OAuth', $response);
            }

            return $response->toPsrResponse();
        });
        if (empty($token['access_token']) || ! is_string($token['access_token'])) {
            throw new DriveFailure('Google OAuth did not issue an access token.');
        }
        $ttl = (int) ($token['expires_in'] ?? 0) - 60;
        if ($ttl > 0) {
            Cache::put($cacheKey, Crypt::encryptString($token['access_token']), $ttl);
        }

        return $token['access_token'];
    }

    private function authenticate(bool $refresh = false): array
    {
        $key = self::credentials();
        $cacheKey = 'drive-token:'.hash('sha256', $key['client_email']."\0".$key['private_key']);
        try {
            return [$this->accessToken($key, $cacheKey, $refresh), $cacheKey];
        } catch (DriveFailure $error) {
            throw $error;
        } catch (ConnectionException) {
            throw new DriveFailure('Cannot connect to Google OAuth. Check network access and PHP TLS certificates.');
        } catch (\Throwable $error) {
            throw new DriveFailure('Service account authentication failed locally ('.class_basename($error).').');
        }
    }

    public function checkAuthentication(): void
    {
        $this->authenticate(refresh: true);
    }

    private function get(string $id, array $query, ?string $range = null): Response
    {
        [$token, $cacheKey] = $this->authenticate();
        $stage = isset($query['alt']) ? 'Drive download' : 'Drive metadata';
        try {
            $http = Http::withToken($token)
                ->withoutRedirecting()->connectTimeout(5)->timeout(15);
            if (isset($query['alt'])) {
                $http->withOptions(['stream' => true, 'read_timeout' => 60, 'decode_content' => false]);
            }
            if ($range !== null) {
                $http->withHeader('Range', $range);
            }
            $response = $http->get('https://www.googleapis.com/drive/v3/files/'.rawurlencode($id),
                $query + ['supportsAllDrives' => 'true']);
            if ($response->unauthorized()) {
                Cache::forget($cacheKey);
            }
            if (! $response->successful()) {
                throw DriveFailure::fromResponse($stage, $response);
            }

            return $response;
        } catch (DriveFailure $error) {
            throw $error;
        } catch (ConnectionException) {
            throw new DriveFailure("$stage could not connect. Check network access and PHP TLS certificates.");
        } catch (\Exception $error) {
            throw new DriveFailure("$stage failed locally (".class_basename($error).').');
        }
    }

    public function metadata(string $id): ?array
    {
        try {
            return $this->requireMetadata($id);
        } catch (DriveFailure $error) {
            Log::warning($error->getMessage());

            return null;
        }
    }

    public function requireMetadata(string $id): array
    {
        $file = $this->get($id, [
            'fields' => 'name,size,trashed,mimeType,capabilities/canDownload,permissions(type)',
        ])->json();

        if (! is_array($file) || ! isset($file['trashed'], $file['capabilities']['canDownload'])) {
            throw new DriveFailure('Drive metadata is incomplete. Download permission could not be verified.');
        }
        if ($file['trashed']) {
            throw new DriveFailure('The selected Drive file is in the trash.');
        }
        if (array_intersect(['anyone', 'domain'], array_column($file['permissions'] ?? [], 'type'))) {
            throw new DriveFailure('The Drive file has public or domain access. Set General access to Restricted.');
        }
        if ($file['capabilities']['canDownload'] !== true) {
            throw new DriveFailure('Drive metadata returned canDownload=false. Check the download restrictions for Viewers.');
        }
        if ((int) ($file['size'] ?? 0) < 1 || empty($file['name'])
            || str_starts_with($file['mimeType'] ?? '', 'application/vnd.google-apps.')) {
            throw new DriveFailure('Select one nonempty uploaded file in Drive.');
        }

        return $file;
    }

    public function zipSize(string $id): int
    {
        $file = $this->requireMetadata($id);
        if (! str_ends_with(strtolower($file['name']), '.zip')) {
            throw new DriveFailure('Choose an uploaded .zip file in Google Drive.');
        }
        $size = (int) $file['size'];
        $this->checkZipHeader($id, $size);

        return $size;
    }

    public function checkZipHeader(string $id, int $size): void
    {
        $response = $this->get($id, ['alt' => 'media'], 'bytes=0-3');
        try {
            if ($response->status() !== 206 || $response->header('Content-Range') !== "bytes 0-3/$size") {
                throw new DriveFailure('Drive returned an unexpected byte range (HTTP '.$response->status().').');
            }
            $signature = Utils::copyToString($response->toPsrResponse()->getBody(), 4);
            if (! in_array($signature, ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true)) {
                throw new DriveFailure('Drive returned HTTP 206 but the sample does not have a ZIP header.');
            }
        } catch (DriveFailure $error) {
            throw $error;
        } catch (\RuntimeException) {
            throw new DriveFailure('Drive interrupted the sample download.');
        } finally {
            $response->close();
        }
    }

    public function download(string $id, Request $request): StreamedResponse
    {
        $file = $this->metadata($id);
        abort_unless($file, 503, __('File temporarily unavailable'));

        $size = (int) $file['size'];
        $headers = [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'Content-Type' => str_ends_with(strtolower($file['name']), '.zip') ? 'application/zip' : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'X-Accel-Buffering' => 'no',
            'Accept-Ranges' => 'bytes',
            'Content-Length' => $size,
        ];
        $name = preg_replace('~[\x00-\x1f\x7f/\\\\%]+~', '_', $file['name']);
        if ($request->isMethod('HEAD')) {
            return response()->streamDownload(static function () {}, $name, $headers);
        }

        $range = null;
        if ($request->hasHeader('Range') && ! $request->hasHeader('If-Range')) {
            [$start, $end] = $this->byteRange($request->header('Range'), $size);
            $range = "bytes=$start-$end";
            $headers['Content-Range'] = "bytes $start-$end/$size";
            $headers['Content-Length'] = $end - $start + 1;
        }

        try {
            $media = $this->get($id, ['alt' => 'media'], $range);
        } catch (DriveFailure $error) {
            Log::warning($error->getMessage());
            abort(503, __('File temporarily unavailable'));
        }
        if ($media->status() !== ($range ? 206 : 200)
            || ($range && $media->header('Content-Range') !== $headers['Content-Range'])
            || ($media->header('Content-Length') !== '' && (int) $media->header('Content-Length') !== $headers['Content-Length'])) {
            $media->close();
            abort(503, __('File temporarily unavailable'));
        }

        // Open the upstream response before recording a start. Never buffer a game in memory.
        return response()->streamDownload(static function () use ($media) {
            $body = $media->toPsrResponse()->getBody();
            try {
                if (function_exists('set_time_limit')) {
                    set_time_limit(0);
                }
                while (! $body->eof() && ! connection_aborted()) {
                    $chunk = $body->read(1024 * 1024);
                    if ($chunk === '') {
                        break;
                    }
                    echo $chunk;
                }
            } catch (\RuntimeException) {
                // Leave the response short of Content-Length so the browser detects an incomplete file.
                Log::warning('Drive download interrupted.');
            } finally {
                $body->close();
            }
        }, $name, $headers)->setStatusCode($media->status());
    }

    private function byteRange(string $value, int $size): array
    {
        $error = ['Content-Range' => "bytes */$size"];
        abort_unless(preg_match('/^bytes=(\d*)-(\d*)$/D', $value, $parts) && $value !== 'bytes=-', 416, '', $error);
        $start = $parts[1] === '' ? max(0, $size - (int) $parts[2]) : (int) $parts[1];
        $end = $parts[1] === '' || $parts[2] === '' ? $size - 1 : min($size - 1, (int) $parts[2]);
        abort_if($start > $end, 416, '', $error);

        return [$start, $end];
    }
}
