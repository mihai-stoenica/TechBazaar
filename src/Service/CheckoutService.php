<?php

namespace App\Service;

use App\Entity\Address;
use App\Entity\DiscountCode;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class CheckoutService
{
    public const DELIVERY_METHODS = [
        'standard' => [
            'label' => 'Standard courier',
            'eta' => '2–3 working days',
            'price' => 20.0,
        ],
        'express' => [
            'label' => 'Express courier',
            'eta' => 'next working day',
            'price' => 35.0,
        ],
        'pickup' => [
            'label' => 'Pickup point',
            'eta' => '3–4 working days',
            'price' => 12.0,
        ],
    ];

    public function __construct(
        private readonly CartService $cartService,
        private readonly DiscountCodeService $discountCodeService,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return array<string, array{label: string, eta: string, price: float}>
     */
    public function getDeliveryMethods(): array
    {
        return self::DELIVERY_METHODS;
    }

    /**
     * @return array{label: string, eta: string, price: float}|null
     */
    public function getDeliveryMethod(?string $key): ?array
    {
        if ($key === null || !isset(self::DELIVERY_METHODS[$key])) {
            return null;
        }

        return self::DELIVERY_METHODS[$key];
    }

    public function createPendingOrder(
        User $user,
        Address $address,
        string $deliveryMethodKey,
        ?DiscountCode $discountCode = null,
    ): Order {
        if ($address->getUser() !== $user) {
            throw new \LogicException('Selected address does not belong to the current user.');
        }

        $deliveryMethod = $this->getDeliveryMethod($deliveryMethodKey);
        if ($deliveryMethod === null) {
            throw new \LogicException('Invalid delivery method selected.');
        }

        $cartItems = $this->cartService->getItems($user);
        if ($cartItems === []) {
            throw new \LogicException('Your shopping cart is empty.');
        }

        $stockWarnings = $this->cartService->getStockWarnings($cartItems);
        if ($stockWarnings !== []) {
            throw new \LogicException($stockWarnings[0]);
        }

        $subtotal = $this->cartService->getSubtotal($cartItems);
        $shippingCost = $deliveryMethod['price'];
        $discountAmount = 0.0;

        if ($discountCode !== null) {
            try {
                $this->discountCodeService->assertUsable($discountCode);
            } catch (\DomainException $e) {
                throw new \LogicException($e->getMessage(), 0, $e);
            }

            $discountAmount = $discountCode->calculateDiscount($subtotal);
        }

        $order = (new Order())
            ->setUser($user)
            ->setAddress($address)
            ->setDeliveryMethod($deliveryMethodKey)
            ->setShippingCost($shippingCost)
            ->setDiscountCode($discountCode)
            ->setDiscountCodeLabel($discountCode?->getCode())
            ->setDiscountAmount($discountAmount)
            ->setTotal(round(max(0.0, $subtotal - $discountAmount) + $shippingCost, 2))
            ->setStatus(Order::STATUS_PENDING);

        foreach ($cartItems as $cartItem) {
            $product = $cartItem->getProduct();
            if ($product === null) {
                continue;
            }

            $orderItem = (new OrderItem())
                ->setProduct($product)
                ->setQuantity($cartItem->getQuantity())
                ->setUnitPrice($product->getPrice() ?? 0.0);

            $order->addItem($orderItem);
        }

        $this->entityManager->persist($order);
        $this->entityManager->flush();

        return $order;
    }
}
