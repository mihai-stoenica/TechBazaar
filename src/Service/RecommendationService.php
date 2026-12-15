<?php

namespace App\Service;

use App\Entity\Product;
use App\Repository\OrderItemRepository;
use App\Repository\ProductRepository;

class RecommendationService
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly OrderItemRepository $orderItemRepository,
    ) {
    }

    /**
     * @return list<array{product: Product, ordersTogether: int, unitsTogether: int}>
     */
    public function getFrequentlyBoughtTogether(Product $product, int $limit = 4): array
    {
        $stats = $this->orderItemRepository->findCoPurchasedProductStats($product, $limit);
        if ($stats === []) {
            return [];
        }

        $ids = array_column($stats, 'productId');
        $productsById = $this->productRepository->findIndexedByIds($ids);

        $results = [];
        foreach ($stats as $row) {
            $coProduct = $productsById[$row['productId']] ?? null;
            if ($coProduct === null) {
                continue;
            }

            $results[] = [
                'product' => $coProduct,
                'ordersTogether' => $row['ordersTogether'],
                'unitsTogether' => $row['unitsTogether'],
            ];
        }

        return $results;
    }

    /**
     * @return list<array{product: Product, score: float, matchingSpecs: int, sameCategory: bool, reason: string}>
     */
    public function getSimilarProducts(Product $product, int $limit = 4): array
    {
        $candidates = $this->productRepository->findCandidatesExcluding($product);
        if ($candidates === []) {
            return [];
        }

        $targetCategoryId = $product->getCategory()?->getId();
        $targetPrice = max(1.0, (float) $product->getPrice());
        $targetSpecs = $this->normalizeSpecs($product->getSpecs());

        $scored = [];
        foreach ($candidates as $candidate) {
            $sameCategory = $targetCategoryId !== null
                && $candidate->getCategory()?->getId() === $targetCategoryId;

            $candidateSpecs = $this->normalizeSpecs($candidate->getSpecs());
            $matchingSpecs = 0;
            $sharedKeys = 0;

            foreach ($targetSpecs as $key => $value) {
                if (!array_key_exists($key, $candidateSpecs)) {
                    continue;
                }

                if ($candidateSpecs[$key] === $value) {
                    ++$matchingSpecs;
                } else {
                    ++$sharedKeys;
                }
            }

            if (!$sameCategory && $matchingSpecs === 0) {
                continue;
            }

            $priceDistance = abs((float) $candidate->getPrice() - $targetPrice);
            $priceRatio = min(1.0, $priceDistance / $targetPrice);
            $priceProximityScore = 20.0 * (1.0 - $priceRatio);

            $score = ($sameCategory ? 50.0 : 0.0)
                + ($matchingSpecs * 15.0)
                + ($sharedKeys * 3.0)
                + $priceProximityScore
                + (($candidate->getStock() ?? 0) > 0 ? 8.0 : 0.0);

            $reasonParts = [];
            if ($sameCategory) {
                $reasonParts[] = 'Same category';
            }
            if ($matchingSpecs > 0) {
                $reasonParts[] = sprintf('%d matching %s', $matchingSpecs, $matchingSpecs === 1 ? 'spec' : 'specs');
            }

            $scored[] = [
                'product' => $candidate,
                'score' => round($score, 2),
                'matchingSpecs' => $matchingSpecs,
                'sameCategory' => $sameCategory,
                'priceDistance' => $priceDistance,
                'reason' => implode(' · ', $reasonParts),
            ];
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }
            if ($a['matchingSpecs'] !== $b['matchingSpecs']) {
                return $b['matchingSpecs'] <=> $a['matchingSpecs'];
            }
            if ($a['priceDistance'] !== $b['priceDistance']) {
                return $a['priceDistance'] <=> $b['priceDistance'];
            }

            return strcmp((string) $a['product']->getName(), (string) $b['product']->getName());
        });

        $top = array_slice($scored, 0, $limit);

        return array_values(array_map(
            static fn (array $entry): array => [
                'product' => $entry['product'],
                'score' => $entry['score'],
                'matchingSpecs' => $entry['matchingSpecs'],
                'sameCategory' => $entry['sameCategory'],
                'reason' => $entry['reason'],
            ],
            $top
        ));
    }

    /**
     * @param array<mixed, mixed> $specs
     * @return array<string, string>
     */
    private function normalizeSpecs(array $specs): array
    {
        $normalized = [];
        foreach ($specs as $key => $value) {
            $cleanKey = strtolower(trim((string) $key));
            if ($cleanKey === '' || is_array($value) || is_object($value)) {
                continue;
            }
            $normalized[$cleanKey] = strtolower(trim((string) $value));
        }

        return $normalized;
    }
}
