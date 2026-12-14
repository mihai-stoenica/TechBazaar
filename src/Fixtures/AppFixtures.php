<?php

namespace App\Fixtures;

use App\Entity\Address;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\Review;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture implements DependentFixtureInterface
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher
    ) {
    }

    public function getDependencies(): array
    {
        return [
            CatalogFixture::class,
        ];
    }

    public function load(ObjectManager $manager): void
    {
        $customer = new User();
        $customer->setEmail('customer@techbazaar.com');
        $customer->setRoles(['ROLE_USER']);
        $customer->setPassword(
            $this->passwordHasher->hashPassword($customer, 'customer123')
        );

        $customerAddress = new Address();
        $customerAddress->setStreet('Strada Mihai Eminescu nr. 42');
        $customerAddress->setCity('Bucuresti');
        $customerAddress->setPhone('+40721000111');
        $customer->addAddress($customerAddress);

        $manager->persist($customer);

        $secondBuyer = new User();
        $secondBuyer->setEmail('alex.popescu@techbazaar.com');
        $secondBuyer->setRoles(['ROLE_USER']);
        $secondBuyer->setPassword(
            $this->passwordHasher->hashPassword($secondBuyer, 'customer123')
        );

        $secondAddress = new Address();
        $secondAddress->setStreet('Calea Dorobantilor nr. 18');
        $secondAddress->setCity('Cluj-Napoca');
        $secondAddress->setPhone('+40723000333');
        $secondBuyer->addAddress($secondAddress);

        $manager->persist($secondBuyer);

        $admin = new User();
        $admin->setEmail('admin@techbazaar.com');
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setPassword(
            $this->passwordHasher->hashPassword($admin, 'admin123')
        );

        $adminAddress = new Address();
        $adminAddress->setStreet('Bulevardul Unirii nr. 1');
        $adminAddress->setCity('Cluj-Napoca');
        $adminAddress->setPhone('+40722000222');
        $admin->addAddress($adminAddress);

        $manager->persist($admin);

        $sampleOrders = [
            [
                'buyer' => $customer,
                'address' => $customerAddress,
                'offset' => '-45 days 14:20:00',
                'status' => Order::STATUS_DELIVERED,
                'shipping' => 20.00,
                'items' => [
                    ['Gaming Laptop X', 1],
                    ['Wireless ANC Earbuds', 2],
                ],
            ],
            [
                'buyer' => $secondBuyer,
                'address' => $secondAddress,
                'offset' => '-22 days 11:15:00',
                'status' => Order::STATUS_DELIVERED,
                'shipping' => 20.00,
                'items' => [
                    ['Ultrabook Pro 14', 1],
                    ['USB-C Fast Charger 65W', 1],
                    ['Smart Hub Speaker', 1],
                ],
            ],
            [
                'buyer' => $secondBuyer,
                'address' => $secondAddress,
                'offset' => '-12 days 16:40:00',
                'status' => Order::STATUS_DELIVERED,
                'shipping' => 20.00,
                'items' => [
                    ['Phone model A', 2],
                    ['Wireless ANC Earbuds', 2],
                    ['USB-C Fast Charger 65W', 1],
                ],
            ],
            [
                'buyer' => $customer,
                'address' => $customerAddress,
                'offset' => '-9 days 10:05:00',
                'status' => Order::STATUS_SHIPPED,
                'shipping' => 35.00,
                'items' => [
                    ['Phone model D', 1],
                    ['Smart Hub Speaker', 2],
                ],
            ],
            [
                'buyer' => $customer,
                'address' => $customerAddress,
                'offset' => '-5 days 18:30:00',
                'status' => Order::STATUS_SHIPPED,
                'shipping' => 20.00,
                'items' => [
                    ['Wireless ANC Earbuds', 3],
                    ['Phone model B', 1],
                ],
            ],
            [
                'buyer' => $secondBuyer,
                'address' => $secondAddress,
                'offset' => '-3 days 13:10:00',
                'status' => Order::STATUS_PAID,
                'shipping' => 20.00,
                'items' => [
                    ['Phone model G', 1],
                    ['Wireless MagSafe Stand', 1],
                    ['Smart Hub Speaker', 1],
                ],
            ],
            [
                'buyer' => $customer,
                'address' => $customerAddress,
                'offset' => '-1 day 15:45:00',
                'status' => Order::STATUS_PAID,
                'shipping' => 35.00,
                'items' => [
                    ['Ultrabook Pro 14', 1],
                    ['Wireless ANC Earbuds', 1],
                    ['USB-C Fast Charger 65W', 1],
                ],
            ],
            [
                'buyer' => $customer,
                'address' => $customerAddress,
                'offset' => 'today 09:30:00',
                'status' => Order::STATUS_PAID,
                'shipping' => 20.00,
                'items' => [
                    ['Phone model A', 1],
                    ['Wireless ANC Earbuds', 1],
                    ['Smart Hub Speaker', 2],
                ],
            ],
            [
                'buyer' => $customer,
                'address' => $customerAddress,
                'offset' => 'today 10:15:00',
                'status' => Order::STATUS_PENDING,
                'shipping' => 20.00,
                'items' => [
                    ['Gaming Laptop X', 2],
                ],
            ],
            [
                'buyer' => $customer,
                'address' => $customerAddress,
                'offset' => '-2 days 12:00:00',
                'status' => Order::STATUS_CANCELLED,
                'shipping' => 20.00,
                'items' => [
                    ['Phone model F', 3],
                ],
            ],
        ];

        foreach ($sampleOrders as $orderData) {
            $order = new Order();
            $order->setUser($orderData['buyer']);
            $order->setAddress($orderData['address']);
            $order->setStatus($orderData['status']);
            $order->setShippingCost($orderData['shipping']);
            $order->setDeliveryMethod($orderData['shipping'] > 20.0 ? 'express' : 'standard');
            $order->setCreatedAt(new \DateTimeImmutable($orderData['offset']));

            $subtotal = 0.0;
            foreach ($orderData['items'] as [$productName, $qty]) {
                /** @var Product $product */
                $product = $this->getReference(CatalogFixture::PRODUCT_REF_PREFIX . $productName, Product::class);
                $item = new OrderItem();
                $item->setProduct($product);
                $item->setQuantity($qty);
                $item->setUnitPrice((float) $product->getPrice());
                $order->addItem($item);
                $subtotal += $item->getLineTotal();
            }

            $order->setTotal(round($subtotal + $orderData['shipping'], 2));
            $manager->persist($order);
        }

        $sampleReviews = [
            [
                'user' => $customer,
                'product' => 'Phone model A',
                'rating' => 5,
                'comment' => 'Crisp OLED screen, smooth 5G speed, and battery easily lasts all day.',
                'offset' => '-1 day 11:00:00',
            ],
            [
                'user' => $secondBuyer,
                'product' => 'Phone model A',
                'rating' => 4,
                'comment' => 'Great value for the specs, fast delivery and solid camera performance.',
                'offset' => '-10 days 18:20:00',
            ],
            [
                'user' => $secondBuyer,
                'product' => 'Wireless ANC Earbuds',
                'rating' => 5,
                'comment' => 'Active noise cancellation is impressive on commutes and battery life is top-notch.',
                'offset' => '-8 days 09:45:00',
            ],
            [
                'user' => $secondBuyer,
                'product' => 'Ultrabook Pro 14',
                'rating' => 5,
                'comment' => 'Lightweight, silent, and the 14-inch OLED panel looks stunning.',
                'offset' => '-18 days 14:10:00',
            ],
            [
                'user' => $secondBuyer,
                'product' => 'Smart Hub Speaker',
                'rating' => 4,
                'comment' => 'Clear room-filling sound and pairs quickly over Wi-Fi and Bluetooth.',
                'offset' => '-2 days 19:00:00',
            ],
        ];

        foreach ($sampleReviews as $reviewData) {
            /** @var Product $product */
            $product = $this->getReference(CatalogFixture::PRODUCT_REF_PREFIX . $reviewData['product'], Product::class);

            $review = (new Review())
                ->setUser($reviewData['user'])
                ->setProduct($product)
                ->setRating($reviewData['rating'])
                ->setComment($reviewData['comment'])
                ->setCreatedAt(new \DateTimeImmutable($reviewData['offset']));

            $manager->persist($review);
        }

        $manager->flush();
    }
}
