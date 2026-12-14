<?php

namespace App\Payment;

use Stripe\Event;
use Stripe\StripeClient;
use Stripe\Webhook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class StripeGateway implements StripeGatewayInterface
{
    private ?StripeClient $client = null;

    public function __construct(
        #[Autowire('%env(default::STRIPE_SECRET_KEY)%')]
        private readonly ?string $secretKey = null,
    ) {
    }

    public function createCheckoutSession(array $params): CheckoutSessionResult
    {
        if (trim((string) $this->secretKey) === '') {
            throw new \RuntimeException('Stripe secret key is not configured.');
        }

        $session = $this->getClient()->checkout->sessions->create($params);

        if (!is_string($session->url) || $session->url === '') {
            throw new \RuntimeException('Stripe did not return a Checkout redirect URL.');
        }

        return new CheckoutSessionResult(
            id: $session->id,
            url: $session->url,
        );
    }

    public function createCoupon(array $params): string
    {
        if (trim((string) $this->secretKey) === '') {
            throw new \RuntimeException('Stripe secret key is not configured.');
        }

        $coupon = $this->getClient()->coupons->create($params);

        return $coupon->id;
    }

    public function constructWebhookEvent(string $payload, string $signatureHeader, string $webhookSecret): Event
    {
        return Webhook::constructEvent($payload, $signatureHeader, $webhookSecret);
    }

    private function getClient(): StripeClient
    {
        return $this->client ??= new StripeClient((string) $this->secretKey);
    }
}
