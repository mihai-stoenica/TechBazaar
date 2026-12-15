<?php

namespace App\Controller;

use App\Dto\CatalogFilterQuery;
use App\Entity\Review;
use App\Entity\User;
use App\Form\ReviewType;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use App\Service\RecommendationService;
use App\Service\ReviewService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

class CatalogController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    #[Route('/catalog', name: 'app_catalog')]
    public function index(
        ProductRepository $productRepository,
        CategoryRepository $categoryRepository,
        ReviewService $reviewService,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        CatalogFilterQuery $filterQuery = new CatalogFilterQuery(),
    ): Response {
        $categories = $categoryRepository->findAll();
        $pagination = $productRepository->findPaginatedByCatalogQuery($filterQuery, 12);
        $products = $pagination['products'];

        return $this->render('catalog/index.html.twig', [
            'categories' => $categories,
            'active_category' => $filterQuery->getCategoryId(),
            'products' => $products,
            'search_query' => $filterQuery->getSearchQuery(),
            'catalog_filters' => $filterQuery,
            'total_items' => $pagination['totalItems'],
            'total_pages' => $pagination['totalPages'],
            'current_page' => $pagination['currentPage'],
            'rating_summaries' => $reviewService->getRatingSummariesForProducts($products),
        ]);
    }

    #[Route('/product/{id}', name: 'app_product_show')]
    public function show(
        int $id,
        ProductRepository $productRepository,
        RecommendationService $recommendationService,
        ReviewService $reviewService,
    ): Response {
        $product = $productRepository->find($id);

        if (!$product) {
            throw $this->createNotFoundException('Product not found');
        }

        $currentUser = $this->getUser();
        $user = $currentUser instanceof User ? $currentUser : null;
        $eligibility = $reviewService->getReviewEligibility($user, $product);

        $reviewForm = null;
        if ($eligibility['canReview']) {
            $reviewForm = $this->createForm(ReviewType::class, new Review(), [
                'action' => $this->generateUrl('app_product_review_create', ['id' => $product->getId()]),
            ]);
        }

        return $this->render('catalog/show.html.twig', [
            'product' => $product,
            'frequentlyBoughtTogether' => $recommendationService->getFrequentlyBoughtTogether($product, 4),
            'similarProducts' => $recommendationService->getSimilarProducts($product, 4),
            'reviews' => $reviewService->getVisibleReviews($product),
            'ratingSummary' => $reviewService->getProductRatingSummary($product),
            'reviewEligibility' => $eligibility,
            'reviewForm' => $reviewForm,
        ]);
    }
}
