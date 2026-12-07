<?php

namespace App\Controller;

use App\Entity\Address;
use App\Entity\Order;
use App\Entity\User;
use App\Form\AddressType;
use App\Repository\AddressRepository;
use App\Service\CartService;
use App\Service\CheckoutService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/checkout')]
#[IsGranted('ROLE_USER')]
class CheckoutController extends AbstractController
{
    private const SESSION_ADDRESS_KEY = 'checkout.address_id';
    private const SESSION_DELIVERY_KEY = 'checkout.delivery_method';

    public function __construct(
        private readonly CartService $cartService,
        private readonly CheckoutService $checkoutService,
        private readonly AddressRepository $addressRepository,
    ) {
    }

    #[Route('', name: 'app_checkout', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $items = $this->cartService->getItems($user);
        if ($items === []) {
            $this->addFlash('cart_warning', 'Your shopping cart is empty.');

            return $this->redirectToRoute('app_cart_index');
        }

        $stockWarnings = $this->cartService->getStockWarnings($items);
        if ($stockWarnings !== []) {
            foreach ($stockWarnings as $warning) {
                $this->addFlash('cart_warning', $warning);
            }

            return $this->redirectToRoute('app_cart_index');
        }

        $subtotal = $this->cartService->getSubtotal($items);
        $step = $request->query->getInt('step', 1);
        $session = $request->getSession();

        if ($step === 2) {
            return $this->handleDeliveryStep($request, $user, $items, $subtotal);
        }

        if ($step === 3) {
            return $this->handleSummaryStep($request, $user, $items, $subtotal);
        }

        return $this->handleAddressStep($request, $entityManager, $user, $items, $subtotal, $session->get(self::SESSION_ADDRESS_KEY));
    }

    #[Route('/pay', name: 'app_checkout_pay', methods: ['POST'])]
    public function pay(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('checkout-pay', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_checkout', ['step' => 3]);
        }

        /** @var User $user */
        $user = $this->getUser();
        $session = $request->getSession();

        $address = $this->resolveSelectedAddress($user, $session->get(self::SESSION_ADDRESS_KEY));
        if ($address === null) {
            $this->addFlash('error', 'Please select a delivery address.');

            return $this->redirectToRoute('app_checkout', ['step' => 1]);
        }

        $deliveryKey = $session->get(self::SESSION_DELIVERY_KEY);
        if (!is_string($deliveryKey) || $this->checkoutService->getDeliveryMethod($deliveryKey) === null) {
            $this->addFlash('error', 'Please select a delivery method.');

            return $this->redirectToRoute('app_checkout', ['step' => 2]);
        }

        try {
            $order = $this->checkoutService->createPendingOrder($user, $address, $deliveryKey);
        } catch (\LogicException $e) {
            $this->addFlash('cart_warning', $e->getMessage());

            return $this->redirectToRoute('app_cart_index');
        }

        $session->remove(self::SESSION_ADDRESS_KEY);
        $session->remove(self::SESSION_DELIVERY_KEY);

        // Step 4 (Stripe Checkout redirect) plugs in right here in A6.
        return $this->redirectToRoute('app_checkout_pending', ['id' => $order->getId()]);
    }

    #[Route('/pending/{id}', name: 'app_checkout_pending', methods: ['GET'])]
    public function pending(Order $order): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($order->getUser() !== $user) {
            throw $this->createAccessDeniedException('You do not have permission to view this order.');
        }

        return $this->render('checkout/pending.html.twig', [
            'order' => $order,
            'delivery_method' => $this->checkoutService->getDeliveryMethod($order->getDeliveryMethod()),
        ]);
    }

    /**
     * @param \App\Entity\CartItem[] $items
     */
    private function handleAddressStep(
        Request $request,
        EntityManagerInterface $entityManager,
        User $user,
        array $items,
        float $subtotal,
        mixed $selectedAddressId,
    ): Response {
        $session = $request->getSession();
        $addresses = $this->addressRepository->findByUser($user);

        $newAddress = (new Address())->setUser($user);
        $addressForm = $this->createForm(AddressType::class, $newAddress);
        $addressForm->handleRequest($request);

        if ($addressForm->isSubmitted() && $addressForm->isValid()) {
            $entityManager->persist($newAddress);
            $entityManager->flush();

            $session->set(self::SESSION_ADDRESS_KEY, $newAddress->getId());

            return $this->redirectToRoute('app_checkout', ['step' => 2]);
        }

        if ($request->isMethod('POST') && !$addressForm->isSubmitted()) {
            if (!$this->isCsrfTokenValid('checkout-address', (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Invalid security token. Please try again.');

                return $this->redirectToRoute('app_checkout', ['step' => 1]);
            }

            $chosenId = $request->request->getInt('address_id');
            $chosen = $this->resolveSelectedAddress($user, $chosenId);

            if ($chosen === null) {
                $this->addFlash('error', 'Please select a valid delivery address.');

                return $this->redirectToRoute('app_checkout', ['step' => 1]);
            }

            $session->set(self::SESSION_ADDRESS_KEY, $chosen->getId());

            return $this->redirectToRoute('app_checkout', ['step' => 2]);
        }

        if ($selectedAddressId === null && $addresses !== []) {
            $selectedAddressId = $addresses[0]->getId();
        }

        $deliveryMethod = $this->checkoutService->getDeliveryMethod($session->get(self::SESSION_DELIVERY_KEY));

        return $this->render('checkout/address.html.twig', [
            'step' => 1,
            'addresses' => $addresses,
            'selected_address_id' => $selectedAddressId,
            'addressForm' => $addressForm,
            'items' => $items,
            'subtotal' => $subtotal,
            'shipping' => $deliveryMethod['price'] ?? null,
        ]);
    }

    /**
     * @param \App\Entity\CartItem[] $items
     */
    private function handleDeliveryStep(
        Request $request,
        User $user,
        array $items,
        float $subtotal,
    ): Response {
        $session = $request->getSession();
        if ($this->resolveSelectedAddress($user, $session->get(self::SESSION_ADDRESS_KEY)) === null) {
            return $this->redirectToRoute('app_checkout', ['step' => 1]);
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('checkout-delivery', (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Invalid security token. Please try again.');

                return $this->redirectToRoute('app_checkout', ['step' => 2]);
            }

            $methodKey = (string) $request->request->get('delivery_method', '');
            if ($this->checkoutService->getDeliveryMethod($methodKey) === null) {
                $this->addFlash('error', 'Please select a valid delivery method.');

                return $this->redirectToRoute('app_checkout', ['step' => 2]);
            }

            $session->set(self::SESSION_DELIVERY_KEY, $methodKey);

            return $this->redirectToRoute('app_checkout', ['step' => 3]);
        }

        $selectedDelivery = $session->get(self::SESSION_DELIVERY_KEY, 'standard');
        $methods = $this->checkoutService->getDeliveryMethods();
        $shipping = $methods[$selectedDelivery]['price'] ?? $methods['standard']['price'];

        return $this->render('checkout/delivery.html.twig', [
            'step' => 2,
            'delivery_methods' => $methods,
            'selected_delivery' => $selectedDelivery,
            'items' => $items,
            'subtotal' => $subtotal,
            'shipping' => $shipping,
        ]);
    }

    /**
     * @param \App\Entity\CartItem[] $items
     */
    private function handleSummaryStep(
        Request $request,
        User $user,
        array $items,
        float $subtotal,
    ): Response {
        $session = $request->getSession();

        $address = $this->resolveSelectedAddress($user, $session->get(self::SESSION_ADDRESS_KEY));
        if ($address === null) {
            return $this->redirectToRoute('app_checkout', ['step' => 1]);
        }

        $deliveryKey = $session->get(self::SESSION_DELIVERY_KEY);
        $deliveryMethod = is_string($deliveryKey) ? $this->checkoutService->getDeliveryMethod($deliveryKey) : null;
        if ($deliveryMethod === null) {
            return $this->redirectToRoute('app_checkout', ['step' => 2]);
        }

        return $this->render('checkout/summary.html.twig', [
            'step' => 3,
            'address' => $address,
            'delivery_method' => $deliveryMethod,
            'items' => $items,
            'subtotal' => $subtotal,
            'shipping' => $deliveryMethod['price'],
        ]);
    }

    private function resolveSelectedAddress(User $user, mixed $addressId): ?Address
    {
        if (!is_numeric($addressId)) {
            return null;
        }

        $address = $this->addressRepository->find((int) $addressId);
        if ($address === null || $address->getUser() !== $user) {
            return null;
        }

        return $address;
    }
}
