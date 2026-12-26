<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class BakongKhqr implements PaymentGateway
{
    public function provider(): string
    {
        return 'bakong';
    }

    public function merchant(): string
    {
        if (config('payments.mode') !== 'live') {
            return '';
        }

        return ltrim(trim((string) config('payments.bakong.account_id')), '@');
    }

    public function generate(Payment $payment): ?string
    {
        $merchant = $this->merchant();
        if ($merchant === '' || $payment->merchant_id !== $merchant
            || $payment->provider !== $this->provider() || $payment->currency !== 'USD' || $payment->amount <= 0) {
            return null;
        }

        $gateway = rtrim((string) config('payments.bakong.gateway_url', 'https://lorndavid.online'), '/');
        $merchantName = substr(trim((string) config('payments.bakong.merchant_name', 'GameZone KH')) ?: 'GameZone KH', 0, 25);
        $merchantCity = substr(trim((string) config('payments.bakong.merchant_city', 'Phnom Penh')) ?: 'Phnom Penh', 0, 15);
        $storeLabel = substr(trim((string) config('payments.bakong.store_label', 'GameZone KH')) ?: 'GameZone KH', 0, 25);
        $amountFloat = round($payment->amount / 100, 2);

        $qrString = null;
        $md5 = null;
        $deeplink = null;

        try {
            $response = Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(5)->timeout(12)
                ->post($gateway.'/api/v1/khqr/generate', [
                    'accountId' => $merchant,
                    'merchantName' => $merchantName,
                    'merchantCity' => $merchantCity,
                    'amount' => $amountFloat,
                    'currency' => 'USD',
                    'billNumber' => $payment->transaction_id,
                    'storeLabel' => $storeLabel,
                ]);

            $json = $response->json();
            if ($response->successful() && is_array($json) && ($json['status'] ?? null) === 'success') {
                $candidateQr = $json['qrString'] ?? null;
                $candidateMd5 = strtolower((string) ($json['md5'] ?? ''));
                $returnedAccount = ltrim(trim((string) ($json['accountId'] ?? $merchant)), '@');
                if (is_string($candidateQr) && str_starts_with($candidateQr, '000201') && strlen($candidateQr) <= 1200
                    && preg_match('/^[a-f0-9]{32}$/', $candidateMd5)
                    && strcasecmp($returnedAccount, $merchant) === 0
                    && ($json['currency'] ?? 'USD') === 'USD'
                    && $this->cents($json['amount'] ?? null) === $payment->amount) {
                    $qrString = $candidateQr;
                    $md5 = $candidateMd5;
                    $candidateLink = $json['deeplink'] ?? $json['bakongScheme'] ?? null;
                    if (is_string($candidateLink) && preg_match('~^(?:https://|bakong://)~i', $candidateLink)) {
                        $deeplink = $candidateLink;
                    }
                }
            } elseif ($response->status() === 500 && is_array($json) && ($json['error'] ?? null) === 'TypeError') {
                // lorndavid.online's generate endpoint currently throws TypeError for non-@bkrt bank codes (e.g. @aclb).
                // Fall back to deterministic NBC EMVCo KHQR generation while still verifying settlement via /api/v1/check/{md5}.
                $qrString = self::buildEmvcoPayload(
                    $merchant,
                    $merchantName,
                    $merchantCity,
                    $payment->amount,
                    (string) $payment->transaction_id,
                    $storeLabel,
                    now()->getTimestampMs(),
                    ($payment->order?->expires_at ?? now()->addMinutes(30))->getTimestampMs(),
                );
                $md5 = md5($qrString);
                $deeplink = 'bakong://qr?data='.rawurlencode($qrString);
            }
        } catch (ConnectionException) {
            Log::warning('Bakong KHQR gateway unreachable during generate', ['payment' => $payment->id]);

            return null;
        }

        if (! $qrString || ! $md5) {
            return null;
        }

        $payment->forceFill([
            'khqr_md5' => $md5,
            'deeplink' => $deeplink,
        ])->save();

        return $qrString;
    }

    public function verify(Payment $payment): ?string
    {
        $merchant = $this->merchant();
        $md5 = strtolower((string) ($payment->khqr_md5 ?: ($payment->qr_payload ? md5($payment->qr_payload) : '')));
        if ($merchant === '' || $payment->merchant_id !== $merchant
            || $payment->provider !== $this->provider() || $payment->currency !== 'USD'
            || ! preg_match('/^[a-f0-9]{32}$/', $md5)) {
            return null;
        }

        $gateway = rtrim((string) config('payments.bakong.gateway_url', 'https://lorndavid.online'), '/');

        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(10)
                ->get($gateway.'/api/v1/check/'.$md5);
        } catch (ConnectionException) {
            Log::warning('Bakong KHQR gateway unavailable during check', ['payment' => $payment->id]);

            return null;
        }

        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            return null;
        }

        $code = $json['responseCode'] ?? null;
        if ($code === 1 || $code === '1') {
            return 'pending';
        }
        if ($code !== 0 && $code !== '0') {
            return null;
        }

        $data = $json['data'] ?? null;
        if (! is_array($data)) {
            return null;
        }

        foreach ([$json['md5'] ?? null, $data['md5'] ?? null] as $echoedMd5) {
            if ($echoedMd5 !== null && strtolower((string) $echoedMd5) !== $md5) {
                return null;
            }
        }

        if (isset($data['toAccountId']) && strcasecmp(ltrim(trim((string) $data['toAccountId']), '@'), $merchant) !== 0) {
            return null;
        }

        if (isset($data['currency']) && strtoupper((string) $data['currency']) !== 'USD') {
            return null;
        }

        if ($this->cents($data['amount'] ?? null) !== $payment->amount) {
            return null;
        }

        if (! empty($data['fromAccountId']) && is_string($data['fromAccountId'])) {
            $payment->forceFill(['payer_account' => substr(trim($data['fromAccountId']), 0, 128)])->save();
        }

        return 'paid';
    }

    /**
     * Build an NBC EMVCo-compliant Individual KHQR string with CRC16-CCITT checksum.
     */
    public static function buildEmvcoPayload(
        string $accountId,
        string $merchantName,
        string $merchantCity,
        int $amountCents,
        string $billNumber,
        ?string $storeLabel = null,
        ?int $createdMs = null,
        ?int $expiresMs = null,
    ): string {
        $created = (string) ($createdMs ?? now()->getTimestampMs());
        $expires = (string) ($expiresMs ?? now()->addMinutes(30)->getTimestampMs());
        $amount = number_format($amountCents / 100, 2, '.', '');

        $additionalData = self::tlv('01', substr($billNumber, 0, 25));
        if ($storeLabel) {
            $additionalData .= self::tlv('03', substr($storeLabel, 0, 25));
        }

        $body = self::tlv('00', '01')
            .self::tlv('01', '12')
            .self::tlv('29', self::tlv('00', $accountId))
            .self::tlv('52', '5999')
            .self::tlv('53', '840')
            .self::tlv('54', $amount)
            .self::tlv('58', 'KH')
            .self::tlv('59', substr($merchantName, 0, 25))
            .self::tlv('60', substr($merchantCity, 0, 15))
            .self::tlv('62', $additionalData)
            .self::tlv('99', self::tlv('00', $created).self::tlv('01', $expires))
            .'6304';

        return $body.self::crc16($body);
    }

    private static function tlv(string $tag, string $value): string
    {
        return $tag.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }

    private static function crc16(string $input): string
    {
        $crc = 0xFFFF;
        $len = strlen($input);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($input[$i]) << 8);
            for ($j = 0; $j < 8; $j++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    private function cents(mixed $amount): ?int
    {
        if ((! is_numeric($amount)) || ! preg_match('/^(\d{1,10})(?:\.(\d{1,2})0*)?$/D', (string) $amount, $matches)) {
            return null;
        }

        return (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
    }
}
