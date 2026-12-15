<?php

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * @return Order[]
     */
    public function findByUser(User $user, ?string $status = null): array
    {
        $qb = $this->createQueryBuilder('o')
            ->leftJoin('o.items', 'i')
            ->addSelect('i')
            ->leftJoin('i.product', 'p')
            ->addSelect('p')
            ->leftJoin('o.address', 'a')
            ->addSelect('a')
            ->andWhere('o.user = :user')
            ->setParameter('user', $user)
            ->orderBy('o.id', 'DESC');

        if ($status !== null && in_array($status, Order::STATUSES, true)) {
            $qb->andWhere('o.status = :status')
                ->setParameter('status', $status);
        }

        return $qb->getQuery()->getResult();
    }

    public function findOneByStripeSessionId(string $sessionId): ?Order
    {
        return $this->findOneBy(['stripeSessionId' => $sessionId]);
    }

    /**
     * @return list<array{id: int, total: float, createdAt: \DateTimeImmutable}>
     */
    public function findCompletedSalesBetween(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        /** @var list<array{id: int, total: float, createdAt: \DateTimeImmutable}> $rows */
        $rows = $this->createQueryBuilder('o')
            ->select('o.id, o.total, o.createdAt')
            ->andWhere('o.status IN (:statuses)')
            ->andWhere('o.createdAt >= :start')
            ->andWhere('o.createdAt <= :end')
            ->setParameter('statuses', Order::COMPLETED_SALES_STATUSES)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('o.createdAt', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return $rows;
    }
}
