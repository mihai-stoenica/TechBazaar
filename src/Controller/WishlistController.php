<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\WishlistItem;
use App\Repository\ProductRepository;
use App\Service\WishlistService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/wishlist', name: 'app_wishlist_')]
#[IsGranted('ROLE_USER')]
class WishlistController extends AbstractController
{
    public function __construct(
        private readonly WishlistService $wishlistService,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('wishlist/index.html.twig', [
            'items' => $this->wishlistService->getItems($user),
        ]);
    }

    #[Route('/toggle', name: 'toggle', methods: ['POST'])]
    public function toggle(Request $request, ProductRepository $productRepository): Response
    {
        if (!$this->isCsrfTokenValid('wishlist-toggle', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_wishlist_index');
        }

        $productId = $request->request->getInt('product_id');
        $product = $productRepository->find($productId);
        if ($product === null) {
            throw $this->createNotFoundException('Product not found.');
        }

        /** @var User $user */
        $user = $this->getUser();
        $added = $this->wishlistService->toggle($user, $product);

        $this->addFlash(
            'success',
            $added
                ? sprintf('"%s" added to your wishlist.', $product->getName())
                : sprintf('"%s" removed from your wishlist.', $product->getName())
        );

        $referer = $request->headers->get('referer');
        if (is_string($referer) && $referer !== '' && parse_url($referer, PHP_URL_HOST) === $request->getHost()) {
            return $this->redirect($referer);
        }

        return $this->redirectToRoute('app_product_show', ['id' => $product->getId()]);
    }

    #[Route('/items/{id}/remove', name: 'remove', methods: ['POST'])]
    public function remove(WishlistItem $wishlistItem, Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($wishlistItem->getUser() !== $user) {
            throw $this->createAccessDeniedException('You do not have permission to remove this wishlist item.');
        }

        if (!$this->isCsrfTokenValid('wishlist-remove-' . $wishlistItem->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_wishlist_index');
        }

        $productName = $wishlistItem->getProduct()?->getName() ?? 'Item';
        $this->wishlistService->removeItem($wishlistItem);
        $this->addFlash('success', sprintf('"%s" removed from your wishlist.', $productName));

        return $this->redirectToRoute('app_wishlist_index');
    }

    #[Route('/items/{id}/move-to-cart', name: 'move_to_cart', methods: ['POST'])]
    public function moveToCart(WishlistItem $wishlistItem, Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($wishlistItem->getUser() !== $user) {
            throw $this->createAccessDeniedException('You do not have permission to move this wishlist item.');
        }

        if (!$this->isCsrfTokenValid('wishlist-move-' . $wishlistItem->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_wishlist_index');
        }

        $productName = $wishlistItem->getProduct()?->getName() ?? 'Item';
        $warning = $this->wishlistService->moveToCart($wishlistItem);

        if ($warning !== null) {
            $this->addFlash('error', $warning);

            return $this->redirectToRoute('app_wishlist_index');
        }

        $this->addFlash('success', sprintf('"%s" moved to your shopping cart.', $productName));

        return $this->redirectToRoute('app_cart_index');
    }
}
