<?php

namespace App\Services;

use App\Models\Payment;

final class DemoKhqr implements PaymentGateway
{
    public static function enabled(): bool
    {
        return config('payments.mode') === 'test' && (app()->environment('local')
            || (app()->runningInConsole() && app()->runningUnitTests()));
    }

    public function provider(): string
    {
        return 'test';
    }

    public function merchant(): string
    {
        return 'local-demo';
    }

    public function generate(Payment $payment): ?string
    {
        return self::enabled() ? "GameZone KH DEMO ONLY | {$payment->transaction_id} | ".usd($payment->amount).' USD | No funds transferred' : null;
    }

    public function verify(Payment $payment): ?string
    {
        return 'pending';
    }
}
