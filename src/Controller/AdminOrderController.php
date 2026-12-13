<?php

namespace App\Controller;

use App\Entity\Order;
use App\Exception\InsufficientStockException;
use App\Repository\OrderRepository;
use App\Service\OrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/orders', name: 'app_admin_orders')]
#[IsGranted('ROLE_ADMIN')]
class AdminOrderController extends AbstractController
{
    #[Route('', name: '', methods: ['GET'])]
    public function index(
        Request $request,
        OrderRepository $orderRepository,
        OrderService $orderService,
    ): Response {
        $statusFilter = $request->query->get('status');
        $activeStatus = is_string($statusFilter) && in_array($statusFilter, Order::STATUSES, true)
            ? $statusFilter
            : null;

        $orders = $orderRepository->findAllForAdmin($activeStatus);
        $allowedTransitions = [];
        foreach ($orders as $order) {
            if ($order->getId() !== null) {
                $allowedTransitions[$order->getId()] = $orderService->getAllowedTransitions($order);
            }
        }

        return $this->render('admin/orders.html.twig', [
            'user' => $this->getUser(),
            'orders' => $orders,
            'allowedTransitions' => $allowedTransitions,
            'statuses' => Order::STATUSES,
            'activeStatus' => $activeStatus,
        ]);
    }

    #[Route('/{id}/status', name: '_status', methods: ['POST'])]
    public function updateStatus(
        Order $order,
        Request $request,
        OrderService $orderService,
    ): Response {
        if (!$this->isCsrfTokenValid('admin-order-status-' . $order->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_admin_orders');
        }

        $newStatus = trim((string) $request->request->get('status', ''));
        $wasStockDeducted = $order->isStockDeducted();

        try {
            $orderService->updateStatus($order, $newStatus);

            if ($newStatus === Order::STATUS_CANCELLED && $wasStockDeducted) {
                $this->addFlash('success', sprintf('Order %s cancelled and stock restored.', $order->getReference()));
            } elseif ($newStatus === Order::STATUS_PAID && !$wasStockDeducted) {
                $this->addFlash('success', sprintf('Order %s marked as Paid and stock decremented.', $order->getReference()));
            } else {
                $this->addFlash('success', sprintf('Order %s updated to %s.', $order->getReference(), $newStatus));
            }
        } catch (InsufficientStockException|\InvalidArgumentException|\LogicException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_admin_orders');
    }
}
