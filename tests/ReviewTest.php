<?php

namespace App\Tests;

use App\Entity\CartItem;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\Review;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class ReviewTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private User $buyerA;
    private User $buyerB;
    private User $nonBuyer;
    private User $admin;
    private Product $product;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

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
        foreach ($this->entityManager->getRepository(User::class)->findAll() as $u) {
            $this->entityManager->remove($u);
        }
        $this->entityManager->flush();

        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $container->get('security.user_password_hasher');

        $this->buyerA = (new User())->setEmail('buyera@review.test')->setRoles(['ROLE_USER']);
        $this->buyerA->setPassword($hasher->hashPassword($this->buyerA, 'password123'));

        $this->buyerB = (new User())->setEmail('buyerb@review.test')->setRoles(['ROLE_USER']);
        $this->buyerB->setPassword($hasher->hashPassword($this->buyerB, 'password123'));

        $this->nonBuyer = (new User())->setEmail('visitor@review.test')->setRoles(['ROLE_USER']);
        $this->nonBuyer->setPassword($hasher->hashPassword($this->nonBuyer, 'password123'));

        $this->admin = (new User())->setEmail('admin@review.test')->setRoles(['ROLE_ADMIN']);
        $this->admin->setPassword($hasher->hashPassword($this->admin, 'admin123'));

        $category = (new Category())->setName('Phones')->setSlug('phones');
        $this->product = (new Product())
            ->setName('Reviewable Phone')
            ->setPrice(1999.00)
            ->setStock(10)
            ->setCategory($category)
            ->setSpecs(['Brand' => 'NovaTech']);

        $this->entityManager->persist($this->buyerA);
        $this->entityManager->persist($this->buyerB);
        $this->entityManager->persist($this->nonBuyer);
        $this->entityManager->persist($this->admin);
        $this->entityManager->persist($category);
        $this->entityManager->persist($this->product);

        $this->createOrder($this->buyerA, Order::STATUS_PAID, $this->product);
        $this->createOrder($this->buyerB, Order::STATUS_DELIVERED, $this->product);
        $this->createOrder($this->nonBuyer, Order::STATUS_PENDING, $this->product);

        $this->entityManager->flush();
    }

    public function testNonPurchaserCannotSeeReviewFormOrPostReview(): void
    {
        $this->client->loginUser($this->nonBuyer);

        $this->client->request('GET', '/product/' . $this->product->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[name="review"]');
        self::assertSelectorTextContains('[data-testid="review-eligibility-notice"]', 'Only customers who purchased this product may review it.');

        $this->client->request('POST', '/product/' . $this->product->getId() . '/reviews', [
            'review' => [
                'rating' => '5',
                'comment' => 'Trying to review without confirmed purchase!',
            ],
        ]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testVerifiedBuyersCanReviewAndAverageRatingAppearsInCatalog(): void
    {
        $this->client->loginUser($this->buyerA);
        $this->client->request('GET', '/product/' . $this->product->getId());
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Submit review', [
            'review[rating]' => '5',
            'review[comment]' => 'Excellent phone, super fast display and great battery.',
        ]);

        self::assertResponseRedirects('/product/' . $this->product->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-testid="product-reviews-section"]', 'Excellent phone, super fast display and great battery.');

        $this->client->loginUser($this->buyerB);
        $this->client->request('GET', '/product/' . $this->product->getId());
        $this->client->submitForm('Submit review', [
            'review[rating]' => '4',
            'review[comment]' => 'Very solid smartphone overall, camera is sharp.',
        ]);
        self::assertResponseRedirects('/product/' . $this->product->getId());

        $this->client->request('GET', '/catalog');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(
            sprintf('[data-product-rating="%d"]', $this->product->getId()),
            '4.5'
        );
        self::assertSelectorTextContains(
            sprintf('[data-product-rating="%d"]', $this->product->getId()),
            '(2)'
        );
    }

    public function testAdminCanHideReviewAndCatalogAverageUpdates(): void
    {
        $reviewFive = (new Review())
            ->setUser($this->buyerA)
            ->setProduct($this->product)
            ->setRating(5)
            ->setComment('Five star verified purchase experience.');
        $reviewOne = (new Review())
            ->setUser($this->buyerB)
            ->setProduct($this->product)
            ->setRating(1)
            ->setComment('One star spammy review that admin will hide.');

        $this->entityManager->persist($reviewFive);
        $this->entityManager->persist($reviewOne);
        $this->entityManager->flush();

        $this->client->request('GET', '/catalog');
        self::assertSelectorTextContains(
            sprintf('[data-product-rating="%d"]', $this->product->getId()),
            '3.0'
        );

        $this->client->loginUser($this->nonBuyer);
        $this->client->request('POST', sprintf('/admin/reviews/%d/hide', $reviewOne->getId()));
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin/reviews');
        self::assertResponseIsSuccessful();

        $hideForm = $crawler->filter(sprintf('form[action="/admin/reviews/%d/hide"]', $reviewOne->getId()))->form();
        $this->client->submit($hideForm);
        self::assertResponseRedirects('/admin/reviews');

        $this->client->request('GET', '/catalog');
        self::assertSelectorTextContains(
            sprintf('[data-product-rating="%d"]', $this->product->getId()),
            '5.0'
        );
        self::assertSelectorTextContains(
            sprintf('[data-product-rating="%d"]', $this->product->getId()),
            '(1)'
        );

        $this->client->request('GET', '/product/' . $this->product->getId());
        self::assertSelectorNotExists(sprintf('[data-review-id="%d"]', $reviewOne->getId()));
        self::assertSelectorExists(sprintf('[data-review-id="%d"]', $reviewFive->getId()));
    }

    public function testInvalidReviewReturns422(): void
    {
        $this->client->loginUser($this->buyerA);
        $this->client->request('GET', '/product/' . $this->product->getId());

        $this->client->submitForm('Submit review', [
            'review[rating]' => '5',
            'review[comment]' => 'ok',
        ]);

        self::assertResponseStatusCodeSame(422);
    }

    private function createOrder(User $user, string $status, Product $product): Order
    {
        $order = (new Order())
            ->setUser($user)
            ->setStatus($status)
            ->setShippingCost(20.0)
            ->setDeliveryMethod('standard');

        $item = (new OrderItem())
            ->setProduct($product)
            ->setQuantity(1)
            ->setUnitPrice((float) $product->getPrice());
        $order->addItem($item);
        $order->setTotal((float) $product->getPrice() + 20.0);

        $this->entityManager->persist($order);

        return $order;
    }
}
