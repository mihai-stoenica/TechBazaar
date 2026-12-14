<?php

namespace App\Repository;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OrderItem>
 */
class OrderItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OrderItem::class);
    }

    /**
     * @return list<array{productId: int, productName: string, unitsSold: int, revenue: float}>
     */
    public function findTopProductsBetween(\DateTimeImmutable $start, \DateTimeImmutable $end, int $limit = 5): array
    {
        $rows = $this->createQueryBuilder('oi')
            ->select('p.id AS productId, p.name AS productName, SUM(oi.quantity) AS unitsSold, SUM(oi.quantity * oi.unitPrice) AS revenue')
            ->innerJoin('oi.order', 'o')
            ->innerJoin('oi.product', 'p')
            ->andWhere('o.status IN (:statuses)')
            ->andWhere('o.createdAt >= :start')
            ->andWhere('o.createdAt <= :end')
            ->setParameter('statuses', Order::COMPLETED_SALES_STATUSES)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->groupBy('p.id, p.name')
            ->orderBy('unitsSold', 'DESC')
            ->addOrderBy('revenue', 'DESC')
            ->addOrderBy('p.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(
            static fn (array $row): array => [
                'productId' => (int) $row['productId'],
                'productName' => (string) $row['productName'],
                'unitsSold' => (int) $row['unitsSold'],
                'revenue' => round((float) $row['revenue'], 2),
            ],
            $rows
        ));
    }

    /**
     * @return list<array{productId: int, ordersTogether: int, unitsTogether: int}>
     */
    public function findCoPurchasedProductStats(Product $product, int $limit = 4): array
    {
        if ($product->getId() === null) {
            return [];
        }

        $rows = $this->createQueryBuilder('oi1')
            ->select('IDENTITY(oi2.product) AS productId, COUNT(DISTINCT o.id) AS ordersTogether, SUM(oi2.quantity) AS unitsTogether')
            ->innerJoin('oi1.order', 'o')
            ->innerJoin('o.items', 'oi2')
            ->innerJoin('oi2.product', 'p2')
            ->andWhere('oi1.product = :product')
            ->andWhere('oi2.product != :product')
            ->andWhere('o.status IN (:statuses)')
            ->setParameter('product', $product)
            ->setParameter('statuses', Order::COMPLETED_SALES_STATUSES)
            ->groupBy('oi2.product, p2.stock, p2.name')
            ->orderBy('ordersTogether', 'DESC')
            ->addOrderBy('unitsTogether', 'DESC')
            ->addOrderBy('p2.stock', 'DESC')
            ->addOrderBy('p2.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(
            static fn (array $row): array => [
                'productId' => (int) $row['productId'],
                'ordersTogether' => (int) $row['ordersTogether'],
                'unitsTogether' => (int) $row['unitsTogether'],
            ],
            $rows
        ));
    }
}
