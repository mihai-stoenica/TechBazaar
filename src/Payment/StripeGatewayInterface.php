<?php

namespace App\Payment;

use Stripe\Event;

interface StripeGatewayInterface
{
    public function createCheckoutSession(array $params): CheckoutSessionResult;

    public function createCoupon(array $params): string;

    public function constructWebhookEvent(string $payload, string $signatureHeader, string $webhookSecret): Event;
}
