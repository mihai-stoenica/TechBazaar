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

class RecommendationTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private User $customer;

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

        $this->customer = (new User())->setEmail('buyer@recommendations.test')->setRoles(['ROLE_USER']);
        $this->customer->setPassword($passwordHasher->hashPassword($this->customer, 'customer123'));
        $this->entityManager->persist($this->customer);
        $this->entityManager->flush();
    }

    public function testFrequentlyBoughtTogetherIsComputedFromConfirmedOrders(): void
    {
        $phones = $this->createCategory('Phones', 'phones');
        $accessories = $this->createCategory('Accessories', 'accessories');

        $targetPhone = $this->createProduct('Target Phone', 1500.0, $phones, ['Brand' => 'NovaTech']);
        $earbuds = $this->createProduct('Wireless Earbuds', 400.0, $accessories, ['Brand' => 'NovaTech']);
        $protectiveCase = $this->createProduct('Silicone Case', 99.0, $accessories, ['Brand' => 'Guard']);
        $pendingCharger = $this->createProduct('Pending Charger', 129.0, $accessories, ['Brand' => 'Volt']);
        $cancelledCable = $this->createProduct('Cancelled Cable', 49.0, $accessories, ['Brand' => 'Volt']);

        $this->createOrder(Order::STATUS_PAID, [[$targetPhone, 1], [$earbuds, 1]]);
        $this->createOrder(Order::STATUS_DELIVERED, [[$targetPhone, 1], [$earbuds, 2], [$protectiveCase, 1]]);
        $this->createOrder(Order::STATUS_PENDING, [[$targetPhone, 1], [$pendingCharger, 3]]);
        $this->createOrder(Order::STATUS_CANCELLED, [[$targetPhone, 1], [$cancelledCable, 5]]);

        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/product/' . $targetPhone->getId());
        self::assertResponseIsSuccessful();

        $fbtNodes = $crawler->filter('[data-testid="frequently-bought-together"] [data-fbt-product]');
        self::assertCount(2, $fbtNodes);

        $fbtNames = $fbtNodes->each(static fn ($node): string => (string) $node->attr('data-fbt-product'));
        self::assertSame(['Wireless Earbuds', 'Silicone Case'], $fbtNames);
        self::assertSelectorTextContains('[data-fbt-product="Wireless Earbuds"]', 'Bought together in 2 orders');
        self::assertSelectorTextContains('[data-fbt-product="Silicone Case"]', 'Bought together in 1 order');
    }

    public function testSimilarProductsAreComputedFromCategorySpecsAndPrice(): void
    {
        $phones = $this->createCategory('Phones', 'phones');
        $audio = $this->createCategory('Audio', 'audio');
        $appliances = $this->createCategory('Appliances', 'appliances');

        $target = $this->createProduct(
            'Nova Phone S',
            1500.0,
            $phones,
            ['Brand' => 'NovaTech', 'RAM' => '8 GB', 'Storage' => '256 GB']
        );

        $this->createProduct(
            'Nova Phone S Plus',
            1550.0,
            $phones,
            ['Brand' => 'NovaTech', 'RAM' => '8 GB', 'Storage' => '256 GB']
        );

        $this->createProduct(
            'Budget Phone Lite',
            900.0,
            $phones,
            ['Brand' => 'OtherBrand', 'RAM' => '4 GB', 'Storage' => '64 GB']
        );

        $this->createProduct(
            'Nova Buds Pro',
            499.0,
            $audio,
            ['Brand' => 'NovaTech', 'Connectivity' => 'Bluetooth 5.3']
        );

        $this->createProduct(
            'Unrelated Smart Toaster',
            299.0,
            $appliances,
            ['Wattage' => '900W', 'Slots' => '2']
        );

        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/product/' . $target->getId());
        self::assertResponseIsSuccessful();

        self::assertSelectorNotExists('[data-testid="frequently-bought-together"]');

        $similarNodes = $crawler->filter('[data-testid="similar-products"] [data-similar-product]');
        self::assertCount(3, $similarNodes);

        $similarNames = $similarNodes->each(static fn ($node): string => (string) $node->attr('data-similar-product'));
        self::assertSame(['Nova Phone S Plus', 'Budget Phone Lite', 'Nova Buds Pro'], $similarNames);
        self::assertSelectorTextContains('[data-similar-product="Nova Phone S Plus"]', 'Same category · 3 matching specs');
    }

    private function createCategory(string $name, string $slug): Category
    {
        $category = (new Category())->setName($name)->setSlug($slug);
        $this->entityManager->persist($category);

        return $category;
    }

    /**
     * @param array<string, string> $specs
     */
    private function createProduct(string $name, float $price, Category $category, array $specs): Product
    {
        $product = (new Product())
            ->setName($name)
            ->setPrice($price)
            ->setStock(10)
            ->setCategory($category)
            ->setSpecs($specs);

        $this->entityManager->persist($product);

        return $product;
    }

    /**
     * @param list<array{0: Product, 1: int}> $items
     */
    private function createOrder(string $status, array $items): Order
    {
        $order = (new Order())
            ->setUser($this->customer)
            ->setStatus($status)
            ->setShippingCost(20.0)
            ->setDeliveryMethod('standard');

        $subtotal = 0.0;
        foreach ($items as [$product, $qty]) {
            $orderItem = (new OrderItem())
                ->setProduct($product)
                ->setQuantity($qty)
                ->setUnitPrice((float) $product->getPrice());
            $order->addItem($orderItem);
            $subtotal += $orderItem->getLineTotal();
        }

        $order->setTotal(round($subtotal + 20.0, 2));
        $this->entityManager->persist($order);

        return $order;
    }
}
