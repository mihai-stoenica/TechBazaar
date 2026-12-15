<?php

namespace App\Tests;

use App\Entity\CartItem;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\Review;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class FilteredSearchTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private Category $phones;
    private Category $laptops;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        foreach ($this->entityManager->getRepository(Review::class)->findAll() as $r) {
            $this->entityManager->remove($r);
        }
        foreach ($this->entityManager->getRepository(OrderItem::class)->findAll() as $oi) {
            $this->entityManager->remove($oi);
        }
        foreach ($this->entityManager->getRepository(Order::class)->findAll() as $o) {
            $this->entityManager->remove($o);
        }
        foreach ($this->entityManager->getRepository(CartItem::class)->findAll() as $ci) {
            $this->entityManager->remove($ci);
        }
        foreach ($this->entityManager->getRepository(Product::class)->findAll() as $p) {
            $this->entityManager->remove($p);
        }
        foreach ($this->entityManager->getRepository(Category::class)->findAll() as $c) {
            $this->entityManager->remove($c);
        }
        $this->entityManager->flush();

        $this->phones = (new Category())->setName('Phones')->setSlug('phones');
        $this->laptops = (new Category())->setName('Laptops')->setSlug('laptops');
        $this->entityManager->persist($this->phones);
        $this->entityManager->persist($this->laptops);

        $this->createProduct('Alpha Phone Mini', 900.0, 5, $this->phones, '2026-12-01 10:00:00');
        $this->createProduct('Alpha Phone Standard', 1500.0, 8, $this->phones, '2026-12-10 10:00:00');
        $this->createProduct('Alpha Phone Pro', 2200.0, 4, $this->phones, '2026-12-05 10:00:00');
        $this->createProduct('Alpha Phone UltraSoldOut', 1800.0, 0, $this->phones, '2026-12-12 10:00:00');
        $this->createProduct('Alpha Phone Max', 3500.0, 3, $this->phones, '2026-12-08 10:00:00');
        $this->createProduct('Alpha Laptop 15', 1900.0, 6, $this->laptops, '2026-12-11 10:00:00');

        $this->entityManager->flush();
    }

    public function testCombinableCategorySearchPriceRangeAndAvailabilityFilters(): void
    {
        $url = sprintf(
            '/catalog?category=%d&q=Alpha&min_price=1200&max_price=2500&availability=in_stock&sort=price_asc',
            $this->phones->getId()
        );

        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        $names = $crawler
            ->filter('[data-testid="catalog-product-grid"] [data-catalog-product]')
            ->each(static fn ($node): string => (string) $node->attr('data-catalog-product'));

        self::assertSame(['Alpha Phone Standard', 'Alpha Phone Pro'], $names);
    }

    public function testSortingByPriceAndDateAdded(): void
    {
        $baseParams = sprintf('category=%d&availability=in_stock', $this->phones->getId());

        $priceDesc = $this->client->request('GET', '/catalog?' . $baseParams . '&sort=price_desc');
        self::assertSame(
            ['Alpha Phone Max', 'Alpha Phone Pro', 'Alpha Phone Standard', 'Alpha Phone Mini'],
            $priceDesc->filter('[data-catalog-product]')->each(static fn ($n): string => (string) $n->attr('data-catalog-product'))
        );

        $dateDesc = $this->client->request('GET', '/catalog?' . $baseParams . '&sort=date_desc');
        self::assertSame(
            ['Alpha Phone Standard', 'Alpha Phone Max', 'Alpha Phone Pro', 'Alpha Phone Mini'],
            $dateDesc->filter('[data-catalog-product]')->each(static fn ($n): string => (string) $n->attr('data-catalog-product'))
        );

        $dateAsc = $this->client->request('GET', '/catalog?' . $baseParams . '&sort=date_asc');
        self::assertSame(
            ['Alpha Phone Mini', 'Alpha Phone Pro', 'Alpha Phone Max', 'Alpha Phone Standard'],
            $dateAsc->filter('[data-catalog-product]')->each(static fn ($n): string => (string) $n->attr('data-catalog-product'))
        );
    }

    public function testFiltersArePreservedInUrlAcrossLinksFormsAndPagination(): void
    {
        for ($i = 1; $i <= 12; ++$i) {
            $this->createProduct(
                sprintf('Extra Phone %02d', $i),
                1400.0 + ($i * 10),
                5,
                $this->phones,
                sprintf('2026-11-%02d 10:00:00', $i)
            );
        }
        $this->entityManager->flush();

        $crawler = $this->client->request(
            'GET',
            sprintf('/catalog?min_price=1300&max_price=2400&availability=in_stock&sort=price_asc&category=%d', $this->phones->getId())
        );
        self::assertResponseIsSuccessful();

        $laptopsLinkHref = (string) $crawler
            ->filter(sprintf('[data-testid="category-filters"] a:contains("%s")', 'Laptops'))
            ->attr('href');

        self::assertStringContainsString('category=' . $this->laptops->getId(), $laptopsLinkHref);
        self::assertStringContainsString('min_price=1300', $laptopsLinkHref);
        self::assertStringContainsString('max_price=2400', $laptopsLinkHref);
        self::assertStringContainsString('availability=in_stock', $laptopsLinkHref);
        self::assertStringContainsString('sort=price_asc', $laptopsLinkHref);

        $pageTwoHref = (string) $crawler
            ->filter('[data-testid="catalog-pagination"] a:contains("2")')
            ->attr('href');

        self::assertStringContainsString('page=2', $pageTwoHref);
        self::assertStringContainsString('category=' . $this->phones->getId(), $pageTwoHref);
        self::assertStringContainsString('min_price=1300', $pageTwoHref);
        self::assertStringContainsString('max_price=2400', $pageTwoHref);
        self::assertStringContainsString('availability=in_stock', $pageTwoHref);
        self::assertStringContainsString('sort=price_asc', $pageTwoHref);
    }

    public function testInvalidFilterQueryParametersReturn422(): void
    {
        $this->client->request('GET', '/catalog?min_price=invalid');
        self::assertResponseStatusCodeSame(422);

        $this->client->request('GET', '/catalog?sort=unknown_sort');
        self::assertResponseStatusCodeSame(422);
    }

    private function createProduct(
        string $name,
        float $price,
        int $stock,
        Category $category,
        string $createdAt,
    ): Product {
        $product = (new Product())
            ->setName($name)
            ->setPrice($price)
            ->setStock($stock)
            ->setCategory($category)
            ->setSpecs(['Brand' => 'NovaTech'])
            ->setCreatedAt(new \DateTimeImmutable($createdAt));

        $this->entityManager->persist($product);

        return $product;
    }
}
