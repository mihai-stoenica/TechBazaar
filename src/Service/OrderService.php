<?php

namespace App\Service;

use App\Entity\Order;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class OrderService
{
    private const ALLOWED_TRANSITIONS = [
        Order::STATUS_PENDING => [Order::STATUS_PAID, Order::STATUS_CANCELLED],
        Order::STATUS_PAID => [Order::STATUS_SHIPPED, Order::STATUS_CANCELLED],
        Order::STATUS_SHIPPED => [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED],
        Order::STATUS_DELIVERED => [],
        Order::STATUS_CANCELLED => [],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly StockService $stockService,
    ) {
    }

    public function cancelOrder(Order $order, ?array $allowedStatuses = null): bool
    {
        $orderId = $order->getId();
        if ($orderId === null) {
            throw new \LogicException('Order must be persisted before it can be cancelled.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($orderId, $allowedStatuses): bool {
            $lockedOrder = $this->entityManager->find(Order::class, $orderId, LockMode::PESSIMISTIC_WRITE);
            if ($lockedOrder === null) {
                return false;
            }

            $currentStatus = $lockedOrder->getStatus();
            if ($currentStatus === Order::STATUS_CANCELLED) {
                return false;
            }

            if ($allowedStatuses !== null && !in_array($currentStatus, $allowedStatuses, true)) {
                throw new \LogicException(sprintf('Order in status "%s" cannot be cancelled.', $currentStatus));
            }

            if (!in_array(Order::STATUS_CANCELLED, self::ALLOWED_TRANSITIONS[$currentStatus] ?? [], true)) {
                throw new \LogicException(sprintf('Order in status "%s" cannot be cancelled.', $currentStatus));
            }

            $this->stockService->restoreForOrder($lockedOrder);
            $lockedOrder->setStatus(Order::STATUS_CANCELLED);

            return true;
        });
    }

    public function updateStatus(Order $order, string $newStatus): void
    {
        if (!in_array($newStatus, Order::STATUSES, true)) {
            throw new \InvalidArgumentException(sprintf('Invalid order status "%s".', $newStatus));
        }

        $orderId = $order->getId();
        if ($orderId === null) {
            throw new \LogicException('Order must be persisted before updating its status.');
        }

        $this->entityManager->wrapInTransaction(function () use ($orderId, $newStatus): void {
            $lockedOrder = $this->entityManager->find(Order::class, $orderId, LockMode::PESSIMISTIC_WRITE);
            if ($lockedOrder === null) {
                throw new \LogicException('Order not found.');
            }

            $currentStatus = $lockedOrder->getStatus();
            if ($currentStatus === $newStatus) {
                return;
            }

            $allowed = self::ALLOWED_TRANSITIONS[$currentStatus] ?? [];
            if (!in_array($newStatus, $allowed, true)) {
                throw new \LogicException(sprintf(
                    'Cannot transition order from "%s" to "%s".',
                    $currentStatus,
                    $newStatus,
                ));
            }

            if ($newStatus === Order::STATUS_PAID) {
                $this->stockService->decrementForOrder($lockedOrder);
            } elseif ($newStatus === Order::STATUS_CANCELLED) {
                $this->stockService->restoreForOrder($lockedOrder);
            }

            $lockedOrder->setStatus($newStatus);
        });
    }

    public function getAllowedTransitions(Order $order): array
    {
        return self::ALLOWED_TRANSITIONS[$order->getStatus()] ?? [];
    }
}
