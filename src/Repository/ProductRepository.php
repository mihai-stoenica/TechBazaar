<?php

namespace App\Repository;

use App\Dto\CatalogFilterQuery;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    public function findByFilters(?int $categoryId, string $search, int $page = 1, int $limit = 8): array
    {
        $query = new CatalogFilterQuery(
            q: $search !== '' ? $search : null,
            category: $categoryId !== null ? (string) $categoryId : null,
            page: (string) max(1, $page),
        );

        return $this->findPaginatedByCatalogQuery($query, $limit)['products'];
    }

    /**
     * @return array{products: list<Product>, totalItems: int, totalPages: int, currentPage: int}
     */
    public function findPaginatedByCatalogQuery(CatalogFilterQuery $filters, int $limit = 8): array
    {
        $qb = $this->createQueryBuilder('p')
            ->leftJoin('p.category', 'c')
            ->addSelect('c');

        if ($filters->getCategoryId() !== null) {
            $qb->andWhere('p.category = :categoryId')
                ->setParameter('categoryId', $filters->getCategoryId());
        }

        if ($filters->getSearchQuery() !== '') {
            $qb->andWhere('LOWER(p.name) LIKE LOWER(:search)')
                ->setParameter('search', '%' . $filters->getSearchQuery() . '%');
        }

        if ($filters->getMinPrice() !== null) {
            $qb->andWhere('p.price >= :minPrice')
                ->setParameter('minPrice', $filters->getMinPrice());
        }

        if ($filters->getMaxPrice() !== null) {
            $qb->andWhere('p.price <= :maxPrice')
                ->setParameter('maxPrice', $filters->getMaxPrice());
        }

        if ($filters->getAvailability() === CatalogFilterQuery::AVAILABILITY_IN_STOCK) {
            $qb->andWhere('p.stock > 0');
        } elseif ($filters->getAvailability() === CatalogFilterQuery::AVAILABILITY_OUT_OF_STOCK) {
            $qb->andWhere('p.stock = 0');
        }

        switch ($filters->getSort()) {
            case CatalogFilterQuery::SORT_PRICE_ASC:
                $qb->orderBy('p.price', 'ASC')->addOrderBy('p.id', 'ASC');
                break;
            case CatalogFilterQuery::SORT_PRICE_DESC:
                $qb->orderBy('p.price', 'DESC')->addOrderBy('p.id', 'ASC');
                break;
            case CatalogFilterQuery::SORT_DATE_ASC:
                $qb->orderBy('p.createdAt', 'ASC')->addOrderBy('p.id', 'ASC');
                break;
            case CatalogFilterQuery::SORT_DATE_DESC:
            default:
                $qb->orderBy('p.createdAt', 'DESC')->addOrderBy('p.id', 'DESC');
                break;
        }

        $currentPage = $filters->getPage();
        $qb->setFirstResult(($currentPage - 1) * $limit)
            ->setMaxResults($limit);

        $paginator = new Paginator($qb->getQuery(), fetchJoinCollection: false);
        $totalItems = count($paginator);
        $totalPages = max(1, (int) ceil($totalItems / $limit));

        /** @var list<Product> $products */
        $products = iterator_to_array($paginator);

        return [
            'products' => $products,
            'totalItems' => $totalItems,
            'totalPages' => $totalPages,
            'currentPage' => $currentPage,
        ];
    }

    /**
     * @param list<int> $ids
     * @return array<int, Product>
     */
    public function findIndexedByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<Product> $products */
        $products = $this->createQueryBuilder('p')
            ->leftJoin('p.category', 'c')
            ->addSelect('c')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($products as $product) {
            if ($product->getId() !== null) {
                $indexed[$product->getId()] = $product;
            }
        }

        return $indexed;
    }

    /**
     * @return list<Product>
     */
    public function findCandidatesExcluding(Product $product): array
    {
        $qb = $this->createQueryBuilder('p')
            ->leftJoin('p.category', 'c')
            ->addSelect('c')
            ->orderBy('p.id', 'ASC');

        if ($product->getId() !== null) {
            $qb->andWhere('p.id != :excludedId')
                ->setParameter('excludedId', $product->getId());
        }

        /** @var list<Product> $candidates */
        $candidates = $qb->getQuery()->getResult();

        return $candidates;
    }
}
