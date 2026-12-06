<?php

namespace App\Tests;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AdminCrudTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private User $customer;
    private User $admin;
    private Category $category;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

        foreach ($this->entityManager->getRepository(Product::class)->findAll() as $product) {
            $this->entityManager->remove($product);
        }
        foreach ($this->entityManager->getRepository(Category::class)->findAll() as $category) {
            $this->entityManager->remove($category);
        }
        foreach ($this->entityManager->getRepository(User::class)->findAll() as $user) {
            $this->entityManager->remove($user);
        }
        $this->entityManager->flush();

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = $container->get('security.user_password_hasher');

        $this->customer = (new User())->setEmail('customer@test.com');
        $this->customer->setRoles(['ROLE_USER']);
        $this->customer->setPassword($passwordHasher->hashPassword($this->customer, 'customer123'));
        $this->entityManager->persist($this->customer);

        $this->admin = (new User())->setEmail('admin@test.com');
        $this->admin->setRoles(['ROLE_ADMIN']);
        $this->admin->setPassword($passwordHasher->hashPassword($this->admin, 'admin123'));
        $this->entityManager->persist($this->admin);

        $this->category = (new Category())->setName('Phones')->setSlug('phones');
        $this->entityManager->persist($this->category);

        $this->entityManager->flush();
    }

    public function testCustomerIsDeniedOnAdminCrudRoutes(): void
    {
        $this->client->loginUser($this->customer);

        $this->client->request('GET', '/admin/products');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/admin/categories');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCanCreateEditAndDeleteProduct(): void
    {
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/admin/products');
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Create', [
            'product[name]' => 'TechPhone X',
            'product[category]' => $this->category->getId(),
            'product[price]' => '2499.99',
            'product[stock]' => '15',
            'product[specs]' => '{"Display": "6.5 in", "RAM": "12 GB"}',
        ]);

        self::assertResponseRedirects('/admin/products');
        $this->client->followRedirect();
        self::assertSelectorTextContains('table', 'TechPhone X');

        $product = $this->entityManager->getRepository(Product::class)->findOneBy(['name' => 'TechPhone X']);
        self::assertNotNull($product);
        self::assertSame(15, $product->getStock());
        self::assertEquals(['Display' => '6.5 in', 'RAM' => '12 GB'], $product->getSpecs());

        $this->client->request('GET', '/admin/products/' . $product->getId() . '/edit');
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Save', [
            'product[name]' => 'TechPhone X Pro',
            'product[category]' => $this->category->getId(),
            'product[price]' => '2999.00',
            'product[stock]' => '8',
            'product[specs]' => '{"Display": "6.7 in"}',
        ]);

        self::assertResponseRedirects('/admin/products');
        $this->client->followRedirect();
        self::assertSelectorTextContains('table', 'TechPhone X Pro');

        $crawler = $this->client->getCrawler();
        $deleteForm = $crawler->filter(sprintf('form[action="/admin/products/%d/delete"]', $product->getId()))->form();
        $this->client->submit($deleteForm);

        self::assertResponseRedirects('/admin/products');
        $this->entityManager->clear();
        self::assertNull($this->entityManager->getRepository(Product::class)->find($product->getId()));
    }

    public function testProductValidationRejectsInvalidInput(): void
    {
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/admin/products');
        $this->client->submitForm('Create', [
            'product[name]' => '',
            'product[category]' => $this->category->getId(),
            'product[price]' => '-10',
            'product[stock]' => '-1',
            'product[specs]' => 'not-valid-json',
        ]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testAdminCanCreateEditAndGuardDeleteCategory(): void
    {
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/admin/categories');
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Create', [
            'category[name]' => 'Smart Watches',
            'category[slug]' => '',
        ]);

        self::assertResponseRedirects('/admin/categories');
        $this->client->followRedirect();
        self::assertSelectorTextContains('table', 'Smart Watches');
        self::assertSelectorTextContains('table', 'smart-watches');

        $newCategory = $this->entityManager->getRepository(Category::class)->findOneBy(['slug' => 'smart-watches']);
        self::assertNotNull($newCategory);

        $this->client->request('GET', '/admin/categories/' . $newCategory->getId() . '/edit');
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Save', [
            'category[name]' => 'Wearables',
            'category[slug]' => 'wearables',
        ]);

        self::assertResponseRedirects('/admin/categories');
        $this->client->followRedirect();
        self::assertSelectorTextContains('table', 'Wearables');

        $crawler = $this->client->getCrawler();
        $deleteForm = $crawler->filter(sprintf('form[action="/admin/categories/%d/delete"]', $newCategory->getId()))->form();
        $this->client->submit($deleteForm);

        self::assertResponseRedirects('/admin/categories');
        $this->entityManager->clear();
        self::assertNull($this->entityManager->getRepository(Category::class)->find($newCategory->getId()));
    }

    public function testCannotDeleteCategoryWithProducts(): void
    {
        $product = (new Product())
            ->setName('Existing Phone')
            ->setPrice(1000.0)
            ->setStock(3)
            ->setCategory($this->category);
        $this->entityManager->persist($product);
        $this->entityManager->flush();

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin/categories');
        $deleteForm = $crawler->filter(sprintf('form[action="/admin/categories/%d/delete"]', $this->category->getId()))->form();
        $this->client->submit($deleteForm);

        self::assertResponseRedirects('/admin/categories');
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->getRepository(Category::class)->find($this->category->getId()));
    }
}
