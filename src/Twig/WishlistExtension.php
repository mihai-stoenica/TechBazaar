<?php

namespace App\Twig;

use App\Entity\Product;
use App\Entity\User;
use App\Service\WishlistService;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class WishlistExtension extends AbstractExtension
{
    /** @var array<int, array<int, true>> */
    private array $productIdsByUser = [];

    public function __construct(
        private readonly Security $security,
        private readonly WishlistService $wishlistService,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('wishlist_count', $this->getWishlistCount(...)),
            new TwigFunction('in_wishlist', $this->isInWishlist(...)),
        ];
    }

    public function getWishlistCount(): int
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return 0;
        }

        return $this->wishlistService->getItemCount($user);
    }

    public function isInWishlist(Product $product): bool
    {
        $user = $this->security->getUser();
        $productId = $product->getId();
        if (!$user instanceof User || $productId === null) {
            return false;
        }

        $userId = $user->getId();
        if ($userId === null) {
            return false;
        }

        if (!isset($this->productIdsByUser[$userId])) {
            $ids = $this->wishlistService->getWishlistedProductIds($user);
            $this->productIdsByUser[$userId] = array_fill_keys($ids, true);
        }

        return isset($this->productIdsByUser[$userId][$productId]);
    }
}
