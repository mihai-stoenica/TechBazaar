<?php

namespace App\Service;

use App\Entity\Order;
use App\Entity\Product;
use App\Exception\InsufficientStockException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class StockService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function decrementForOrder(Order $order): void
    {
        $this->runInTransaction(function () use ($order): void {
            if ($order->isStockDeducted()) {
                return;
            }

            $quantitiesByProductId = $this->aggregateQuantitiesByProductId($order);
            $lockedProducts = [];

            foreach ($quantitiesByProductId as $productId => $quantity) {
                $product = $this->entityManager->find(Product::class, $productId, LockMode::PESSIMISTIC_WRITE);
                if ($product === null) {
                    throw new InsufficientStockException(sprintf('Product #%d no longer exists.', $productId));
                }

                $availableStock = $product->getStock() ?? 0;
                if ($availableStock < $quantity) {
                    throw new InsufficientStockException(sprintf(
                        'Insufficient stock for "%s": requested %d, available %d.',
                        $product->getName() ?? ('#' . $productId),
                        $quantity,
                        $availableStock,
                    ));
                }

                $lockedProducts[$productId] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'available' => $availableStock,
                ];
            }

            foreach ($lockedProducts as $entry) {
                $entry['product']->setStock($entry['available'] - $entry['quantity']);
            }

            $order->setStockDeducted(true);
        });
    }

    public function restoreForOrder(Order $order): void
    {
        $this->runInTransaction(function () use ($order): void {
            if (!$order->isStockDeducted()) {
                return;
            }

            $quantitiesByProductId = $this->aggregateQuantitiesByProductId($order);

            foreach ($quantitiesByProductId as $productId => $quantity) {
                $product = $this->entityManager->find(Product::class, $productId, LockMode::PESSIMISTIC_WRITE);
                if ($product === null) {
                    continue;
                }

                $currentStock = $product->getStock() ?? 0;
                $product->setStock($currentStock + $quantity);
            }

            $order->setStockDeducted(false);
        });
    }

    public function checkAvailabilityForOrder(Order $order): array
    {
        $warnings = [];
        $quantitiesByProductId = $this->aggregateQuantitiesByProductId($order);

        foreach ($quantitiesByProductId as $productId => $quantity) {
            $product = $this->entityManager->find(Product::class, $productId);
            if ($product === null) {
                $warnings[] = sprintf('Product #%d is no longer available.', $productId);
                continue;
            }

            $availableStock = $product->getStock() ?? 0;
            if ($availableStock < $quantity) {
                if ($availableStock <= 0) {
                    $warnings[] = sprintf('"%s" is out of stock.', $product->getName());
                } elseif ($availableStock === 1) {
                    $warnings[] = sprintf('Only 1 unit of "%s" is in stock.', $product->getName());
                } else {
                    $warnings[] = sprintf('Only %d units of "%s" are in stock.', $availableStock, $product->getName());
                }
            }
        }

        return $warnings;
    }


    private function aggregateQuantitiesByProductId(Order $order): array
    {
        $quantitiesByProductId = [];

        foreach ($order->getItems() as $item) {
            $productId = $item->getProduct()?->getId();
            if ($productId === null) {
                continue;
            }

            $quantitiesByProductId[$productId] = ($quantitiesByProductId[$productId] ?? 0) + $item->getQuantity();
        }

        ksort($quantitiesByProductId);

        return $quantitiesByProductId;
    }

    private function runInTransaction(callable $callback): void
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $callback();

            return;
        }

        $this->entityManager->wrapInTransaction($callback);
    }
}
