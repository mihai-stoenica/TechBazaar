<?php

namespace App\Payment;

final readonly class CheckoutSessionResult
{
    public function __construct(
        public string $id,
        public string $url,
    ) {
    }
}
