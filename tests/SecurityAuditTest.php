<?php

namespace App\Tests;

use App\Entity\Address;
use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class SecurityAuditTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private User $customerA;
    private User $customerB;
    private User $admin;
    private Category $category;
    private Product $product;
    private Address $addressB;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

        foreach ($this->entityManager->getRepository(Product::class)->findAll() as $p) {
            $this->entityManager->remove($p);
        }
        foreach ($this->entityManager->getRepository(Category::class)->findAll() as $c) {
            $this->entityManager->remove($c);
        }
        foreach ($this->entityManager->getRepository(Address::class)->findAll() as $a) {
            $this->entityManager->remove($a);
        }
        foreach ($this->entityManager->getRepository(User::class)->findAll() as $u) {
            $this->entityManager->remove($u);
        }
        $this->entityManager->flush();

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = $container->get('security.user_password_hasher');

        $this->customerA = (new User())->setEmail('customera@test.com')->setRoles(['ROLE_USER']);
        $this->customerA->setPassword($passwordHasher->hashPassword($this->customerA, 'password123'));

        $this->customerB = (new User())->setEmail('customerb@test.com')->setRoles(['ROLE_USER']);
        $this->customerB->setPassword($passwordHasher->hashPassword($this->customerB, 'password123'));

        $this->admin = (new User())->setEmail('admin@test.com')->setRoles(['ROLE_ADMIN']);
        $this->admin->setPassword($passwordHasher->hashPassword($this->admin, 'admin123'));

        $this->addressB = (new Address())
            ->setStreet('Strada B nr. 10')
            ->setCity('Bucuresti')
            ->setPhone('+40700000002');
        $this->customerB->addAddress($this->addressB);

        $this->category = (new Category())->setName('Laptops')->setSlug('laptops');
        $this->product = (new Product())
            ->setName('Laptop Pro')
            ->setPrice(4999.00)
            ->setStock(5)
            ->setCategory($this->category);

        $this->entityManager->persist($this->customerA);
        $this->entityManager->persist($this->customerB);
        $this->entityManager->persist($this->admin);
        $this->entityManager->persist($this->category);
        $this->entityManager->persist($this->product);
        $this->entityManager->flush();
    }

    public function testLoginRejectsInvalidCsrfToken(): void
    {
        $this->client->request('POST', '/login', [
            '_username' => 'customera@test.com',
            '_password' => 'password123',
            '_csrf_token' => 'invalid-csrf-token',
        ]);

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorExists('.alert-danger');
    }

    public function testRegisterRejectsInvalidCsrfToken(): void
    {
        $this->client->request('POST', '/register', [
            'registration_form' => [
                'email' => 'csrf_fail@test.com',
                'plainPassword' => 'password123',
                '_token' => 'invalid-csrf-token',
            ],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->entityManager->getRepository(User::class)->findOneBy(['email' => 'csrf_fail@test.com']));
    }

    public function testUserCannotDeleteAnotherUsersAddress(): void
    {
        $this->client->loginUser($this->customerA);

        $this->client->request('POST', sprintf('/account/addresses/%d/delete', $this->addressB->getId()), [
            '_token' => 'any-token',
        ]);

        self::assertResponseStatusCodeSame(403);
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->getRepository(Address::class)->find($this->addressB->getId()));
    }

    public function testDeleteAddressRejectsInvalidCsrfToken(): void
    {
        $this->client->loginUser($this->customerB);

        $this->client->request('POST', sprintf('/account/addresses/%d/delete', $this->addressB->getId()), [
            '_token' => 'invalid-csrf-token',
        ]);

        self::assertResponseRedirects('/account/addresses');
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->getRepository(Address::class)->find($this->addressB->getId()));
    }

    public function testAdminDeleteProductRejectsInvalidCsrfToken(): void
    {
        $this->client->loginUser($this->admin);

        $this->client->request('POST', sprintf('/admin/products/%d/delete', $this->product->getId()), [
            '_token' => 'invalid-csrf-token',
        ]);

        self::assertResponseRedirects('/admin/products');
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->getRepository(Product::class)->find($this->product->getId()));
    }

    public function testAdminDeleteCategoryRejectsInvalidCsrfToken(): void
    {
        $this->client->loginUser($this->admin);

        $this->client->request('POST', sprintf('/admin/categories/%d/delete', $this->category->getId()), [
            '_token' => 'invalid-csrf-token',
        ]);

        self::assertResponseRedirects('/admin/categories');
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->getRepository(Category::class)->find($this->category->getId()));
    }

    public function testCustomerCannotPostToAdminMutatingRoutes(): void
    {
        $this->client->loginUser($this->customerA);

        $routes = [
            '/admin/products',
            sprintf('/admin/products/%d/edit', $this->product->getId()),
            sprintf('/admin/products/%d/delete', $this->product->getId()),
            '/admin/categories',
            sprintf('/admin/categories/%d/edit', $this->category->getId()),
            sprintf('/admin/categories/%d/delete', $this->category->getId()),
        ];

        foreach ($routes as $route) {
            $this->client->request('POST', $route);
            self::assertResponseStatusCodeSame(403, sprintf('Expected 403 on POST %s', $route));
        }
    }
}
