<?php

namespace App\Controller;

use App\Entity\Category;
use App\Form\CategoryType;
use App\Repository\CategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/categories', name: 'app_admin_categories')]
#[IsGranted('ROLE_ADMIN')]
class AdminCategoryController extends AbstractController
{
    #[Route('', name: '', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        CategoryRepository $categoryRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $category = new Category();
        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($category);
            $entityManager->flush();

            $this->addFlash('success', sprintf('Category "%s" created successfully.', $category->getName()));

            return $this->redirectToRoute('app_admin_categories');
        }

        $response = new Response(
            null,
            $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK
        );

        return $this->render('admin/categories.html.twig', [
            'user' => $this->getUser(),
            'categories' => $categoryRepository->findBy([], ['id' => 'ASC']),
            'form' => $form,
            'editingCategory' => null,
        ], $response);
    }

    #[Route('/{id}/edit', name: '_edit', methods: ['GET', 'POST'])]
    public function edit(
        Category $category,
        Request $request,
        CategoryRepository $categoryRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', sprintf('Category "%s" updated successfully.', $category->getName()));

            return $this->redirectToRoute('app_admin_categories');
        }

        $response = new Response(
            null,
            $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK
        );

        return $this->render('admin/categories.html.twig', [
            'user' => $this->getUser(),
            'categories' => $categoryRepository->findBy([], ['id' => 'ASC']),
            'form' => $form,
            'editingCategory' => $category,
        ], $response);
    }

    #[Route('/{id}/delete', name: '_delete', methods: ['POST'])]
    public function delete(
        Category $category,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        if (!$this->isCsrfTokenValid('delete-category-' . $category->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_admin_categories');
        }

        if ($category->getProducts()->count() > 0) {
            $this->addFlash('error', sprintf('Cannot delete "%s" because it still has %d product(s).', $category->getName(), $category->getProducts()->count()));

            return $this->redirectToRoute('app_admin_categories');
        }

        $name = $category->getName();
        $entityManager->remove($category);
        $entityManager->flush();

        $this->addFlash('success', sprintf('Category "%s" deleted.', $name));

        return $this->redirectToRoute('app_admin_categories');
    }
}
