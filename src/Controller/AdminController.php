<?php

namespace App\Controller;

use App\Dto\SalesIntervalQuery;
use App\Repository\CategoryRepository;
use App\Repository\DiscountCodeRepository;
use App\Repository\ProductRepository;
use App\Repository\UserRepository;
use App\Service\SalesDashboardService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin', name: 'app_admin')]
#[IsGranted('ROLE_ADMIN')]
class AdminController extends AbstractController
{
    #[Route('', name: '_index', methods: ['GET'])]
    public function index(
        SalesDashboardService $salesDashboardService,
        ProductRepository $productRepository,
        CategoryRepository $categoryRepository,
        UserRepository $userRepository,
        DiscountCodeRepository $discountCodeRepository,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        SalesIntervalQuery $intervalQuery = new SalesIntervalQuery()
    ): Response {
        return $this->render('admin/index.html.twig', [
            'user' => $this->getUser(),
            'analytics' => $salesDashboardService->getAnalytics($intervalQuery),
            'productsCount' => $productRepository->count([]),
            'outOfStockCount' => $productRepository->count(['stock' => 0]),
            'categoriesCount' => $categoryRepository->count([]),
            'discountCodesCount' => $discountCodeRepository->count(['isActive' => true]),
            'usersCount' => $userRepository->count([]),
        ]);
    }
}
