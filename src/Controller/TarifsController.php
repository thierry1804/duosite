<?php

namespace App\Controller;

use App\Repository\QuoteSettingsRepository;
use App\Service\QuoteFeeCalculator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class TarifsController extends AbstractController
{
    #[Route('/tarifs', name: 'app_tarifs')]
    public function index(QuoteSettingsRepository $quoteSettings): Response
    {
        return $this->render('tarifs/index.html.twig', [
            'controller_name' => 'TarifsController',
            'item_price' => $quoteSettings->getSettings()->getItemPrice(),
            'free_items' => QuoteFeeCalculator::FREE_ITEMS_LIMIT,
        ]);
    }
}
