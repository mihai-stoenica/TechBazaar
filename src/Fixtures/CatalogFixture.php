<?php

namespace App\Fixtures;

use App\Entity\Category;
use App\Entity\Product;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class CatalogFixture extends Fixture
{
    public const PRODUCT_REF_PREFIX = 'catalog_product_';

    public function load(ObjectManager $manager): void
    {
        $categoriesData = ['Phones', 'Laptops', 'Accessories', 'Smart home', 'Audio'];
        $categories = [];

        foreach ($categoriesData as $catName) {
            $category = new Category();
            $category->setName($catName);
            $category->setSlug(strtolower(str_replace(' ', '-', $catName)));
            $manager->persist($category);
            $categories[$catName] = $category;
        }

        $productsData = [
            [
                'name' => 'Phone model A',
                'price' => 1299.00,
                'stock' => 10,
                'category' => 'Phones',
                'specs' => ['Brand' => 'NovaTech', 'Display' => '6.1 in', 'RAM' => '8 GB', 'Storage' => '128 GB', 'Connectivity' => '5G'],
            ],
            [
                'name' => 'Phone model B',
                'price' => 1449.00,
                'stock' => 5,
                'category' => 'Phones',
                'specs' => ['Brand' => 'NovaTech', 'Display' => '6.1 in', 'RAM' => '8 GB', 'Storage' => '256 GB', 'Connectivity' => '5G'],
            ],
            [
                'name' => 'Phone model C',
                'price' => 1599.00,
                'stock' => 2,
                'category' => 'Phones',
                'specs' => ['Brand' => 'ApexMobile', 'Display' => '6.4 in', 'RAM' => '8 GB', 'Storage' => '128 GB', 'Connectivity' => '5G'],
            ],
            [
                'name' => 'Phone model D',
                'price' => 1749.00,
                'stock' => 8,
                'category' => 'Phones',
                'specs' => ['Brand' => 'ApexMobile', 'Display' => '6.5 in', 'RAM' => '12 GB', 'Storage' => '256 GB', 'Connectivity' => '5G'],
            ],
            [
                'name' => 'Phone model E',
                'price' => 1699.00,
                'stock' => 15,
                'category' => 'Phones',
                'specs' => ['Brand' => 'NovaTech', 'Display' => '6.5 in', 'RAM' => '12 GB', 'Storage' => '256 GB', 'Connectivity' => '5G'],
            ],
            [
                'name' => 'Phone model F',
                'price' => 1849.00,
                'stock' => 3,
                'category' => 'Phones',
                'specs' => ['Brand' => 'ApexMobile', 'Display' => '6.7 in', 'RAM' => '12 GB', 'Storage' => '512 GB', 'Connectivity' => '5G'],
            ],
            [
                'name' => 'Phone model G',
                'price' => 1999.00,
                'stock' => 7,
                'category' => 'Phones',
                'specs' => ['Brand' => 'NovaTech', 'Display' => '6.7 in', 'RAM' => '16 GB', 'Storage' => '512 GB', 'Connectivity' => '5G'],
            ],
            [
                'name' => 'Phone model H',
                'price' => 2149.00,
                'stock' => 0,
                'category' => 'Phones',
                'specs' => ['Brand' => 'NovaTech', 'Display' => '6.8 in', 'RAM' => '16 GB', 'Storage' => '1 TB', 'Connectivity' => '5G'],
            ],
            [
                'name' => 'Ultrabook Pro 14',
                'price' => 4499.00,
                'stock' => 4,
                'category' => 'Laptops',
                'specs' => ['Brand' => 'NovaTech', 'Display' => '14 in OLED', 'RAM' => '16 GB', 'Storage' => '512 GB', 'Weight' => '1.2 kg'],
            ],
            [
                'name' => 'Gaming Laptop X',
                'price' => 6299.00,
                'stock' => 2,
                'category' => 'Laptops',
                'specs' => ['Brand' => 'ApexCompute', 'Display' => '16 in 165Hz', 'RAM' => '32 GB', 'Storage' => '1 TB', 'GPU' => 'RTX 4070'],
            ],
            [
                'name' => 'USB-C Fast Charger 65W',
                'price' => 149.00,
                'stock' => 30,
                'category' => 'Accessories',
                'specs' => ['Brand' => 'NovaTech', 'Power' => '65W GaN', 'Ports' => '2x USB-C, 1x USB-A'],
            ],
            [
                'name' => 'Wireless MagSafe Stand',
                'price' => 199.00,
                'stock' => 18,
                'category' => 'Accessories',
                'specs' => ['Brand' => 'NovaTech', 'Power' => '15W Qi2', 'Connectivity' => 'USB-C'],
            ],
            [
                'name' => 'Wireless ANC Earbuds',
                'price' => 499.00,
                'stock' => 25,
                'category' => 'Audio',
                'specs' => ['Brand' => 'NovaTech', 'Connectivity' => 'Bluetooth 5.3', 'Battery' => '32 hours', 'ANC' => 'Active'],
            ],
            [
                'name' => 'Studio Over-Ear Headphones',
                'price' => 899.00,
                'stock' => 9,
                'category' => 'Audio',
                'specs' => ['Brand' => 'NovaTech', 'Connectivity' => 'Bluetooth 5.3', 'Battery' => '45 hours', 'ANC' => 'Active'],
            ],
            [
                'name' => 'Smart Hub Speaker',
                'price' => 349.00,
                'stock' => 12,
                'category' => 'Smart home',
                'specs' => ['Brand' => 'NovaTech', 'Connectivity' => 'Wi-Fi & Bluetooth 5.3', 'Voice' => 'Built-in Assistant'],
            ],
            [
                'name' => 'Smart Wi-Fi Plug Duo',
                'price' => 129.00,
                'stock' => 40,
                'category' => 'Smart home',
                'specs' => ['Brand' => 'NovaTech', 'Connectivity' => 'Wi-Fi 2.4GHz', 'Energy Monitor' => 'Yes'],
            ],
        ];

        $totalProducts = count($productsData);
        foreach ($productsData as $index => $data) {
            $daysAgo = ($totalProducts - $index) * 2;
            $product = new Product();
            $product->setName($data['name']);
            $product->setPrice($data['price']);
            $product->setStock($data['stock']);
            $category = $categories[$data['category']];
            $product->setCategory($category);
            $product->setImagePath('images/products/' . $category->getSlug() . '.jpg');
            $product->setSpecs($data['specs']);
            $product->setCreatedAt(new \DateTimeImmutable(sprintf('-%d days 10:00:00', $daysAgo)));

            $manager->persist($product);
            $this->addReference(self::PRODUCT_REF_PREFIX . $data['name'], $product);
        }

        $manager->flush();
    }
}
