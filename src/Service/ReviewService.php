<?php

namespace App\Service;

use App\Entity\Product;
use App\Entity\Review;
use App\Entity\User;
use App\Repository\ReviewRepository;
use Doctrine\ORM\EntityManagerInterface;

class ReviewService
{
    public function __construct(
        private readonly ReviewRepository $reviewRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return array{canReview: bool, hasPurchased: bool, alreadyReviewed: bool}
     */
    public function getReviewEligibility(?User $user, Product $product): array
    {
        if ($user === null) {
            return [
                'canReview' => false,
                'hasPurchased' => false,
                'alreadyReviewed' => false,
            ];
        }

        $hasPurchased = $this->reviewRepository->hasUserPurchasedProduct($user, $product);
        $alreadyReviewed = $this->reviewRepository->findOneByUserAndProduct($user, $product) !== null;

        return [
            'canReview' => $hasPurchased && !$alreadyReviewed,
            'hasPurchased' => $hasPurchased,
            'alreadyReviewed' => $alreadyReviewed,
        ];
    }

    /**
     * @param iterable<Product> $products
     * @return array<int, array{average: float, count: int}>
     */
    public function getRatingSummariesForProducts(iterable $products): array
    {
        $ids = [];
        foreach ($products as $product) {
            if ($product->getId() !== null) {
                $ids[] = $product->getId();
            }
        }

        return $this->reviewRepository->getVisibleRatingSummariesForProductIds($ids);
    }

    /**
     * @return array{average: float, count: int}
     */
    public function getProductRatingSummary(Product $product): array
    {
        if ($product->getId() === null) {
            return ['average' => 0.0, 'count' => 0];
        }

        $summaries = $this->reviewRepository->getVisibleRatingSummariesForProductIds([$product->getId()]);

        return $summaries[$product->getId()] ?? ['average' => 0.0, 'count' => 0];
    }

    /**
     * @return list<Review>
     */
    public function getVisibleReviews(Product $product): array
    {
        return $this->reviewRepository->findVisibleByProduct($product);
    }

    public function saveReview(Review $review): void
    {
        $this->entityManager->persist($review);
        $this->entityManager->flush();
    }

    public function setHidden(Review $review, bool $hidden): void
    {
        $review->setIsHidden($hidden);
        $this->entityManager->flush();
    }
}
