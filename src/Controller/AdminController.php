<?php

namespace App\Controller;

use App\Dossier\DossierBoard;
use App\Entity\QuoteSettings;
use App\Entity\User;
use App\Form\QuoteSettingsType;
use App\Repository\QuoteSettingsRepository;
use App\Repository\UserRepository;
use App\Repository\QuoteRepository;
use App\Service\UserIdentityTracker;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/admin')]
class AdminController extends AbstractController
{
    #[Route('', name: 'app_admin_index', methods: ['GET'])]
    public function index(): RedirectResponse
    {
        return $this->redirectToRoute('app_admin_dashboard');
    }

    #[Route('/dashboard', name: 'app_admin_dashboard')]
    public function dashboard(
        DossierBoard $board,
        QuoteRepository $quoteRepository,
        CacheItemPoolInterface $cache,
        UserRepository $userRepository,
        UserIdentityTracker $identityTracker
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $cacheItem = $cache->getItem('admin.suspicious_users_count');
        if (!$cacheItem->isHit()) {
            $cacheItem->set(count($this->findSuspiciousUsers($userRepository, $quoteRepository, $identityTracker)));
            $cacheItem->expiresAfter(600);
            $cache->save($cacheItem);
        }

        return $this->render('admin/dashboard.html.twig', [
            'dossiers' => $board->openRows(),
            'unmatchedPayments' => $board->unmatchedPayments(),
            'suspiciousUsersCount' => (int) $cacheItem->get(),
        ]);
    }

    #[Route('/quote-settings', name: 'app_admin_quote_settings')]
    public function quoteSettings(
        Request $request, 
        QuoteSettingsRepository $settingsRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        
        $settings = $settingsRepository->getSettings();
        
        $form = $this->createForm(QuoteSettingsType::class, $settings);
        $form->handleRequest($request);
        
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            
            $this->addFlash('success', 'Les paramètres de devis ont été mis à jour avec succès.');
            
            return $this->redirectToRoute('app_admin_quote_settings');
        }
        
        return $this->render('admin/quote_settings.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/users/suspicious', name: 'app_admin_suspicious_users')]
    public function suspiciousUsers(
        UserRepository $userRepository,
        QuoteRepository $quoteRepository,
        UserIdentityTracker $identityTracker,
        CacheItemPoolInterface $cache
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $suspiciousUsers = $this->findSuspiciousUsers($userRepository, $quoteRepository, $identityTracker);
        $cacheItem = $cache->getItem('admin.suspicious_users_count');
        $cacheItem->set(count($suspiciousUsers));
        $cacheItem->expiresAfter(600);
        $cache->save($cacheItem);

        return $this->render('admin/suspicious_users.html.twig', [
            'suspiciousUsers' => $suspiciousUsers
        ]);
    }

    /**
     * @return list<array{user: User, fraudDetails: array<string, mixed>}>
     */
    private function findSuspiciousUsers(
        UserRepository $userRepository,
        QuoteRepository $quoteRepository,
        UserIdentityTracker $identityTracker
    ): array {
        $users = $userRepository->findAll();
        $userIds = array_map(fn (User $u) => $u->getId(), $users);
        $quotesByUserId = [];
        foreach ($quoteRepository->findQuotesByUserIds($userIds) as $quote) {
            $uid = $quote->getUser()?->getId();
            if ($uid !== null) {
                $quotesByUserId[$uid][] = $quote;
            }
        }

        $suspiciousUsers = [];
        foreach ($users as $user) {
            $fraudCheck = $identityTracker->detectPotentialFraudWithQuotes($user, $quotesByUserId[$user->getId()] ?? []);
            if ($fraudCheck['suspiciousActivity']) {
                $suspiciousUsers[] = [
                    'user' => $user,
                    'fraudDetails' => $fraudCheck,
                ];
            }
        }

        return $suspiciousUsers;
    }
}
