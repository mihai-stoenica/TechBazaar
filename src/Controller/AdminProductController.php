<?php

namespace App\Controller;

use App\Entity\Product;
use App\Form\ProductType;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/products', name: 'app_admin_products')]
#[IsGranted('ROLE_ADMIN')]
class AdminProductController extends AbstractController
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/public/images/products')]
        private readonly string $productImagesDir,
    ) {
    }
    #[Route('', name: '', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        ProductRepository $productRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $product = new Product();
        $form = $this->createForm(ProductType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->handleImageUpload($form->get('imageFile')->getData(), $product);
            $entityManager->persist($product);
            $entityManager->flush();

            $this->addFlash('success', sprintf('Product "%s" created successfully.', $product->getName()));

            return $this->redirectToRoute('app_admin_products');
        }

        $response = new Response(
            null,
            $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK
        );

        return $this->render('admin/products.html.twig', [
            'user' => $this->getUser(),
            'products' => $productRepository->findBy([], ['id' => 'DESC']),
            'form' => $form,
            'editingProduct' => null,
        ], $response);
    }

    #[Route('/{id}/edit', name: '_edit', methods: ['GET', 'POST'])]
    public function edit(
        Product $product,
        Request $request,
        ProductRepository $productRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $form = $this->createForm(ProductType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->handleImageUpload($form->get('imageFile')->getData(), $product);
            $entityManager->flush();

            $this->addFlash('success', sprintf('Product "%s" updated successfully.', $product->getName()));

            return $this->redirectToRoute('app_admin_products');
        }

        $response = new Response(
            null,
            $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK
        );

        return $this->render('admin/products.html.twig', [
            'user' => $this->getUser(),
            'products' => $productRepository->findBy([], ['id' => 'DESC']),
            'form' => $form,
            'editingProduct' => $product,
        ], $response);
    }

    #[Route('/{id}/delete', name: '_delete', methods: ['POST'])]
    public function delete(
        Product $product,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        if ($this->isCsrfTokenValid('delete-product-' . $product->getId(), (string) $request->request->get('_token'))) {
            $name = $product->getName();
            $entityManager->remove($product);
            $entityManager->flush();

            $this->addFlash('success', sprintf('Product "%s" deleted.', $name));
        } else {
            $this->addFlash('error', 'Invalid security token. Please try again.');
        }

        return $this->redirectToRoute('app_admin_products');
    }

    private function handleImageUpload(mixed $uploadedFile, Product $product): void
    {
        if ($uploadedFile instanceof UploadedFile) {
            if (!is_dir($this->productImagesDir)) {
                mkdir($this->productImagesDir, 0775, true);
            }

            $extension = $uploadedFile->guessExtension() ?: 'png';
            $filename = sprintf('product-%s.%s', bin2hex(random_bytes(8)), $extension);
            $uploadedFile->move($this->productImagesDir, $filename);
            $product->setImagePath('images/products/' . $filename);

            return;
        }

        if ($product->getImagePath() === null && $product->getCategory()?->getSlug() !== null) {
            $slug = $product->getCategory()->getSlug();
            foreach (['jpg', 'png', 'webp'] as $ext) {
                $defaultFile = $slug . '.' . $ext;
                if (is_file($this->productImagesDir . '/' . $defaultFile)) {
                    $product->setImagePath('images/products/' . $defaultFile);
                    break;
                }
            }
        }
    }
}
