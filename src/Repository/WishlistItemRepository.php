<?php

namespace App\Repository;

use App\Entity\Product;
use App\Entity\User;
use App\Entity\WishlistItem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WishlistItem>
 */
class WishlistItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WishlistItem::class);
    }

    /**
     * @return WishlistItem[]
     */
    public function findByUser(User $user): array
    {
        return $this->createQueryBuilder('w')
            ->innerJoin('w.product', 'p')
            ->addSelect('p')
            ->andWhere('w.user = :user')
            ->setParameter('user', $user)
            ->orderBy('w.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByUserAndProduct(User $user, Product $product): ?WishlistItem
    {
        return $this->findOneBy([
            'user' => $user,
            'product' => $product,
        ]);
    }

    public function countByUser(User $user): int
    {
        return (int) $this->createQueryBuilder('w')
            ->select('COUNT(w.id)')
            ->andWhere('w.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return int[]
     */
    public function findProductIdsByUser(User $user): array
    {
        $rows = $this->createQueryBuilder('w')
            ->select('IDENTITY(w.product) AS product_id')
            ->andWhere('w.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): int => (int) $row['product_id'], $rows);
    }
}
