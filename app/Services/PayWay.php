<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class PayWay implements PaymentGateway
{
    private const BASE = 'https://checkout.payway.com.kh/api/payment-gateway/v1/payments/';

    public function provider(): string
    {
        return 'payway';
    }

    public function merchant(): string
    {
        return config('payments.mode') === 'live' && filled(config('payments.key'))
            ? trim((string) config('payments.merchant')) : '';
    }

    private function request(Payment $payment, string $endpoint, array $fields = []): ?array
    {
        if ($this->merchant() === '' || $payment->merchant_id !== $this->merchant()
            || $payment->provider !== $this->provider() || ! $payment->transaction_id || $payment->currency !== 'USD') {
            return null;
        }

        // PayWay signs the ordered values, omitting all unused optional fields.
        $body = [
            'req_time' => now('UTC')->format('YmdHis'),
            'merchant_id' => $this->merchant(),
            'tran_id' => $payment->transaction_id,
        ] + $fields;
        $body['hash'] = base64_encode(hash_hmac('sha512', implode('', $body), config('payments.key'), true));
        try {
            $response = Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(3)->timeout(8)
                ->post(self::BASE.$endpoint, $body);
        } catch (ConnectionException) {
            Log::warning('PayWay connection unavailable', ['payment' => $payment->id, 'endpoint' => $endpoint]);

            return null;
        }
        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            return null;
        }
        // Check Transaction is merchant-scoped. Reject conflicting echoes on any response.
        foreach (['merchant_id', 'data.merchant_id', 'status.merchant_id'] as $field) {
            if (data_get($json, $field, $payment->merchant_id) !== $payment->merchant_id) {
                return null;
            }
        }
        foreach (['tran_id', 'transaction_id', 'status.tran_id', 'status.transaction_id', 'data.transaction_id', 'data.tran_id'] as $field) {
            if (data_get($json, $field, $payment->transaction_id) !== $payment->transaction_id) {
                return null;
            }
        }
        foreach (['currency', 'data.currency', 'data.original_currency', 'data.payment_currency'] as $field) {
            if (data_get($json, $field, $payment->currency) !== $payment->currency) {
                return null;
            }
        }

        return $json;
    }

    private function cents(mixed $amount): ?int
    {
        if ((! is_numeric($amount)) || ! preg_match('/^(\d{1,10})(?:\.(\d{1,2})0*)?$/D', (string) $amount, $matches)) {
            return null;
        }

        return (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
    }

    public function generate(Payment $payment): ?string
    {
        $result = $this->request($payment, 'generate-qr', [
            'amount' => number_format($payment->amount / 100, 2, '.', ''),
            'purchase_type' => 'purchase',
            'payment_option' => 'abapay_khqr',
            'currency' => 'USD',
            'lifetime' => 30,
            'qr_image_template' => config('payments.template'),
        ]);
        $payload = $result['qrString'] ?? null;
        if (! in_array(data_get($result, 'status.code'), ['0', '00', 0], true)
            || ($result['currency'] ?? null) !== 'USD' || $this->cents($result['amount'] ?? null) !== $payment->amount
            || ! is_string($payload) || ! str_starts_with($payload, '000201') || strlen($payload) > 1200) {
            return null;
        }

        return $payload;
    }

    public function verify(Payment $payment): ?string
    {
        $result = $this->request($payment, 'check-transaction-2');
        if (data_get($result, 'status.code') !== '00' || data_get($result, 'status.tran_id') !== $payment->transaction_id) {
            return null;
        }
        $data = $result['data'] ?? null;
        if (! is_array($data)) {
            return null;
        }
        $state = $data['payment_status'] ?? null;
        $code = $data['payment_status_code'] ?? null;
        if ($state === 'PENDING' && in_array($code, [2, '2'], true)) {
            return 'pending';
        }
        if (in_array([$state, $code], [['DECLINED', 3], ['CANCELLED', 7], ['DECLINED', '3'], ['CANCELLED', '7']], true)) {
            return 'failed';
        }
        if ($state !== 'APPROVED' || ! in_array($code, [0, '0'], true)
            || ($data['payment_currency'] ?? null) !== $payment->currency
            || ($data['original_currency'] ?? 'USD') !== $payment->currency
            || $this->cents($data['refund_amount'] ?? null) !== 0) {
            return null;
        }
        foreach (['original_amount', 'total_amount', 'payment_amount'] as $field) {
            if ($this->cents($data[$field] ?? null) !== $payment->amount) {
                return null;
            }
        }

        return 'paid';
    }
}
