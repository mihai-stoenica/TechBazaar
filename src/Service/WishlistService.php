<?php

namespace App\Service;

use App\Entity\Product;
use App\Entity\User;
use App\Entity\WishlistItem;
use App\Repository\WishlistItemRepository;
use Doctrine\ORM\EntityManagerInterface;

class WishlistService
{
    public function __construct(
        private readonly WishlistItemRepository $wishlistItemRepository,
        private readonly CartService $cartService,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return WishlistItem[]
     */
    public function getItems(User $user): array
    {
        return $this->wishlistItemRepository->findByUser($user);
    }

    public function getItemCount(User $user): int
    {
        return $this->wishlistItemRepository->countByUser($user);
    }

    /**
     * @return int[]
     */
    public function getWishlistedProductIds(User $user): array
    {
        return $this->wishlistItemRepository->findProductIdsByUser($user);
    }

    public function toggle(User $user, Product $product): bool
    {
        $existing = $this->wishlistItemRepository->findOneByUserAndProduct($user, $product);

        if ($existing !== null) {
            $this->entityManager->remove($existing);
            $this->entityManager->flush();

            return false;
        }

        $item = (new WishlistItem())
            ->setUser($user)
            ->setProduct($product);

        $this->entityManager->persist($item);
        $this->entityManager->flush();

        return true;
    }

    public function removeItem(WishlistItem $item): void
    {
        $this->entityManager->remove($item);
        $this->entityManager->flush();
    }

    public function moveToCart(WishlistItem $item): ?string
    {
        $user = $item->getUser();
        $product = $item->getProduct();

        if ($user === null || $product === null) {
            return 'Unable to move this item to your cart.';
        }

        $warning = $this->cartService->addItem($user, $product, 1);
        if ($warning !== null) {
            return $warning;
        }

        $this->entityManager->remove($item);
        $this->entityManager->flush();

        return null;
    }
}
