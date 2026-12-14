<?php

namespace App\Service;

use App\Entity\Order;
use App\Exception\InsufficientStockException;
use App\Payment\CheckoutSessionResult;
use App\Payment\StripeGatewayInterface;
use App\Repository\OrderRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Stripe\Event;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class PaymentService
{
    public const CURRENCY = 'ron';

    public function __construct(
        private readonly StripeGatewayInterface $stripeGateway,
        private readonly CheckoutService $checkoutService,
        private readonly StockService $stockService,
        private readonly CartService $cartService,
        private readonly DiscountCodeService $discountCodeService,
        private readonly OrderRepository $orderRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(default::STRIPE_WEBHOOK_SECRET)%')]
        private readonly ?string $webhookSecret = null,
    ) {
    }

    public function createCheckoutSession(Order $order, string $successUrl, string $cancelUrl): CheckoutSessionResult
    {
        if ($order->getId() === null) {
            throw new \LogicException('Order must be persisted before creating a payment session.');
        }

        if ($order->getStatus() !== Order::STATUS_PENDING) {
            throw new \LogicException('Only pending orders can be paid.');
        }

        $lineItems = [];
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            $lineItems[] = [
                'quantity' => $item->getQuantity(),
                'price_data' => [
                    'currency' => self::CURRENCY,
                    'unit_amount' => (int) round($item->getUnitPrice() * 100),
                    'product_data' => [
                        'name' => $product?->getName() ?? 'Product',
                    ],
                ],
            ];
        }

        if ($lineItems === []) {
            throw new \LogicException('Cannot create a payment session for an empty order.');
        }

        $deliveryMethod = $this->checkoutService->getDeliveryMethod($order->getDeliveryMethod());
        $shippingLabel = $deliveryMethod['label'] ?? 'Delivery';

        $params = [
            'mode' => 'payment',
            'line_items' => $lineItems,
            'shipping_options' => [
                [
                    'shipping_rate_data' => [
                        'type' => 'fixed_amount',
                        'fixed_amount' => [
                            'amount' => (int) round($order->getShippingCost() * 100),
                            'currency' => self::CURRENCY,
                        ],
                        'display_name' => $shippingLabel,
                    ],
                ],
            ],
            'client_reference_id' => (string) $order->getId(),
            'metadata' => [
                'order_id' => (string) $order->getId(),
                'order_reference' => $order->getReference(),
            ],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ];

        $discountAmountInBani = (int) round($order->getDiscountAmount() * 100);
        if ($discountAmountInBani > 0) {
            $couponId = $this->stripeGateway->createCoupon([
                'amount_off' => $discountAmountInBani,
                'currency' => self::CURRENCY,
                'duration' => 'once',
                'name' => $order->getDiscountCodeLabel() ?? 'Discount',
            ]);
            $params['discounts'] = [['coupon' => $couponId]];
        }

        $customerEmail = $order->getUser()?->getEmail();
        if (is_string($customerEmail) && $customerEmail !== '') {
            $params['customer_email'] = $customerEmail;
        }

        $session = $this->stripeGateway->createCheckoutSession($params);

        $order->setStripeSessionId($session->id);
        $this->entityManager->flush();

        return $session;
    }

    public function verifyWebhookEvent(string $payload, string $signatureHeader): Event
    {
        if (trim((string) $this->webhookSecret) === '') {
            throw new \UnexpectedValueException('Stripe webhook secret is not configured.');
        }

        if (trim($signatureHeader) === '') {
            throw new \UnexpectedValueException('Missing Stripe-Signature header.');
        }

        return $this->stripeGateway->constructWebhookEvent($payload, $signatureHeader, (string) $this->webhookSecret);
    }

    public function handleCheckoutSessionCompleted(string $stripeSessionId): ?Order
    {
        $existingOrder = $this->orderRepository->findOneByStripeSessionId($stripeSessionId);
        if ($existingOrder === null || $existingOrder->getId() === null) {
            $this->logger->warning('Stripe webhook received for unknown checkout session.', [
                'stripe_session_id' => $stripeSessionId,
            ]);

            return null;
        }

        $orderId = $existingOrder->getId();

        return $this->entityManager->wrapInTransaction(function () use ($orderId, $stripeSessionId): ?Order {
            $order = $this->entityManager->find(Order::class, $orderId, LockMode::PESSIMISTIC_WRITE);
            if ($order === null) {
                return null;
            }

            if ($order->getStatus() === Order::STATUS_PAID) {
                return $order;
            }

            if ($order->getStatus() !== Order::STATUS_PENDING) {
                $this->logger->info('Ignoring checkout.session.completed for non-pending order.', [
                    'order_id' => $order->getId(),
                    'status' => $order->getStatus(),
                ]);

                return $order;
            }

            try {
                $this->stockService->decrementForOrder($order);
            } catch (InsufficientStockException $e) {
                $this->logger->error('Insufficient stock while confirming paid order; cancelling order.', [
                    'order_id' => $order->getId(),
                    'stripe_session_id' => $stripeSessionId,
                    'error' => $e->getMessage(),
                ]);

                $order->setStatus(Order::STATUS_CANCELLED);

                return $order;
            }

            $order->setStatus(Order::STATUS_PAID);
            $this->discountCodeService->incrementUsageForOrder($order);

            $user = $order->getUser();
            if ($user !== null) {
                $this->cartService->clearCart($user);
            }

            return $order;
        });
    }

    public function handleCheckoutSessionExpired(string $stripeSessionId): ?Order
    {
        $existingOrder = $this->orderRepository->findOneByStripeSessionId($stripeSessionId);
        if ($existingOrder === null || $existingOrder->getId() === null) {
            return null;
        }

        $orderId = $existingOrder->getId();

        return $this->entityManager->wrapInTransaction(function () use ($orderId): ?Order {
            $order = $this->entityManager->find(Order::class, $orderId, LockMode::PESSIMISTIC_WRITE);
            if ($order === null) {
                return null;
            }

            if ($order->getStatus() === Order::STATUS_PENDING) {
                $order->setStatus(Order::STATUS_CANCELLED);
            }

            return $order;
        });
    }
}
