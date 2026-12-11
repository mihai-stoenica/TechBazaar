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
        $quantitiesByProductId = [];

        foreach ($order->getItems() as $item) {
            $productId = $item->getProduct()?->getId();
            if ($productId === null) {
                continue;
            }

            $quantitiesByProductId[$productId] = ($quantitiesByProductId[$productId] ?? 0) + $item->getQuantity();
        }

        ksort($quantitiesByProductId);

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
    }
}
