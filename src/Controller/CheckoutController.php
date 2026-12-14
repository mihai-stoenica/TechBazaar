<?php

namespace App\Controller;

use App\Entity\Address;
use App\Entity\DiscountCode;
use App\Entity\Order;
use App\Entity\User;
use App\Form\AddressType;
use App\Payment\CheckoutSessionResult;
use App\Repository\AddressRepository;
use App\Repository\OrderRepository;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\Service\DiscountCodeService;
use App\Service\PaymentService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/checkout')]
#[IsGranted('ROLE_USER')]
class CheckoutController extends AbstractController
{
    private const SESSION_ADDRESS_KEY = 'checkout.address_id';
    private const SESSION_DELIVERY_KEY = 'checkout.delivery_method';
    private const SESSION_DISCOUNT_KEY = 'checkout.discount_code_id';

    public function __construct(
        private readonly CartService $cartService,
        private readonly CheckoutService $checkoutService,
        private readonly DiscountCodeService $discountCodeService,
        private readonly PaymentService $paymentService,
        private readonly AddressRepository $addressRepository,
        private readonly OrderRepository $orderRepository,
        private readonly LoggerInterface $logger,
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

    #[Route('/discount', name: 'app_checkout_discount_apply', methods: ['POST'])]
    public function applyDiscount(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('checkout-discount', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_checkout', ['step' => 3]);
        }

        $rawCode = (string) $request->request->get('code', '');

        try {
            $discountCode = $this->discountCodeService->validateCode($rawCode);
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_checkout', ['step' => 3]);
        }

        $request->getSession()->set(self::SESSION_DISCOUNT_KEY, $discountCode->getId());
        $this->addFlash('success', sprintf('Discount code "%s" (%s) applied.', $discountCode->getCode(), $discountCode->getFormattedValue()));

        return $this->redirectToRoute('app_checkout', ['step' => 3]);
    }

    #[Route('/discount/remove', name: 'app_checkout_discount_remove', methods: ['POST'])]
    public function removeDiscount(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('checkout-discount-remove', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_checkout', ['step' => 3]);
        }

        $request->getSession()->remove(self::SESSION_DISCOUNT_KEY);
        $this->addFlash('success', 'Discount code removed.');

        return $this->redirectToRoute('app_checkout', ['step' => 3]);
    }

    #[Route('/pay', name: 'app_checkout_pay', methods: ['POST'])]
    public function pay(Request $request, EntityManagerInterface $entityManager): Response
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

        $discountCode = null;
        $storedDiscountId = $session->get(self::SESSION_DISCOUNT_KEY);
        if ($storedDiscountId !== null) {
            $discountCode = $this->discountCodeService->findValidById($storedDiscountId);
            if ($discountCode === null) {
                $session->remove(self::SESSION_DISCOUNT_KEY);
                $this->addFlash('error', 'Your discount code is no longer valid and was removed. Please review your order.');

                return $this->redirectToRoute('app_checkout', ['step' => 3]);
            }
        }

        try {
            $order = $this->checkoutService->createPendingOrder($user, $address, $deliveryKey, $discountCode);
        } catch (\LogicException $e) {
            $this->addFlash('cart_warning', $e->getMessage());

            return $this->redirectToRoute('app_cart_index');
        }

        try {
            $checkoutSession = $this->createStripeSessionForOrder($order);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to create Stripe Checkout session.', [
                'order_id' => $order->getId(),
                'error' => $e->getMessage(),
            ]);

            $entityManager->remove($order);
            $entityManager->flush();

            $this->addFlash('error', 'We could not start the Stripe payment session. Please try again.');

            return $this->redirectToRoute('app_checkout', ['step' => 3]);
        }

        $session->remove(self::SESSION_ADDRESS_KEY);
        $session->remove(self::SESSION_DELIVERY_KEY);
        $session->remove(self::SESSION_DISCOUNT_KEY);

        return new RedirectResponse($checkoutSession->url, Response::HTTP_SEE_OTHER);
    }

    #[Route('/success', name: 'app_checkout_success', methods: ['GET'])]
    public function success(Request $request): Response
    {
        $user = $this->getUser();

        $order = $this->resolveOrderFromQuery($request);
        if ($order === null) {
            throw $this->createNotFoundException('Order not found.');
        }

        if ($order->getUser() !== $user) {
            throw $this->createAccessDeniedException('You do not have permission to view this order.');
        }

        return $this->render('checkout/success.html.twig', [
            'order' => $order,
            'delivery_method' => $this->checkoutService->getDeliveryMethod($order->getDeliveryMethod()),
        ]);
    }

    #[Route('/cancel', name: 'app_checkout_cancel', methods: ['GET'])]
    public function cancel(Request $request, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();

        $order = $this->resolveOrderFromQuery($request);
        if ($order === null) {
            throw $this->createNotFoundException('Order not found.');
        }

        if ($order->getUser() !== $user) {
            throw $this->createAccessDeniedException('You do not have permission to view this order.');
        }

        if ($order->getStatus() === Order::STATUS_PENDING) {
            $order->setStatus(Order::STATUS_CANCELLED);
            $entityManager->flush();
        }

        return $this->render('checkout/cancel.html.twig', [
            'order' => $order,
            'delivery_method' => $this->checkoutService->getDeliveryMethod($order->getDeliveryMethod()),
        ]);
    }

    #[Route('/pending/{id}', name: 'app_checkout_pending', methods: ['GET'])]
    public function pending(Order $order): Response
    {
        $user = $this->getUser();

        if ($order->getUser() !== $user) {
            throw $this->createAccessDeniedException('You do not have permission to view this order.');
        }

        return $this->render('checkout/pending.html.twig', [
            'order' => $order,
            'delivery_method' => $this->checkoutService->getDeliveryMethod($order->getDeliveryMethod()),
        ]);
    }

    #[Route('/pending/{id}/pay', name: 'app_checkout_retry_pay', methods: ['POST'])]
    public function retryPay(Order $order, Request $request): Response
    {
        $user = $this->getUser();

        if ($order->getUser() !== $user) {
            throw $this->createAccessDeniedException('You do not have permission to pay for this order.');
        }

        if (!$this->isCsrfTokenValid('checkout-retry-' . $order->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_checkout_pending', ['id' => $order->getId()]);
        }

        if ($order->getStatus() !== Order::STATUS_PENDING) {
            return $this->redirectToRoute('app_checkout_pending', ['id' => $order->getId()]);
        }

        try {
            $checkoutSession = $this->createStripeSessionForOrder($order);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to create retry Stripe Checkout session.', [
                'order_id' => $order->getId(),
                'error' => $e->getMessage(),
            ]);

            $this->addFlash('error', 'We could not start the Stripe payment session. Please try again.');

            return $this->redirectToRoute('app_checkout_pending', ['id' => $order->getId()]);
        }

        return new RedirectResponse($checkoutSession->url, Response::HTTP_SEE_OTHER);
    }

    private function createStripeSessionForOrder(Order $order): CheckoutSessionResult
    {
        $successUrl = $this->generateUrl(
            'app_checkout_success',
            ['order' => $order->getId()],
            UrlGeneratorInterface::ABSOLUTE_URL,
        ) . '&session_id={CHECKOUT_SESSION_ID}';

        $cancelUrl = $this->generateUrl(
            'app_checkout_cancel',
            ['order' => $order->getId()],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        return $this->paymentService->createCheckoutSession($order, $successUrl, $cancelUrl);
    }

    private function resolveOrderFromQuery(Request $request): ?Order
    {
        $sessionId = trim((string) $request->query->get('session_id', ''));
        if ($sessionId !== '' && $sessionId !== '{CHECKOUT_SESSION_ID}') {
            $order = $this->orderRepository->findOneByStripeSessionId($sessionId);
            if ($order !== null) {
                return $order;
            }
        }

        $orderId = $request->query->getInt('order', 0);
        if ($orderId > 0) {
            return $this->orderRepository->find($orderId);
        }

        return null;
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
        $discountCode = $this->resolveSessionDiscount($session);
        $discountAmount = $discountCode ? $discountCode->calculateDiscount($subtotal) : 0.0;

        return $this->render('checkout/address.html.twig', [
            'step' => 1,
            'addresses' => $addresses,
            'selected_address_id' => $selectedAddressId,
            'addressForm' => $addressForm,
            'items' => $items,
            'subtotal' => $subtotal,
            'shipping' => $deliveryMethod['price'] ?? null,
            'discount_code' => $discountCode,
            'discount_amount' => $discountAmount,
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
        $discountCode = $this->resolveSessionDiscount($session);
        $discountAmount = $discountCode ? $discountCode->calculateDiscount($subtotal) : 0.0;

        return $this->render('checkout/delivery.html.twig', [
            'step' => 2,
            'delivery_methods' => $methods,
            'selected_delivery' => $selectedDelivery,
            'items' => $items,
            'subtotal' => $subtotal,
            'shipping' => $shipping,
            'discount_code' => $discountCode,
            'discount_amount' => $discountAmount,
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

        $discountCode = $this->resolveSessionDiscount($session);
        $discountAmount = $discountCode ? $discountCode->calculateDiscount($subtotal) : 0.0;

        return $this->render('checkout/summary.html.twig', [
            'step' => 3,
            'address' => $address,
            'delivery_method' => $deliveryMethod,
            'items' => $items,
            'subtotal' => $subtotal,
            'shipping' => $deliveryMethod['price'],
            'discount_code' => $discountCode,
            'discount_amount' => $discountAmount,
        ]);
    }

    private function resolveSessionDiscount(SessionInterface $session): ?DiscountCode
    {
        $storedId = $session->get(self::SESSION_DISCOUNT_KEY);
        if ($storedId === null) {
            return null;
        }

        $discountCode = $this->discountCodeService->findValidById($storedId);
        if ($discountCode === null) {
            $session->remove(self::SESSION_DISCOUNT_KEY);
        }

        return $discountCode;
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
