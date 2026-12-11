<?php

namespace App\Controller;

use App\Service\PaymentService;
use Psr\Log\LoggerInterface;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class StripeWebhookController extends AbstractController
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/stripe/webhook', name: 'app_stripe_webhook', methods: ['POST'])]
    public function handle(Request $request): Response
    {
        $payload = $request->getContent();
        $signatureHeader = (string) $request->headers->get('Stripe-Signature', '');

        try {
            $event = $this->paymentService->verifyWebhookEvent($payload, $signatureHeader);
        } catch (SignatureVerificationException|\UnexpectedValueException $e) {
            $this->logger->warning('Rejected Stripe webhook with invalid signature.', [
                'error' => $e->getMessage(),
            ]);

            return new JsonResponse(['error' => 'Invalid signature.'], Response::HTTP_BAD_REQUEST);
        }

        switch ($event->type) {
            case Event::CHECKOUT_SESSION_COMPLETED:
                $session = $event->data->object;
                $sessionId = $session->id ?? null;
                $paymentStatus = $session->payment_status ?? null;

                if (is_string($sessionId) && $sessionId !== '' && $paymentStatus === 'paid') {
                    $this->paymentService->handleCheckoutSessionCompleted($sessionId);
                }
                break;

            case Event::CHECKOUT_SESSION_EXPIRED:
                $session = $event->data->object;
                $sessionId = $session->id ?? null;

                if (is_string($sessionId) && $sessionId !== '') {
                    $this->paymentService->handleCheckoutSessionExpired($sessionId);
                }
                break;
        }

        return new JsonResponse(['received' => true], Response::HTTP_OK);
    }
}
