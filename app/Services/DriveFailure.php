<?php

namespace App\Services;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Response;
use RuntimeException;

// Only diagnostic codes and local messages may reach administrators or logs.
final class DriveFailure extends RuntimeException
{
    public static function fromResponse(string $stage, Response $response): self
    {
        $status = $response->status();
        try {
            $body = Utils::copyToString($response->toPsrResponse()->getBody(), 16384);
            $error = json_decode($body, true)['error'] ?? null;
        } finally {
            $response->close();
        }

        // OAuth returns a string. Drive v3 normally supplies errors[].reason.
        $reason = is_string($error) ? $error : ($error['errors'][0]['reason']
            ?? $error['details'][0]['reason'] ?? $error['status'] ?? null);
        if (! is_string($reason) || ! preg_match('/^[a-zA-Z][a-zA-Z_]{0,63}$/D', $reason)) {
            $reason = 'unknown';
        }

        return new self("$stage failed (HTTP $status, $reason).", $status);
    }
}
