<?php

namespace Tests;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

final class DriveFixture
{
    // Use an isolated test disk and a throwaway signing key. Never contact Google.
    public static function configure(): void
    {
        Http::preventStrayRequests();
        $disk = Storage::disk('local');
        if (! $disk->exists('test-drive.json')) {
            $disk->put('openssl.cnf', "[req]\n");
            $options = ['config' => $disk->path('openssl.cnf'), 'private_key_bits' => 2048];
            openssl_pkey_export(openssl_pkey_new($options), $pem, null, $options);
            $disk->put('test-drive.json', json_encode([
                'type' => 'service_account', 'client_email' => 'test@example.org', 'private_key' => $pem,
            ]));
        }
        config(['services.google_drive.credentials' => $disk->path('test-drive.json')]);
    }
}
