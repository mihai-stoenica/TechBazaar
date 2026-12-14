<?php

namespace App\Controller;

use App\Entity\DiscountCode;
use App\Form\DiscountCodeType;
use App\Repository\DiscountCodeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/discount-codes', name: 'app_admin_discount_codes')]
#[IsGranted('ROLE_ADMIN')]
class AdminDiscountCodeController extends AbstractController
{
    #[Route('', name: '', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        DiscountCodeRepository $discountCodeRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $discountCode = new DiscountCode();
        $form = $this->createForm(DiscountCodeType::class, $discountCode);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($discountCode);
            $entityManager->flush();

            $this->addFlash('success', sprintf('Discount code "%s" created successfully.', $discountCode->getCode()));

            return $this->redirectToRoute('app_admin_discount_codes');
        }

        $response = new Response(
            null,
            $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK
        );

        return $this->render('admin/discount_codes.html.twig', [
            'user' => $this->getUser(),
            'discountCodes' => $discountCodeRepository->findBy([], ['id' => 'DESC']),
            'form' => $form,
            'editingDiscountCode' => null,
        ], $response);
    }

    #[Route('/{id}/edit', name: '_edit', methods: ['GET', 'POST'])]
    public function edit(
        DiscountCode $discountCode,
        Request $request,
        DiscountCodeRepository $discountCodeRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $form = $this->createForm(DiscountCodeType::class, $discountCode);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', sprintf('Discount code "%s" updated successfully.', $discountCode->getCode()));

            return $this->redirectToRoute('app_admin_discount_codes');
        }

        $response = new Response(
            null,
            $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK
        );

        return $this->render('admin/discount_codes.html.twig', [
            'user' => $this->getUser(),
            'discountCodes' => $discountCodeRepository->findBy([], ['id' => 'DESC']),
            'form' => $form,
            'editingDiscountCode' => $discountCode,
        ], $response);
    }

    #[Route('/{id}/delete', name: '_delete', methods: ['POST'])]
    public function delete(
        DiscountCode $discountCode,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$this->isCsrfTokenValid('delete-discount-' . $discountCode->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_admin_discount_codes');
        }

        $code = $discountCode->getCode();
        $entityManager->remove($discountCode);
        $entityManager->flush();

        $this->addFlash('success', sprintf('Discount code "%s" deleted.', $code));

        return $this->redirectToRoute('app_admin_discount_codes');
    }
}
