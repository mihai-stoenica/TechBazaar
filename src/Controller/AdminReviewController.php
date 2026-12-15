<?php

namespace App\Controller;

use App\Entity\Review;
use App\Repository\ReviewRepository;
use App\Service\ReviewService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/reviews', name: 'app_admin_reviews')]
#[IsGranted('ROLE_ADMIN')]
class AdminReviewController extends AbstractController
{
    #[Route('', name: '', methods: ['GET'])]
    public function index(Request $request, ReviewRepository $reviewRepository): Response
    {
        $filter = $request->query->getString('filter', 'all');
        if (!in_array($filter, ['all', 'visible', 'hidden'], true)) {
            $filter = 'all';
        }

        return $this->render('admin/reviews.html.twig', [
            'user' => $this->getUser(),
            'reviews' => $reviewRepository->findAllForAdmin($filter === 'all' ? null : $filter),
            'activeFilter' => $filter,
            'totalCount' => $reviewRepository->count([]),
            'visibleCount' => $reviewRepository->count(['isHidden' => false]),
            'hiddenCount' => $reviewRepository->count(['isHidden' => true]),
        ]);
    }

    #[Route('/{id}/hide', name: '_hide', methods: ['POST'])]
    public function hide(Review $review, Request $request, ReviewService $reviewService): Response
    {
        if (!$this->isCsrfTokenValid('moderate-review-' . $review->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');
        } else {
            $reviewService->setHidden($review, true);
            $this->addFlash('success', 'Review has been hidden from the store.');
        }

        if ($request->request->getBoolean('return_to_product') && $review->getProduct()?->getId() !== null) {
            return $this->redirectToRoute('app_product_show', ['id' => $review->getProduct()->getId()]);
        }

        return $this->redirectToRoute('app_admin_reviews');
    }

    #[Route('/{id}/unhide', name: '_unhide', methods: ['POST'])]
    public function unhide(Review $review, Request $request, ReviewService $reviewService): Response
    {
        if (!$this->isCsrfTokenValid('moderate-review-' . $review->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');
        } else {
            $reviewService->setHidden($review, false);
            $this->addFlash('success', 'Review is now visible again.');
        }

        return $this->redirectToRoute('app_admin_reviews');
    }
}
