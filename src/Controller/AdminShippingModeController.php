<?php

namespace App\Controller;

use App\Entity\ShippingMode;
use App\Form\ShippingModeType;
use App\Repository\ShippingModeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/admin/shipping-modes')]
class AdminShippingModeController extends AbstractController
{
    #[Route('', name: 'app_admin_shipping_modes', methods: ['GET'])]
    public function index(ShippingModeRepository $modes): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('admin/shipping_mode/index.html.twig', ['modes' => $modes->findOrdered()]);
    }

    #[Route('/new', name: 'app_admin_shipping_mode_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ShippingModeRepository $modes, EntityManagerInterface $entityManager, SluggerInterface $slugger): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $mode = (new ShippingMode())->setPosition(count($modes->findAll()) + 1);
        $form = $this->createForm(ShippingModeType::class, $mode);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $mode->setCode($this->newCode($mode->getName(), $modes, $slugger));
            $entityManager->persist($mode);
            $entityManager->flush();
            $this->addFlash('success', sprintf('Mode « %s » ajouté.', $mode->getName()));

            return $this->redirectToRoute('app_admin_shipping_modes');
        }

        return $this->render('admin/shipping_mode/form.html.twig', ['form' => $form, 'mode' => $mode]);
    }

    #[Route('/{id}/edit', name: 'app_admin_shipping_mode_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, ShippingMode $mode, ShippingModeRepository $modes, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $wasActive = $mode->isActive();
        $form = $this->createForm(ShippingModeType::class, $mode);
        $form->handleRequest($request);

        // Sans mode actif, les formulaires de devis et de commande sont inutilisables.
        if ($form->isSubmitted() && $wasActive && !$mode->isActive() && $modes->count(['active' => true]) <= 1) {
            $form->get('active')->addError(new FormError('Gardez au moins un mode proposé aux clients.'));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', sprintf('Mode « %s » enregistré.', $mode->getName()));

            return $this->redirectToRoute('app_admin_shipping_modes');
        }

        return $this->render('admin/shipping_mode/form.html.twig', ['form' => $form, 'mode' => $mode]);
    }

    #[Route('/{id}/delete', name: 'app_admin_shipping_mode_delete', methods: ['POST'])]
    public function delete(Request $request, ShippingMode $mode, ShippingModeRepository $modes, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('shipping_mode_delete'.$mode->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if ($modes->isUsed($mode)) {
            $this->addFlash('error', sprintf('« %s » est utilisé par des dossiers. Désactivez-le au lieu de le supprimer.', $mode->getName()));
        } elseif ($mode->isActive() && $modes->count(['active' => true]) <= 1) {
            $this->addFlash('error', 'Gardez au moins un mode proposé aux clients.');
        } else {
            $entityManager->remove($mode);
            $entityManager->flush();
            $this->addFlash('success', sprintf('Mode « %s » supprimé.', $mode->getName()));
        }

        return $this->redirectToRoute('app_admin_shipping_modes');
    }

    private function newCode(string $name, ShippingModeRepository $modes, SluggerInterface $slugger): string
    {
        $base = substr((string) $slugger->slug($name, '_')->lower(), 0, 28) ?: 'mode';
        $code = $base;
        for ($i = 2; $modes->findOneBy(['code' => $code]) !== null; ++$i) {
            $code = $base.'_'.$i;
        }

        return $code;
    }
}
