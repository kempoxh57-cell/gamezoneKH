<?php

// Local PHP test server for the Drive checkout and free claim browser tests.
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\DriveFixture;

if (PHP_SAPI !== 'cli-server' || $_SERVER['REMOTE_ADDR'] !== '127.0.0.1') {
    exit;
}
if (is_file(__DIR__.'/../../public'.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->booted(function () {
    if (! app()->environment('local') || config('payments.mode') !== 'test'
        || config('database.default') !== 'sqlite' || ! str_ends_with(config('database.connections.sqlite.database'), 'drive-qa.sqlite')
        || ! env('PRIVATE_STORAGE_ROOT')) {
        throw new RuntimeException('Use a disposable local drive-qa.sqlite database, private QA storage and test payments.');
    }
    DriveFixture::configure();
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token', 'expires_in' => 3600]),
        'https://www.googleapis.com/drive/v3/files/QA_drive-file?*' => fn ($request) => match (true) {
            isset($request['fields']) => Http::response(['name' => 'qa-file.zip', 'size' => '22', 'trashed' => false, 'capabilities' => ['canDownload' => true]]),
            $request->hasHeader('Range', 'bytes=0-3') => Http::response("PK\x05\x06", 206, ['Content-Range' => 'bytes 0-3/22']),
            default => Http::response("PK\x05\x06".str_repeat("\0", 18)),
        },
    ]);
});
$app->handleRequest(Request::capture());
