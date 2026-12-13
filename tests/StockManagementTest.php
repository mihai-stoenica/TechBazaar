<?php

namespace App\Tests;

use App\Entity\Address;
use App\Entity\CartItem;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Exception\InsufficientStockException;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\Service\OrderService;
use App\Service\PaymentService;
use App\Service\StockService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Process\Process;

class StockManagementTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private User $customerA;
    private User $customerB;
    private User $admin;
    private Address $addressA;
    private Address $addressB;
    private Category $category;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

        $this->purgeDatabase();

        $passwordHasher = $container->get('security.user_password_hasher');

        $this->customerA = (new User())->setEmail('stock_a@test.com')->setRoles(['ROLE_USER']);
        $this->customerA->setPassword($passwordHasher->hashPassword($this->customerA, 'password123'));

        $this->customerB = (new User())->setEmail('stock_b@test.com')->setRoles(['ROLE_USER']);
        $this->customerB->setPassword($passwordHasher->hashPassword($this->customerB, 'password123'));

        $this->admin = (new User())->setEmail('stock_admin@test.com')->setRoles(['ROLE_ADMIN']);
        $this->admin->setPassword($passwordHasher->hashPassword($this->admin, 'admin123'));

        $this->addressA = (new Address())
            ->setStreet('Strada A 1')
            ->setCity('Bucuresti')
            ->setPhone('+40711111111');
        $this->customerA->addAddress($this->addressA);

        $this->addressB = (new Address())
            ->setStreet('Strada B 2')
            ->setCity('Cluj-Napoca')
            ->setPhone('+40722222222');
        $this->customerB->addAddress($this->addressB);

        $this->category = (new Category())->setName('Hardware')->setSlug('hardware');

        $this->entityManager->persist($this->customerA);
        $this->entityManager->persist($this->customerB);
        $this->entityManager->persist($this->admin);
        $this->entityManager->persist($this->category);
        $this->entityManager->flush();
    }

    public function testStockDecreasesOnPaymentConfirmationAndIsIdempotent(): void
    {
        $product = $this->createProduct('GPU RTX', 3500.0, 5);

        $cartService = static::getContainer()->get(CartService::class);
        $checkoutService = static::getContainer()->get(CheckoutService::class);
        $paymentService = static::getContainer()->get(PaymentService::class);

        self::assertNull($cartService->addItem($this->customerA, $product, 2));

        $order = $checkoutService->createPendingOrder($this->customerA, $this->addressA, 'standard');
        $order->setStripeSessionId('cs_test_confirm_1');
        $this->entityManager->flush();

        $this->entityManager->clear();
        $reloadedProduct = $this->entityManager->find(Product::class, $product->getId());
        self::assertSame(5, $reloadedProduct->getStock());

        $confirmedOrder = $paymentService->handleCheckoutSessionCompleted('cs_test_confirm_1');
        self::assertNotNull($confirmedOrder);
        self::assertSame(Order::STATUS_PAID, $confirmedOrder->getStatus());
        self::assertTrue($confirmedOrder->isStockDeducted());

        $this->entityManager->clear();
        $reloadedProduct = $this->entityManager->find(Product::class, $product->getId());
        self::assertSame(3, $reloadedProduct->getStock());
        self::assertSame(0, $cartService->getItemCount($this->customerA));

        $paymentService->handleCheckoutSessionCompleted('cs_test_confirm_1');
        $this->entityManager->clear();
        $reloadedProduct = $this->entityManager->find(Product::class, $product->getId());
        self::assertSame(3, $reloadedProduct->getStock());
    }

    public function testCancellingPendingOrderDoesNotRestoreStock(): void
    {
        $product = $this->createProduct('SSD 1TB', 400.0, 4);
        $order = $this->createOrderWithItems($this->customerA, $this->addressA, [
            [$product, 2],
        ], Order::STATUS_PENDING, 'cs_test_pending_cancel');

        $this->client->loginUser($this->customerA);
        $this->client->request('GET', '/checkout/cancel?session_id=cs_test_pending_cancel');
        self::assertResponseIsSuccessful();

        $this->entityManager->clear();
        $reloadedOrder = $this->entityManager->find(Order::class, $order->getId());
        $reloadedProduct = $this->entityManager->find(Product::class, $product->getId());

        self::assertSame(Order::STATUS_CANCELLED, $reloadedOrder->getStatus());
        self::assertFalse($reloadedOrder->isStockDeducted());
        self::assertSame(4, $reloadedProduct->getStock());
    }

    public function testCustomerCancelsPaidOrderAndRestoresStockOnce(): void
    {
        $product = $this->createProduct('Mechanical Keyboard', 550.0, 5);
        $order = $this->createOrderWithItems($this->customerA, $this->addressA, [
            [$product, 2],
        ], Order::STATUS_PENDING, 'cs_test_paid_cancel');

        $paymentService = static::getContainer()->get(PaymentService::class);
        $paymentService->handleCheckoutSessionCompleted('cs_test_paid_cancel');

        $this->entityManager->clear();
        self::assertSame(3, $this->entityManager->find(Product::class, $product->getId())->getStock());

        $this->client->loginUser($this->customerA);
        $crawler = $this->client->request('GET', '/account/orders');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', $order->getReference());

        $cancelForm = $crawler->filter(sprintf('form[action="/account/orders/%d/cancel"]', $order->getId()))->form();
        $this->client->submit($cancelForm);

        self::assertResponseRedirects('/account/orders');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.bg-green-50', 'stock restored');

        $this->entityManager->clear();
        $reloadedOrder = $this->entityManager->find(Order::class, $order->getId());
        $reloadedProduct = $this->entityManager->find(Product::class, $product->getId());
        self::assertSame(Order::STATUS_CANCELLED, $reloadedOrder->getStatus());
        self::assertFalse($reloadedOrder->isStockDeducted());
        self::assertSame(5, $reloadedProduct->getStock());

        $orderService = static::getContainer()->get(OrderService::class);
        self::assertFalse($orderService->cancelOrder($reloadedOrder));
        $this->entityManager->clear();
        self::assertSame(5, $this->entityManager->find(Product::class, $product->getId())->getStock());
    }

    public function testAdminOrderStatusTransitionsManageStock(): void
    {
        $product = $this->createProduct('4K Monitor', 1800.0, 2);
        $order = $this->createOrderWithItems($this->customerA, $this->addressA, [
            [$product, 2],
        ], Order::STATUS_PENDING);

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin/orders');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', $order->getReference());

        $token = $crawler->filter(sprintf('form[action="/admin/orders/%d/status"] input[name="_token"]', $order->getId()))->first()->attr('value');
        $this->client->request('POST', sprintf('/admin/orders/%d/status', $order->getId()), [
            '_token' => $token,
            'status' => Order::STATUS_PAID,
        ]);
        self::assertResponseRedirects('/admin/orders');

        $this->entityManager->clear();
        self::assertSame(0, $this->entityManager->find(Product::class, $product->getId())->getStock());
        self::assertSame(Order::STATUS_PAID, $this->entityManager->find(Order::class, $order->getId())->getStatus());

        $crawler = $this->client->request('GET', '/admin/orders');
        $token = $crawler->filter(sprintf('form[action="/admin/orders/%d/status"] input[name="_token"]', $order->getId()))->first()->attr('value');
        $this->client->request('POST', sprintf('/admin/orders/%d/status', $order->getId()), [
            '_token' => $token,
            'status' => Order::STATUS_SHIPPED,
        ]);
        self::assertResponseRedirects('/admin/orders');

        $orderService = static::getContainer()->get(OrderService::class);
        $this->entityManager->clear();
        $shippedOrder = $this->entityManager->find(Order::class, $order->getId());
        try {
            $orderService->cancelOrder($shippedOrder, [Order::STATUS_PENDING, Order::STATUS_PAID]);
            self::fail('Expected LogicException when customer attempts to cancel a Shipped order.');
        } catch (\LogicException) {

        }


        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin/orders');
        $token = $crawler->filter(sprintf('form[action="/admin/orders/%d/status"] input[name="_token"]', $order->getId()))->first()->attr('value');
        $this->client->request('POST', sprintf('/admin/orders/%d/status', $order->getId()), [
            '_token' => $token,
            'status' => Order::STATUS_CANCELLED,
        ]);
        self::assertResponseRedirects('/admin/orders');

        $this->entityManager->clear();
        $cancelledOrder = $this->entityManager->find(Order::class, $order->getId());
        self::assertSame(Order::STATUS_CANCELLED, $cancelledOrder->getStatus());
        self::assertFalse($cancelledOrder->isStockDeducted());
        self::assertSame(2, $this->entityManager->find(Product::class, $product->getId())->getStock());
    }

    public function testOrderCancellationAccessControlAndCsrf(): void
    {
        $product = $this->createProduct('Mouse Pro', 250.0, 3);
        $orderB = $this->createOrderWithItems($this->customerB, $this->addressB, [
            [$product, 1],
        ], Order::STATUS_PENDING);

        $this->client->loginUser($this->customerA);
        $this->client->request('POST', sprintf('/account/orders/%d/cancel', $orderB->getId()), [
            '_token' => 'any-token',
        ]);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/admin/orders');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', sprintf('/admin/orders/%d/status', $orderB->getId()), [
            'status' => Order::STATUS_CANCELLED,
        ]);
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->customerB);
        $this->client->request('POST', sprintf('/account/orders/%d/cancel', $orderB->getId()), [
            '_token' => 'invalid-csrf-token',
        ]);
        self::assertResponseRedirects('/account/orders');
        $this->entityManager->clear();
        self::assertSame(Order::STATUS_PENDING, $this->entityManager->find(Order::class, $orderB->getId())->getStatus());
    }

    public function testTwoCustomersCannotPurchaseLastUnitAndRetryPayIsBlocked(): void
    {
        $product = $this->createProduct('Limited Edition Laptop', 7999.0, 1);

        $orderA = $this->createOrderWithItems($this->customerA, $this->addressA, [
            [$product, 1],
        ], Order::STATUS_PENDING, 'cs_test_last_a');

        $orderB = $this->createOrderWithItems($this->customerB, $this->addressB, [
            [$product, 1],
        ], Order::STATUS_PENDING, 'cs_test_last_b');

        $paymentService = static::getContainer()->get(PaymentService::class);

        $resultA = $paymentService->handleCheckoutSessionCompleted('cs_test_last_a');
        self::assertNotNull($resultA);
        self::assertSame(Order::STATUS_PAID, $resultA->getStatus());

        $resultB = $paymentService->handleCheckoutSessionCompleted('cs_test_last_b');
        self::assertNotNull($resultB);
        self::assertSame(Order::STATUS_CANCELLED, $resultB->getStatus());
        self::assertFalse($resultB->isStockDeducted());

        $this->entityManager->clear();
        self::assertSame(0, $this->entityManager->find(Product::class, $product->getId())->getStock());

        $managedCustomerB = $this->entityManager->find(User::class, $this->customerB->getId());
        $managedAddressB = $this->entityManager->find(Address::class, $this->addressB->getId());
        $managedProduct = $this->entityManager->find(Product::class, $product->getId());
        $orderC = $this->createOrderWithItems($managedCustomerB, $managedAddressB, [
            [$managedProduct, 1],
        ], Order::STATUS_PENDING);

        $this->client->loginUser($managedCustomerB);
        $crawler = $this->client->request('GET', sprintf('/checkout/pending/%d', $orderC->getId()));
        self::assertResponseIsSuccessful();

        $retryForm = $crawler->filter(sprintf('form[action="/checkout/pending/%d/pay"]', $orderC->getId()))->form();
        $this->client->submit($retryForm);

        self::assertResponseRedirects(sprintf('/checkout/pending/%d', $orderC->getId()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.bg-red-50', 'out of stock');
    }

    public function testConcurrentPaymentConfirmationsCannotOversellLastUnit(): void
    {
        $product = $this->createProduct('Last Unit Console', 2499.0, 1);

        $orderA = $this->createOrderWithItems($this->customerA, $this->addressA, [
            [$product, 1],
        ], Order::STATUS_PENDING, 'cs_concurrent_a');

        $orderB = $this->createOrderWithItems($this->customerB, $this->addressB, [
            [$product, 1],
        ], Order::STATUS_PENDING, 'cs_concurrent_b');

        $startAt = microtime(true) + 0.35;
        $projectDir = dirname(__DIR__);

        $workerCode = <<<'PHP'
$_SERVER['APP_ENV'] = 'test';
$_SERVER['APP_DEBUG'] = '0';
require $argv[1] . '/tests/bootstrap.php';
$kernel = new App\Kernel('test', false);
$kernel->boot();
$paymentService = $kernel->getContainer()->get('test.service_container')->get(App\Service\PaymentService::class);
$target = (float) $argv[3];
while (microtime(true) < $target) {
    usleep(1000);
}
$order = $paymentService->handleCheckoutSessionCompleted($argv[2]);
echo $order ? $order->getStatus() : 'null';
PHP;

        $processA = new Process([PHP_BINARY, '-r', $workerCode, $projectDir, 'cs_concurrent_a', (string) $startAt], env: ['APP_ENV' => 'test']);
        $processB = new Process([PHP_BINARY, '-r', $workerCode, $projectDir, 'cs_concurrent_b', (string) $startAt], env: ['APP_ENV' => 'test']);

        $processA->start();
        $processB->start();

        $processA->wait();
        $processB->wait();

        self::assertSame(0, $processA->getExitCode(), $processA->getErrorOutput());
        self::assertSame(0, $processB->getExitCode(), $processB->getErrorOutput());

        $statuses = [$processA->getOutput(), $processB->getOutput()];
        sort($statuses);
        self::assertSame([Order::STATUS_CANCELLED, Order::STATUS_PAID], $statuses);

        $this->entityManager->clear();
        $finalProduct = $this->entityManager->find(Product::class, $product->getId());
        $finalOrderA = $this->entityManager->find(Order::class, $orderA->getId());
        $finalOrderB = $this->entityManager->find(Order::class, $orderB->getId());

        self::assertSame(0, $finalProduct->getStock());
        $dbStatuses = [$finalOrderA->getStatus(), $finalOrderB->getStatus()];
        sort($dbStatuses);
        self::assertSame([Order::STATUS_CANCELLED, Order::STATUS_PAID], $dbStatuses);
        self::assertSame(1, ($finalOrderA->isStockDeducted() ? 1 : 0) + ($finalOrderB->isStockDeducted() ? 1 : 0));
    }

    public function testStandaloneStockServiceDecrementThrowsOnInsufficientStock(): void
    {
        $productA = $this->createProduct('Item Alpha', 100.0, 2);
        $productB = $this->createProduct('Item Beta', 200.0, 1);

        $order = $this->createOrderWithItems($this->customerA, $this->addressA, [
            [$productA, 2],
            [$productB, 2],
        ], Order::STATUS_PENDING);

        $stockService = static::getContainer()->get(StockService::class);

        try {
            $stockService->decrementForOrder($order);
            self::fail('Expected InsufficientStockException.');
        } catch (InsufficientStockException) {

        }

        $this->entityManager->clear();
        self::assertSame(2, $this->entityManager->find(Product::class, $productA->getId())->getStock());
        self::assertSame(1, $this->entityManager->find(Product::class, $productB->getId())->getStock());
        self::assertFalse($this->entityManager->find(Order::class, $order->getId())->isStockDeducted());
    }

    private function createProduct(string $name, float $price, int $stock): Product
    {
        $product = (new Product())
            ->setName($name)
            ->setPrice($price)
            ->setStock($stock)
            ->setCategory($this->category);

        $this->entityManager->persist($product);
        $this->entityManager->flush();

        return $product;
    }


    private function createOrderWithItems(
        User $user,
        Address $address,
        array $items,
        string $status,
        ?string $stripeSessionId = null,
    ): Order {
        $subtotal = 0.0;
        $order = (new Order())
            ->setUser($user)
            ->setAddress($address)
            ->setDeliveryMethod('standard')
            ->setShippingCost(20.0)
            ->setStatus($status)
            ->setStripeSessionId($stripeSessionId);

        foreach ($items as [$product, $quantity]) {
            $price = $product->getPrice() ?? 0.0;
            $subtotal += $price * $quantity;
            $orderItem = (new OrderItem())
                ->setProduct($product)
                ->setQuantity($quantity)
                ->setUnitPrice($price);
            $order->addItem($orderItem);
        }

        $order->setTotal($subtotal + 20.0);
        $this->entityManager->persist($order);
        $this->entityManager->flush();

        return $order;
    }

    private function purgeDatabase(): void
    {
        foreach ($this->entityManager->getRepository(Order::class)->findAll() as $order) {
            $this->entityManager->remove($order);
        }
        foreach ($this->entityManager->getRepository(CartItem::class)->findAll() as $cartItem) {
            $this->entityManager->remove($cartItem);
        }
        foreach ($this->entityManager->getRepository(Product::class)->findAll() as $product) {
            $this->entityManager->remove($product);
        }
        foreach ($this->entityManager->getRepository(Category::class)->findAll() as $category) {
            $this->entityManager->remove($category);
        }
        foreach ($this->entityManager->getRepository(Address::class)->findAll() as $address) {
            $this->entityManager->remove($address);
        }
        foreach ($this->entityManager->getRepository(User::class)->findAll() as $user) {
            $this->entityManager->remove($user);
        }
        $this->entityManager->flush();
    }
}
