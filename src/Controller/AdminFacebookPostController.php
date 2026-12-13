<?php

namespace App\Controller;

use App\Entity\FacebookPost;
use App\Repository\FacebookPostRepository;
use App\Service\FacebookSyncService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/facebook')]
class AdminFacebookPostController extends AbstractController
{
    #[Route('', name: 'app_admin_facebook_posts', methods: ['GET'])]
    public function index(FacebookPostRepository $posts, FacebookSyncService $facebook): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('admin/facebook_posts.html.twig', [
            'posts' => $posts->findLatest(),
            'visibleCount' => $posts->count(['visible' => true]),
            'homeLimit' => HomeController::FACEBOOK_POSTS,
            'configured' => $facebook->isConfigured(),
            'status' => $facebook->lastStatus(),
        ]);
    }

    #[Route('/sync', name: 'app_admin_facebook_sync', methods: ['POST'])]
    public function sync(Request $request, FacebookSyncService $facebook): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('facebook_sync', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $result = $facebook->sync();
            $this->addFlash('success', sprintf(
                'Synchronisation terminée : %d nouvelle(s), %d mise(s) à jour, %d retirée(s) du site.',
                $result['added'],
                $result['updated'],
                $result['hidden'],
            ));
        } catch (\RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_admin_facebook_posts');
    }

    #[Route('/{id}/visibility', name: 'app_admin_facebook_visibility', methods: ['POST'])]
    public function visibility(Request $request, FacebookPost $post, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('facebook_visibility'.$post->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $post->setVisible($request->request->getBoolean('visible'));
        $entityManager->flush();

        return $this->redirect($this->generateUrl('app_admin_facebook_posts').'#post-'.$post->getId());
    }
}
