<?php

namespace App\Controller;

use App\Entity\Product;
use App\Entity\Review;
use App\Entity\User;
use App\Form\ReviewType;
use App\Service\RecommendationService;
use App\Service\ReviewService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class ReviewController extends AbstractController
{
    #[Route('/product/{id}/reviews', name: 'app_product_review_create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function create(
        Product $product,
        Request $request,
        ReviewService $reviewService,
        RecommendationService $recommendationService,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $eligibility = $reviewService->getReviewEligibility($user, $product);
        if (!$eligibility['hasPurchased']) {
            throw $this->createAccessDeniedException('Only customers who purchased this product may review it.');
        }

        if ($eligibility['alreadyReviewed']) {
            $this->addFlash('error', 'You have already reviewed this product.');

            return $this->redirectToRoute('app_product_show', ['id' => $product->getId()]);
        }

        $review = (new Review())
            ->setProduct($product)
            ->setUser($user);

        $form = $this->createForm(ReviewType::class, $review, [
            'action' => $this->generateUrl('app_product_review_create', ['id' => $product->getId()]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $reviewService->saveReview($review);
            $this->addFlash('success', 'Thank you! Your review has been published.');

            return $this->redirectToRoute('app_product_show', ['id' => $product->getId()]);
        }

        $response = new Response(null, Response::HTTP_UNPROCESSABLE_ENTITY);

        return $this->render('catalog/show.html.twig', [
            'product' => $product,
            'frequentlyBoughtTogether' => $recommendationService->getFrequentlyBoughtTogether($product, 4),
            'similarProducts' => $recommendationService->getSimilarProducts($product, 4),
            'reviews' => $reviewService->getVisibleReviews($product),
            'ratingSummary' => $reviewService->getProductRatingSummary($product),
            'reviewEligibility' => $eligibility,
            'reviewForm' => $form,
        ], $response);
    }
}
