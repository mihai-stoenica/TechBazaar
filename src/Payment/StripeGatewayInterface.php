<?php

namespace App\Payment;

use Stripe\Event;

interface StripeGatewayInterface
{
    public function createCheckoutSession(array $params): CheckoutSessionResult;

    public function constructWebhookEvent(string $payload, string $signatureHeader, string $webhookSecret): Event;
}
