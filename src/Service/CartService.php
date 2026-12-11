<?php

namespace App\Service;

use App\Entity\CartItem;
use App\Entity\Product;
use App\Entity\User;
use App\Repository\CartItemRepository;
use Doctrine\ORM\EntityManagerInterface;

class CartService
{
    public function __construct(
        private readonly CartItemRepository $cartItemRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return CartItem[]
     */
    public function getItems(User $user): array
    {
        return $this->cartItemRepository->findByUser($user);
    }

    /**
     * @param CartItem[] $items
     */
    public function getSubtotal(array $items): float
    {
        $subtotal = 0.0;

        foreach ($items as $item) {
            $subtotal += $item->getLineTotal();
        }

        return $subtotal;
    }

    public function getItemCount(User $user): int
    {
        return $this->cartItemRepository->getTotalQuantityForUser($user);
    }

    /**
     * Returns stock warning messages for any cart items whose quantity exceeds current stock.
     *
     * @param CartItem[] $items
     * @return string[]
     */
    public function getStockWarnings(array $items): array
    {
        $warnings = [];

        foreach ($items as $item) {
            $product = $item->getProduct();
            if ($product === null) {
                continue;
            }

            $stock = $product->getStock() ?? 0;
            if ($item->getQuantity() > $stock) {
                $warnings[] = $this->formatStockWarning($product, $stock);
            }
        }

        return $warnings;
    }

    /**
     * Adds a product to the user's cart. Returns a warning string if stock is insufficient, or null on success.
     */
    public function addItem(User $user, Product $product, int $quantity = 1): ?string
    {
        $quantity = max(1, $quantity);
        $stock = $product->getStock() ?? 0;

        $existing = $this->cartItemRepository->findOneByUserAndProduct($user, $product);
        $desiredQuantity = ($existing ? $existing->getQuantity() : 0) + $quantity;

        if ($stock <= 0 || $desiredQuantity > $stock) {
            return $this->formatStockWarning($product, $stock);
        }

        if ($existing !== null) {
            $existing->setQuantity($desiredQuantity);
        } else {
            $cartItem = (new CartItem())
                ->setUser($user)
                ->setProduct($product)
                ->setQuantity($desiredQuantity);
            $this->entityManager->persist($cartItem);
        }

        $this->entityManager->flush();

        return null;
    }

    /**
     * Updates the quantity of an existing cart item (removes it if <= 0).
     * Returns a warning string if stock is insufficient, or null on success.
     */
    public function updateQuantity(CartItem $item, int $quantity): ?string
    {
        if ($quantity <= 0) {
            $this->removeItem($item);

            return null;
        }

        $product = $item->getProduct();
        $stock = $product?->getStock() ?? 0;

        if ($product !== null && $quantity > $stock) {
            return $this->formatStockWarning($product, $stock);
        }

        $item->setQuantity($quantity);
        $this->entityManager->flush();

        return null;
    }

    public function removeItem(CartItem $item): void
    {
        $this->entityManager->remove($item);
        $this->entityManager->flush();
    }

    public function clearCart(User $user): void
    {
        $this->cartItemRepository->deleteByUser($user);
    }

    private function formatStockWarning(Product $product, int $stock): string
    {
        if ($stock <= 0) {
            return sprintf('"%s" is out of stock.', $product->getName());
        }

        if ($stock === 1) {
            return sprintf('Only 1 unit of "%s" is in stock.', $product->getName());
        }

        return sprintf('Only %d units of "%s" are in stock.', $stock, $product->getName());
    }
}
