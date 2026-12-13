<?php

namespace App\Controller;

use App\Repository\FacebookPostRepository;
use App\Repository\QuoteSettingsRepository;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class HomeController extends AbstractController
{
    public const FACEBOOK_POSTS = 6;

    #[Route('/', name: 'app_home')]
    public function index(QuoteSettingsRepository $quoteSettings, FacebookPostRepository $facebookPosts): Response
    {
        try {
            $posts = $facebookPosts->findVisible(self::FACEBOOK_POSTS);
        } catch (TableNotFoundException) {
            // Code déployé avant la migration : l'accueil reste disponible.
            $posts = [];
        }

        return $this->render('home/index.html.twig', [
            'controller_name' => 'HomeController',
            'tarifs' => $quoteSettings->getSettings(),
            'facebook_posts' => $posts,
        ]);
    }
} 