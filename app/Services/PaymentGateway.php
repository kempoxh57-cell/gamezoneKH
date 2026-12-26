<?php

namespace App\Services;

use App\Models\Payment;

interface PaymentGateway
{
    public function provider(): string;

    public function merchant(): string;

    public function generate(Payment $payment): ?string;

    /** Null means the provider has not supplied a trustworthy result yet. */
    public function verify(Payment $payment): ?string;
}
