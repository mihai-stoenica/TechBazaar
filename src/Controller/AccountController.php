<?php

namespace App\Controller;

use App\Entity\Address;
use App\Entity\Order;
use App\Entity\User;
use App\Form\AddressType;
use App\Repository\AddressRepository;
use App\Repository\OrderRepository;
use App\Service\OrderService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/account', name: 'app_account_')]
#[IsGranted('ROLE_USER')]
class AccountController extends AbstractController
{
    #[Route('/orders', name: 'orders', methods: ['GET'])]
    public function orders(OrderRepository $orderRepository): Response
    {
        $user = $this->getUser();

        return $this->render('account/orders.html.twig', [
            'orders' => $orderRepository->findByUser($user),
        ]);
    }

    #[Route('/orders/{id}/cancel', name: 'order_cancel', methods: ['POST'])]
    public function cancelOrder(
        Order $order,
        Request $request,
        OrderService $orderService,
    ): Response {
        $user = $this->getUser();

        if ($order->getUser() !== $user) {
            throw $this->createAccessDeniedException('You do not have permission to cancel this order.');
        }

        if (!$this->isCsrfTokenValid('cancel-order-' . $order->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_account_orders');
        }

        $wasStockDeducted = $order->isStockDeducted();

        try {
            $cancelled = $orderService->cancelOrder($order, [Order::STATUS_PENDING, Order::STATUS_PAID]);
            if ($cancelled) {
                $this->addFlash(
                    'success',
                    $wasStockDeducted
                        ? sprintf('Order %s cancelled and item stock restored.', $order->getReference())
                        : sprintf('Order %s cancelled.', $order->getReference()),
                );
            } else {
                $this->addFlash('error', sprintf('Order %s is already cancelled.', $order->getReference()));
            }
        } catch (\LogicException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_account_orders');
    }

    #[Route('/addresses', name: 'addresses', methods: ['GET', 'POST'])]
    public function addresses(
        Request $request,
        EntityManagerInterface $entityManager,
        AddressRepository $addressRepository
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $address = new Address();
        $address->setUser($user);
        $form = $this->createForm(AddressType::class, $address);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($address);
            $entityManager->flush();

            $this->addFlash('success', 'Delivery address saved successfully!');

            return $this->redirectToRoute('app_account_addresses');
        }

        $addresses = $addressRepository->findByUser($user);

        return $this->render('account/addresses.html.twig', [
            'addresses' => $addresses,
            'addressForm' => $form,
        ]);
    }

    #[Route('/addresses/{id}/delete', name: 'address_delete', methods: ['POST'])]
    public function deleteAddress(
        Address $address,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        if ($address->getUser() !== $user) {
            throw $this->createAccessDeniedException('You do not have permission to delete this address.');
        }

        if ($this->isCsrfTokenValid('delete-address-' . $address->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($address);
            $entityManager->flush();
            $this->addFlash('success', 'Delivery address removed.');
        } else {
            $this->addFlash('error', 'Invalid security token. Please try again.');
        }

        return $this->redirectToRoute('app_account_addresses');
    }
}
