<?php

namespace App\Controller;

use App\Entity\CartItem;
use App\Entity\User;
use App\Repository\ProductRepository;
use App\Service\CartService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/cart', name: 'app_cart_')]
#[IsGranted('ROLE_USER')]
class CartController extends AbstractController
{
    public function __construct(
        private readonly CartService $cartService,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $items = $this->cartService->getItems($user);
        $subtotal = $this->cartService->getSubtotal($items);
        $stockWarnings = $this->cartService->getStockWarnings($items);

        return $this->render('cart/index.html.twig', [
            'items' => $items,
            'subtotal' => $subtotal,
            'total' => $subtotal,
            'stock_warnings' => $stockWarnings,
        ]);
    }

    #[Route('/items', name: 'add', methods: ['POST'])]
    public function add(Request $request, ProductRepository $productRepository): Response
    {
        if (!$this->isCsrfTokenValid('cart-add', (string) $request->request->get('_token'))) {
            $this->addFlash('cart_warning', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_cart_index');
        }

        $productId = $request->request->getInt('product_id');
        $quantity = $request->request->getInt('quantity', 1);

        $product = $productRepository->find($productId);
        if ($product === null) {
            throw $this->createNotFoundException('Product not found.');
        }

        /** @var User $user */
        $user = $this->getUser();

        $warning = $this->cartService->addItem($user, $product, $quantity);
        if ($warning !== null) {
            $this->addFlash('cart_warning', $warning);
        }

        return $this->redirectToRoute('app_cart_index');
    }

    #[Route('/items/{id}', name: 'update', methods: ['POST'])]
    public function update(CartItem $cartItem, Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($cartItem->getUser() !== $user) {
            throw $this->createAccessDeniedException('You do not have permission to update this cart item.');
        }

        if (!$this->isCsrfTokenValid('cart-update-' . $cartItem->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('cart_warning', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_cart_index');
        }

        $quantity = $request->request->getInt('quantity');
        $warning = $this->cartService->updateQuantity($cartItem, $quantity);

        if ($warning !== null) {
            $this->addFlash('cart_warning', $warning);
        }

        return $this->redirectToRoute('app_cart_index');
    }

    #[Route('/items/{id}/remove', name: 'remove', methods: ['POST'])]
    public function remove(CartItem $cartItem, Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($cartItem->getUser() !== $user) {
            throw $this->createAccessDeniedException('You do not have permission to remove this cart item.');
        }

        if (!$this->isCsrfTokenValid('cart-remove-' . $cartItem->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('cart_warning', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_cart_index');
        }

        $this->cartService->removeItem($cartItem);

        return $this->redirectToRoute('app_cart_index');
    }
}
