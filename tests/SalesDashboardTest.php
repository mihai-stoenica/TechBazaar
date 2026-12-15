<?php

namespace App\Tests;

use App\Entity\CartItem;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class SalesDashboardTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private User $admin;
    private User $customer;
    private Category $category;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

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
        foreach ($this->entityManager->getRepository(User::class)->findAll() as $u) {
            $this->entityManager->remove($u);
        }
        $this->entityManager->flush();

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = $container->get('security.user_password_hasher');

        $this->customer = (new User())->setEmail('customer@sales.test')->setRoles(['ROLE_USER']);
        $this->customer->setPassword($passwordHasher->hashPassword($this->customer, 'customer123'));

        $this->admin = (new User())->setEmail('admin@sales.test')->setRoles(['ROLE_ADMIN']);
        $this->admin->setPassword($passwordHasher->hashPassword($this->admin, 'admin123'));

        $this->category = (new Category())->setName('Electronics')->setSlug('electronics');

        $this->entityManager->persist($this->customer);
        $this->entityManager->persist($this->admin);
        $this->entityManager->persist($this->category);
        $this->entityManager->flush();
    }

    public function testDailySalesChartAndAverageOrderValueForSelectedInterval(): void
    {
        $phone = $this->createProduct('Phone Pro', 1000.00);
        $earbuds = $this->createProduct('ANC Earbuds', 500.00);

        $this->createOrder(
            status: Order::STATUS_PAID,
            createdAt: new \DateTimeImmutable('2026-12-01 10:00:00'),
            shipping: 0.0,
            items: [[$phone, 1]]
        );

        $this->createOrder(
            status: Order::STATUS_DELIVERED,
            createdAt: new \DateTimeImmutable('2026-12-03 14:30:00'),
            shipping: 0.0,
            items: [[$phone, 2]]
        );

        $this->createOrder(
            status: Order::STATUS_SHIPPED,
            createdAt: new \DateTimeImmutable('2026-12-04 09:15:00'),
            shipping: 0.0,
            items: [[$earbuds, 1], [$phone, 1]]
        );

        $this->createOrder(
            status: Order::STATUS_PENDING,
            createdAt: new \DateTimeImmutable('2026-12-02 12:00:00'),
            shipping: 0.0,
            items: [[$phone, 5]]
        );

        $this->createOrder(
            status: Order::STATUS_CANCELLED,
            createdAt: new \DateTimeImmutable('2026-12-02 16:00:00'),
            shipping: 0.0,
            items: [[$earbuds, 4]]
        );

        $this->createOrder(
            status: Order::STATUS_PAID,
            createdAt: new \DateTimeImmutable('2026-11-15 11:00:00'),
            shipping: 0.0,
            items: [[$phone, 3]]
        );

        $this->entityManager->flush();

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin?from=2026-12-01&to=2026-12-04');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-testid="kpi-total-revenue"]', '4 500.00 RON');
        self::assertSelectorTextContains('[data-testid="kpi-average-order-value"]', '1 500.00 RON');
        self::assertSelectorTextContains('[data-testid="kpi-completed-orders"]', '3');

        $bars = $crawler->filter('[data-testid="daily-sales-chart"] [data-day]');
        self::assertCount(4, $bars);
        self::assertSame('1000', $crawler->filter('[data-day="2026-12-01"]')->attr('data-revenue'));
        self::assertSame('0', $crawler->filter('[data-day="2026-12-02"]')->attr('data-revenue'));
        self::assertSame('0', $crawler->filter('[data-day="2026-12-02"]')->attr('data-orders'));
        self::assertSame('2000', $crawler->filter('[data-day="2026-12-03"]')->attr('data-revenue'));
        self::assertSame('1500', $crawler->filter('[data-day="2026-12-04"]')->attr('data-revenue'));

        $narrowCrawler = $this->client->request('GET', '/admin?from=2026-12-03&to=2026-12-04');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-testid="kpi-total-revenue"]', '3 500.00 RON');
        self::assertSelectorTextContains('[data-testid="kpi-average-order-value"]', '1 750.00 RON');
        self::assertCount(2, $narrowCrawler->filter('[data-testid="daily-sales-chart"] [data-day]'));
    }

    public function testTopFiveProductsAreRankedAndLimitedToFive(): void
    {
        $products = [];
        for ($i = 1; $i <= 7; ++$i) {
            $products[$i] = $this->createProduct(sprintf('Gadget %d', $i), 100.0 * $i);
        }
        $cancelledOnlyProduct = $this->createProduct('Cancelled Gadget', 999.0);

        $this->createOrder(
            status: Order::STATUS_PAID,
            createdAt: new \DateTimeImmutable('2026-12-10 10:00:00'),
            shipping: 0.0,
            items: [
                [$products[1], 1],
                [$products[2], 2],
                [$products[3], 3],
                [$products[4], 4],
                [$products[5], 5],
                [$products[6], 6],
                [$products[7], 7],
            ]
        );

        $this->createOrder(
            status: Order::STATUS_CANCELLED,
            createdAt: new \DateTimeImmutable('2026-12-10 12:00:00'),
            shipping: 0.0,
            items: [[$cancelledOnlyProduct, 50]]
        );

        $this->entityManager->flush();

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin?from=2026-12-09&to=2026-12-11');

        self::assertResponseIsSuccessful();

        $items = $crawler->filter('[data-testid="top-products-list"] [data-top-product]');
        self::assertCount(5, $items);

        $rankedNames = $items->each(static fn ($node): string => (string) $node->attr('data-top-product'));
        self::assertSame(['Gadget 7', 'Gadget 6', 'Gadget 5', 'Gadget 4', 'Gadget 3'], $rankedNames);
    }

    public function testInvalidDateQueryReturns422AndReversedIntervalNormalizes(): void
    {
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/admin?from=invalid-date&to=2026-12-10');
        self::assertResponseStatusCodeSame(422);

        $crawler = $this->client->request('GET', '/admin?from=2026-12-05&to=2026-12-02');
        self::assertResponseIsSuccessful();
        self::assertSame('2026-12-02', $crawler->filter('#sales-from')->attr('value'));
        self::assertSame('2026-12-05', $crawler->filter('#sales-to')->attr('value'));
    }

    public function testCustomerCannotAccessSalesDashboard(): void
    {
        $this->client->loginUser($this->customer);
        $this->client->request('GET', '/admin?from=2026-12-01&to=2026-12-04');

        self::assertResponseStatusCodeSame(403);
    }

    private function createProduct(string $name, float $price): Product
    {
        $product = (new Product())
            ->setName($name)
            ->setPrice($price)
            ->setStock(20)
            ->setCategory($this->category);

        $this->entityManager->persist($product);

        return $product;
    }

    /**
     * @param list<array{0: Product, 1: int}> $items
     */
    private function createOrder(
        string $status,
        \DateTimeImmutable $createdAt,
        float $shipping,
        array $items,
    ): Order {
        $order = (new Order())
            ->setUser($this->customer)
            ->setStatus($status)
            ->setShippingCost($shipping)
            ->setDeliveryMethod('standard')
            ->setCreatedAt($createdAt);

        $subtotal = 0.0;
        foreach ($items as [$product, $qty]) {
            $orderItem = (new OrderItem())
                ->setProduct($product)
                ->setQuantity($qty)
                ->setUnitPrice((float) $product->getPrice());
            $order->addItem($orderItem);
            $subtotal += $orderItem->getLineTotal();
        }

        $order->setTotal(round($subtotal + $shipping, 2));
        $this->entityManager->persist($order);

        return $order;
    }
}
