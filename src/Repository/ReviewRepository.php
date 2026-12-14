<?php

namespace App\Repository;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\Review;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Review>
 */
class ReviewRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Review::class);
    }

    public function hasUserPurchasedProduct(User $user, Product $product): bool
    {
        if ($user->getId() === null || $product->getId() === null) {
            return false;
        }

        $count = (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(oi.id)')
            ->from(OrderItem::class, 'oi')
            ->innerJoin('oi.order', 'o')
            ->andWhere('o.user = :user')
            ->andWhere('oi.product = :product')
            ->andWhere('o.status IN (:statuses)')
            ->setParameter('user', $user)
            ->setParameter('product', $product)
            ->setParameter('statuses', Order::COMPLETED_SALES_STATUSES)
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }

    public function findOneByUserAndProduct(User $user, Product $product): ?Review
    {
        return $this->findOneBy([
            'user' => $user,
            'product' => $product,
        ]);
    }

    /**
     * @return list<Review>
     */
    public function findVisibleByProduct(Product $product): array
    {
        /** @var list<Review> $reviews */
        $reviews = $this->createQueryBuilder('r')
            ->innerJoin('r.user', 'u')
            ->addSelect('u')
            ->andWhere('r.product = :product')
            ->andWhere('r.isHidden = false')
            ->setParameter('product', $product)
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->getQuery()
            ->getResult();

        return $reviews;
    }

    /**
     * @return list<Review>
     */
    public function findAllForAdmin(?string $visibility = null): array
    {
        $qb = $this->createQueryBuilder('r')
            ->innerJoin('r.product', 'p')
            ->addSelect('p')
            ->innerJoin('r.user', 'u')
            ->addSelect('u')
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC');

        if ($visibility === 'visible') {
            $qb->andWhere('r.isHidden = false');
        } elseif ($visibility === 'hidden') {
            $qb->andWhere('r.isHidden = true');
        }

        /** @var list<Review> $reviews */
        $reviews = $qb->getQuery()->getResult();

        return $reviews;
    }

    /**
     * @param list<int> $productIds
     * @return array<int, array{average: float, count: int}>
     */
    public function getVisibleRatingSummariesForProductIds(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.product) AS productId, AVG(r.rating) AS avgRating, COUNT(r.id) AS reviewCount')
            ->andWhere('r.product IN (:ids)')
            ->andWhere('r.isHidden = false')
            ->setParameter('ids', $productIds)
            ->groupBy('r.product')
            ->getQuery()
            ->getArrayResult();

        $summaries = [];
        foreach ($rows as $row) {
            $summaries[(int) $row['productId']] = [
                'average' => round((float) $row['avgRating'], 1),
                'count' => (int) $row['reviewCount'],
            ];
        }

        return $summaries;
    }
}
