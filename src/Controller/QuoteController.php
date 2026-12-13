<?php

namespace App\Controller;

use App\Entity\Quote;
use App\Entity\QuoteOffer;
use App\Entity\QuoteSettings;
use App\Entity\User;
use App\Entity\QuoteItem;
use App\Entity\QuoteStatusHistory;
use App\Form\AdminManualQuoteType;
use App\Form\QuoteType;
use App\Repository\QuoteRepository;
use App\Repository\QuoteSettingsRepository;
use App\Repository\UserRepository;
use App\Entity\ProductProposal;
use App\Entity\ShippingOption;
use App\Shipping\ShippingCatalog;
use App\Service\ExchangeRateService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use App\Service\PdfGenerator;
use App\Service\QuoteFeeCalculator;
use App\Service\QuoteOfferClientPdfMailService;
use App\Service\SiteContactProvider;
use App\Service\UserIdentityTracker;
use App\Service\FulfillmentService;
use App\Service\QuoteTrackerService;
use App\Service\PapiPaymentService;
use App\Service\ProductLinkHelper;
use App\Entity\QuoteItemVariant;
use App\Event\QuoteCreatedEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Psr\Log\LoggerInterface;

class QuoteController extends AbstractController
{
    public function __construct(private readonly ShippingCatalog $shipping)
    {
    }

    #[Route('/quote', name: 'app_quote', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        #[Autowire('%app.quote_and_order_suspended%')]
        bool $quoteAndOrderSuspended,
        MailerInterface $mailer,
        TransportInterface $transport,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        SluggerInterface $slugger,
        QuoteSettingsRepository $quoteSettingsRepository,
        QuoteRepository $quoteRepository,
        QuoteFeeCalculator $feeCalculator,
        UserIdentityTracker $identityTracker,
        QuoteTrackerService $quoteTrackerService,
        EventDispatcherInterface $eventDispatcher,
        SiteContactProvider $siteContactProvider,
        PapiPaymentService $papiPaymentService,
        LoggerInterface $logger,
        ProductLinkHelper $productLinkHelper,
        ExchangeRateService $exchangeRateService
    ): Response
    {
        $mode = (string) $request->query->get('mode', '');
        if ($request->isMethod('POST')) {
            $postedMode = (string) $request->request->get('request_mode', '');
            if (in_array($postedMode, [Quote::REQUEST_TYPE_SEARCH, Quote::REQUEST_TYPE_DIRECT], true)) {
                $mode = $postedMode;
            }
        }
        if (!in_array($mode, [Quote::REQUEST_TYPE_SEARCH, Quote::REQUEST_TYPE_DIRECT], true)) {
            $mode = '';
        }

        $quoteSettings = $quoteSettingsRepository->getSettings();
        $quotesSuspended = $quoteAndOrderSuspended || !$quoteSettings->isQuotesEnabled();
        $itemPrice = $quoteSettings->getItemPrice();

        if ($mode === '') {
            return $this->render('quote/choose.html.twig', [
                'quotesSuspended' => $quotesSuspended,
            ]);
        }

        $quote = new Quote();
        $quote->setRequestType($mode);
        
        // Pré-sélectionner automatiquement les deux services
        $quote->setServices(['Sourcing et négociation', 'Transport et logistique']);
        
        // Si l'utilisateur est connecté, pré-remplir les informations
        $user = $this->getUser();
        if ($user) {
            $quote->setFirstName($user->getFirstName());
            $quote->setLastName($user->getLastName());
            $quote->setEmail($user->getEmail());
            $quote->setPhone($user->getPhone());
            $quote->setCompany($user->getCompany());
            $quote->setUser($user);
        }
        
        // Ajouter un item par défaut
        $item = new QuoteItem();
        if ($mode === Quote::REQUEST_TYPE_DIRECT) {
            $item->addVariant((new QuoteItemVariant())->setQuantity(1));
        }
        $quote->addItem($item);

        $form = $this->createForm(QuoteType::class, $quote, [
            'request_mode' => $mode,
        ]);
        if ($request->isMethod('POST') && $quotesSuspended) {
            $this->addFlash(
                'warning',
                'L\'envoi de demandes de devis est momentanément indisponible. Merci de contacter le service commercial.'
            );

            return $this->redirectToRoute('app_quote', ['mode' => $mode]);
        }
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            // Vérifier que chaque item a les champs obligatoires remplis
            $itemsValid = true;
            $directScreenshotMissing = false;
            foreach ($quote->getItems() as $itemIndex => $item) {
                if ($mode === Quote::REQUEST_TYPE_DIRECT) {
                    if (empty($item->getProductUrl()) || $item->getVariants()->isEmpty()) {
                        $itemsValid = false;
                        break;
                    }
                    $item->syncQuantityFromVariants();
                    if (empty($item->getQuantity())) {
                        $itemsValid = false;
                        break;
                    }
                    if ($productLinkHelper->requiresScreenshot($item->getProductUrl())) {
                        $filesBag = $request->files->get('quote');
                        $hasFile = isset($filesBag['items'][$itemIndex]['photoFile'])
                            && $filesBag['items'][$itemIndex]['photoFile'];
                        if (!$hasFile && !$item->getPhotoFilename()) {
                            $directScreenshotMissing = true;
                            $itemsValid = false;
                            break;
                        }
                    }
                    if (!$item->getProductType()) {
                        $item->setProductType('Commande directe');
                    }
                    if (!$item->getDescription()) {
                        $item->setDescription('Commande directe : '.$item->getProductUrl());
                    }
                } else {
                    if (empty($item->getProductType()) || empty($item->getDescription()) || empty($item->getQuantity())) {
                        $itemsValid = false;
                        break;
                    }

                    // Vérifier si le type est "Autre" et que le champ otherProductType est rempli
                    if ($item->getProductType() === 'Autre' && empty($item->getOtherProductType())) {
                        $itemsValid = false;
                        break;
                    }
                }
            }

            if ($form->isValid() && $itemsValid) {
                try {
                    // Définir le statut initial
                    $quote->setStatus('pending');
                    $quote->setRequestType($mode);
                    
                    // Si l'utilisateur n'est pas connecté, vérifier s'il existe déjà ou en créer un nouveau
                    if (!$user) {
                        // Vérifier si un utilisateur avec cet email ou ce téléphone existe déjà
                        $existingUser = $userRepository->findByEmailOrPhone($quote->getEmail(), $quote->getPhone());
                        
                        if ($existingUser) {
                            // Associer le devis à l'utilisateur existant sans mettre à jour ses informations
                            $quote->setUser($existingUser);
                            
                            // Tracer les informations originales de l'utilisateur
                            $identityTracker->traceUserIdentity($quote);
                        } else {
                            // Créer un nouvel utilisateur
                            $newUser = new User();
                            $newUser->setEmail($quote->getEmail());
                            $newUser->setFirstName($quote->getFirstName());
                            $newUser->setLastName($quote->getLastName());
                            $newUser->setPhone($quote->getPhone());
                            $newUser->setCompany($quote->getCompany());
                            
                            // Générer un mot de passe aléatoire
                            $randomPassword = bin2hex(random_bytes(8));
                            $hashedPassword = $passwordHasher->hashPassword($newUser, $randomPassword);
                            $newUser->setPassword($hashedPassword);
                            
                            // Persister le nouvel utilisateur
                            $entityManager->persist($newUser);
                            
                            // Associer le devis au nouvel utilisateur
                            $quote->setUser($newUser);
                            
                            // Tracer les informations originales de l'utilisateur
                            $identityTracker->traceUserIdentity($quote);
                            
                            // Envoyer un email avec les informations de connexion
                            try {
                                $accountEmail = (new Email())
                                    ->from(new Address('noreply@duoimport.mg', 'Duo Import MDG'))
                                    ->to($quote->getEmail())
                                    ->subject('Votre compte Duo Import MDG a été créé')
                                    ->html($this->renderView(
                                        'emails/account_created.html.twig',
                                        [
                                            'user' => $newUser,
                                            'password' => $randomPassword
                                        ]
                                    ));
                                
                                $mailer->send($accountEmail);
                            } catch (\Exception $e) {
                                // Log l'erreur mais ne pas l'afficher à l'utilisateur
                                error_log('Erreur lors de l\'envoi de l\'email de création de compte: ' . $e->getMessage());
                            }
                        }
                    }
                    
                    // Traiter les photos pour chaque item
                    $filesData = $request->files->get('quote');
                    error_log('Files data: ' . print_r($filesData, true));
                    
                    if (isset($filesData['items']) && is_array($filesData['items'])) {
                        // Créer un tableau associatif des fichiers par index
                        $photoFiles = [];
                        foreach ($filesData['items'] as $fileIndex => $fileData) {
                            error_log("Checking file data for index $fileIndex: " . print_r($fileData, true));
                            if (isset($fileData['photoFile']) && $fileData['photoFile']) {
                                $photoFiles[$fileIndex] = $fileData['photoFile'];
                                error_log("Added photo file for index $fileIndex");
                            }
                        }
                        
                        error_log('Photo files: ' . print_r(array_keys($photoFiles), true));
                        
                        // Parcourir les items du formulaire et associer les photos
                        foreach ($form->get('items') as $index => $itemForm) {
                            error_log("Processing item form at index $index");
                            if (isset($photoFiles[$index])) {
                                $photoFile = $photoFiles[$index];
                                $item = $itemForm->getData();
                                error_log("Found photo file for item at index $index");
                                
                                $originalFilename = pathinfo($photoFile->getClientOriginalName(), PATHINFO_FILENAME);
                                // Sécuriser le nom du fichier
                                $safeFilename = $slugger->slug($originalFilename);
                                $newFilename = $safeFilename . '-' . uniqid() . '.' . $photoFile->guessExtension();
                                
                                try {
                                    // Déplacer le fichier dans le répertoire final
                                    $photoFile->move(
                                        $this->getParameter('quote_photos_directory'),
                                        $newFilename
                                    );
                                    
                                    // Mettre à jour le nom du fichier dans l'entité
                                    $item->setPhotoFilename($newFilename);
                                } catch (FileException $e) {
                                    // Log l'erreur mais continuer le traitement
                                    error_log('Erreur lors du téléchargement de la photo: ' . $e->getMessage());
                                }
                            }
                        }
                    }
                    
                    // Frais avant flush : le devis n'est pas encore en base, donc il ne consomme pas son propre quota.
                    $feeDetails = $feeCalculator->calculateFee($quote);

                    // Sauvegarde dans la base de données
                    $entityManager->persist($quote);
                    $entityManager->flush();

                    // Alerte SMS nouveau devis
                    $eventDispatcher->dispatch(new QuoteCreatedEvent($quote), QuoteCreatedEvent::NAME);
                    
                    // Créer l'historique initial du devis
                    $quoteTrackerService->createInitialHistory($quote, $this->getUser()?->getEmail() ?? 'system');
                    
                    $requestLabel = $quote->isDirectRequest() ? 'Commande directe' : 'Demande de devis';

                    // Création de l'email pour l'administrateur
                    $emailAdmin = (new Email())
                        ->from(new Address('commercial@duoimport.mg', 'Duo Import MDG - Système de gestion des devis'))
                        ->replyTo(new Address($quote->getEmail(), $quote->getFirstName() . ' ' . $quote->getLastName()))
                        ->to('commercial@duoimport.mg')
                        ->subject($requestLabel.' - ' . $quote->getQuoteNumber())
                        ->html($this->renderView(
                            'emails/quote.html.twig',
                            [
                                'quote' => $quote,
                                'feeDetails' => $feeDetails
                            ]
                        ));
                    
                    // Envoi de l'email à l'administrateur
                    try {
                        // Utiliser directement le transport pour plus de contrôle
                        $message = $transport->send($emailAdmin);
                        error_log('Email administrateur envoyé avec succès via transport direct');
                    } catch (\Exception $e) {
                        error_log('Erreur lors de l\'envoi de l\'email administrateur: ' . $e->getMessage());
                        error_log('Trace: ' . $e->getTraceAsString());
                    }
                    
                    // Création de l'email de confirmation pour le client
                    $emailClient = (new Email())
                        ->from(new Address('commercial@duoimport.mg', 'Duo Import MDG - Système de gestion des devis'))
                        ->to($quote->getEmail())
                        ->subject('Confirmation de votre '.$requestLabel.' - ' . $quote->getQuoteNumber())
                        ->html($this->renderView(
                            'emails/quote_confirmation.html.twig',
                            [
                                'quote' => $quote,
                                'feeDetails' => $feeDetails
                            ]
                        ));
                    
                    // Envoi de l'email au client
                    try {
                        // Utiliser directement le transport pour plus de contrôle
                        $message = $transport->send($emailClient);
                        error_log('Email client envoyé avec succès à ' . $quote->getEmail() . ' via transport direct');
                    } catch (\Exception $e) {
                        error_log('Erreur lors de l\'envoi de l\'email client: ' . $e->getMessage());
                        error_log('Trace: ' . $e->getTraceAsString());
                    }
                    
                    $this->addFlash('success', 'Votre demande a été envoyée avec succès !');

                    // Si des frais sont dus (quota gratuit du compte dépassé), rediriger vers le paiement en ligne
                    // Papi (MVola/Orange Money/Airtel Money) au lieu de demander une référence déclarée.
                    if ($feeDetails['paymentRequired']) {
                        $redirect = $this->createQuotePapiPaymentRedirect($quote, $feeDetails, $papiPaymentService, $logger);
                        if ($redirect !== null) {
                            return $redirect;
                        }
                        // Échec de création du lien : le client est averti et peut réessayer
                        // depuis la page de suivi ("Payer maintenant").
                    }

                    // Rediriger vers la liste des devis si l'utilisateur est connecté
                    if ($user) {
                        return $this->redirectToRoute('app_user_quotes');
                    }
                    
                    return $this->redirectToRoute('app_quote', ['mode' => $mode]);
                } catch (\Exception $e) {
                    $this->addFlash('error', 'Une erreur est survenue lors de l\'enregistrement de votre demande. Veuillez réessayer ultérieurement.' . $e->getMessage());
                    error_log('Erreur lors de l\'enregistrement du devis: ' . $e->getMessage());
                    error_log('Trace: ' . $e->getTraceAsString());
                }
            } else {
                if (!$itemsValid) {
                    if ($directScreenshotMissing) {
                        $this->addFlash('error', 'Une capture d\'écran est obligatoire pour les liens courts ou codes partagés.');
                    } elseif ($mode === Quote::REQUEST_TYPE_DIRECT) {
                        $this->addFlash('error', 'Veuillez renseigner le lien et au moins une variante (couleur/taille/quantité) pour chaque article.');
                    } else {
                        $this->addFlash('error', 'Veuillez remplir tous les champs obligatoires pour chaque produit (type, description et quantité).');
                    }
                }
            }
        }
        
        $accountFreeLimit = QuoteFeeCalculator::FREE_ITEMS_LIMIT;
        $slotsLocked = $user instanceof User;
        $accountUser = $slotsLocked ? $user : null;
        if (!$accountUser && $request->isMethod('POST')) {
            $postedQuote = $request->request->all('quote');
            $accountUser = $this->matchQuoteAccount(
                $userRepository,
                (string) ($postedQuote['email'] ?? ''),
                (string) ($postedQuote['phone'] ?? '')
            );
        }
        $consumedItems = $accountUser instanceof User ? $quoteRepository->sumItemCountForUser($accountUser) : 0;
        $freeItemsRemaining = max(0, $accountFreeLimit - $consumedItems);

        return $this->render('quote/index.html.twig', [
            'form' => $form->createView(),
            'freeItemsLimit' => $freeItemsRemaining,
            'freeItemsRemaining' => $freeItemsRemaining,
            'accountFreeLimit' => $accountFreeLimit,
            'slotsLocked' => $slotsLocked,
            'itemPrice' => $itemPrice,
            'primaryContactPhone' => $siteContactProvider->getPrimaryPhone()?->getNumber() ?? '',
            'quotesSuspended' => $quotesSuspended,
            'requestMode' => $mode,
            'exchangeRateInfo' => $mode === Quote::REQUEST_TYPE_DIRECT
                ? $exchangeRateService->getExchangeRateInfo()
                : null,
        ]);
    }

    #[Route('/quote/api/rmb-mga-rate', name: 'app_quote_exchange_rate_api', methods: ['GET'])]
    public function publicExchangeRate(ExchangeRateService $exchangeRateService): JsonResponse
    {
        $info = $exchangeRateService->getExchangeRateInfo();

        return $this->json([
            'rate' => $info['rate'],
            'last_update' => $info['last_update'],
            'provider' => $info['provider'],
        ]);
    }

    #[Route('/quote/free-slots', name: 'app_quote_free_slots', methods: ['GET'])]
    public function freeSlots(Request $request, UserRepository $userRepository, QuoteRepository $quoteRepository): JsonResponse
    {
        $currentUser = $this->getUser();
        $accountUser = $currentUser instanceof User
            ? $currentUser
            : $this->matchQuoteAccount(
                $userRepository,
                (string) $request->query->get('email', ''),
                (string) $request->query->get('phone', '')
            );
        $limit = QuoteFeeCalculator::FREE_ITEMS_LIMIT;
        $consumed = $accountUser instanceof User ? $quoteRepository->sumItemCountForUser($accountUser) : 0;

        $response = new JsonResponse([
            'freeItemsLimit' => $limit,
            'consumedItems' => $consumed,
            'freeRemaining' => max(0, $limit - $consumed),
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function matchQuoteAccount(UserRepository $userRepository, string $email, string $phone): ?User
    {
        $email = trim($email);
        $phone = trim($phone);
        if ($email !== '' && $phone !== '') {
            return $userRepository->findByEmailOrPhone($email, $phone);
        }
        if ($email !== '') {
            return $userRepository->findByEmail($email);
        }
        if ($phone !== '') {
            return $userRepository->findOneBy(['phone' => $phone]);
        }

        return null;
    }

    /**
     * Crée un lien de paiement Papi pour les frais d'un devis (quota gratuit du compte dépassé) et renvoie
     * la redirection vers ce lien, ou null si la création échoue (un flash warning est
     * ajouté dans ce cas et l'appelant doit continuer normalement).
     *
     * @param array{totalFee: int} $feeDetails
     */
    private function createQuotePapiPaymentRedirect(
        Quote $quote,
        array $feeDetails,
        PapiPaymentService $papiPaymentService,
        LoggerInterface $logger
    ): ?RedirectResponse {
        $trackingUrl = $this->generateUrl(
            'app_tracking_show',
            ['token' => $quote->getTrackingToken()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );
        $notificationUrl = $this->generateUrl(
            'app_papi_notification',
            [],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        try {
            $paymentLink = $papiPaymentService->createPaymentLink(
                (float) $feeDetails['totalFee'],
                $quote->getFullName(),
                $quote->getQuoteNumber(),
                'Frais de devis ' . $quote->getQuoteNumber() . ' - Duo Import MDG',
                $notificationUrl,
                $trackingUrl,
                $trackingUrl
            );

            return new RedirectResponse($paymentLink['paymentLink']);
        } catch (\Throwable $e) {
            $logger->error('Papi: impossible de créer le lien de paiement pour le devis', [
                'quote_number' => $quote->getQuoteNumber(),
                'error' => $e->getMessage(),
            ]);
            $this->addFlash(
                'warning',
                'Votre devis est enregistré, mais le paiement en ligne des frais est momentanément indisponible. Vous pouvez réessayer depuis la page de suivi de votre devis.'
            );

            return null;
        }
    }
    
    #[Route('/admin/quote/create-manual', name: 'app_admin_quote_create_manual', methods: ['GET', 'POST'])]
    public function createManual(
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        SluggerInterface $slugger,
        UserIdentityTracker $identityTracker,
        QuoteTrackerService $quoteTrackerService,
        ExchangeRateService $exchangeRateService,
        PdfGenerator $pdfGenerator,
        QuoteOfferClientPdfMailService $offerMailService,
        MailerInterface $mailer,
        QuoteRepository $quoteRepository,
        QuoteFeeCalculator $feeCalculator,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $quote = new Quote();
        $quote->setServices(['Sourcing et négociation', 'Transport et logistique']);
        $quote->setPrivacyPolicy(true);
        $quote->setShippingMethod([]);

        $rmbRate = $exchangeRateService->getRmbMgaRate();

        $form = $this->createForm(AdminManualQuoteType::class, $quote);
        if ($rmbRate !== null) {
            $form->get('rmbMgaExchangeRate')->setData((float) $rmbRate);
        }
        $form->get('offerTitle')->setData('Offre ' . date('d/m/Y'));
        if (!$request->isMethod('POST')) {
            $form->get('articleLines')->setData([['quantity' => 1]]);
        }

        $form->handleRequest($request);

        $wizardStep = 1;

        if ($form->isSubmitted() && !$form->isValid()) {
            $this->addFlash(
                'error',
                'Le formulaire contient des erreurs. Vérifiez le client, les articles et le transit, puis réessayez. Si l\'attente a été longue, consultez aussi le tableau de bord des devis.'
            );
            $wizardStep = 2;
        } elseif ($form->isSubmitted() && $form->isValid()) {
            $action = (string) $request->request->get('action', 'draft');
            if (!in_array($action, ['draft', 'send'], true)) {
                $action = 'draft';
            }

            $articleLines = $form->get('articleLines')->getData() ?? [];
            if (!is_array($articleLines) || count($articleLines) === 0) {
                $this->addFlash('error', 'Ajoutez au moins un article.');
                $wizardStep = 2;
            } else {
                @set_time_limit(180);

                $itemCount = count($articleLines);
                $paymentConfirmed = (bool) $form->get('paymentConfirmed')->getData();
                $transactionReference = trim((string) $quote->getTransactionReference());

                $feeUser = $form->get('selectedUser')->getData();
                if (!$feeUser instanceof User) {
                    $feeUser = $this->matchQuoteAccount(
                        $userRepository,
                        (string) ($quote->getEmail() ?? ''),
                        (string) ($quote->getPhone() ?? '')
                    );
                }
                $priorItems = $feeUser instanceof User ? $quoteRepository->sumItemCountForUser($feeUser) : 0;
                $feePreview = $feeCalculator->feeForCounts($itemCount, $priorItems);

                if ($feePreview['paidItems'] > 0) {
                    if ($transactionReference === '') {
                        $paidItems = $feePreview['paidItems'];
                        $this->addFlash('error', $paidItems > 1
                            ? sprintf('%d articles dépassent les 2 articles gratuits de ce compte. Référence de paiement obligatoire.', $paidItems)
                            : '1 article dépasse les 2 articles gratuits de ce compte. Référence de paiement obligatoire.');

                        return $this->render('quote/create_manual.html.twig', [
                            'form' => $form->createView(),
                            'rmb_rate' => $rmbRate,
                            'users_json' => $this->buildUsersJsonForManualQuote($userRepository, $quoteRepository),
                            'wizard_step' => 2,
                        ]);
                    }
                    $quote->setPaymentStatus('pending');
                    if ($paymentConfirmed) {
                        $quote->setPaymentStatus('completed');
                        $quote->setPaymentDate(new \DateTime());
                    }
                } else {
                    $quote->setPaymentStatus('not_required');
                    $quote->setTransactionReference(null);
                }

                if ($action === 'send' && $quote->isPaymentRequired() && !$quote->isPaid()) {
                    $this->addFlash('error', 'Confirmez le paiement avant d\'envoyer l\'offre au client (ou enregistrez en brouillon).');

                    return $this->render('quote/create_manual.html.twig', [
                        'form' => $form->createView(),
                        'rmb_rate' => $rmbRate,
                        'users_json' => $this->buildUsersJsonForManualQuote($userRepository, $quoteRepository),
                        'wizard_step' => 2,
                    ]);
                }

                /** @var User|null $selectedUser */
                $selectedUser = $form->get('selectedUser')->getData();
                if ($selectedUser instanceof User) {
                    $quote->setFirstName($selectedUser->getFirstName());
                    $quote->setLastName($selectedUser->getLastName());
                    $quote->setEmail($selectedUser->getEmail());
                    $quote->setPhone($selectedUser->getPhone() ?? $quote->getPhone());
                    $quote->setCompany($selectedUser->getCompany() ?? $quote->getCompany());
                    $quote->setUser($selectedUser);
                    $identityTracker->traceUserIdentity($quote);
                } else {
                    $existingUser = $userRepository->findByEmailOrPhone(
                        (string) $quote->getEmail(),
                        (string) $quote->getPhone()
                    );
                    if ($existingUser) {
                        $quote->setUser($existingUser);
                        $identityTracker->traceUserIdentity($quote);
                    } else {
                        $newUser = new User();
                        $newUser->setEmail($quote->getEmail());
                        $newUser->setFirstName($quote->getFirstName());
                        $newUser->setLastName($quote->getLastName());
                        $newUser->setPhone($quote->getPhone());
                        $newUser->setCompany($quote->getCompany());
                        $randomPassword = bin2hex(random_bytes(8));
                        $newUser->setPassword($passwordHasher->hashPassword($newUser, $randomPassword));
                        $entityManager->persist($newUser);
                        $quote->setUser($newUser);
                        $identityTracker->traceUserIdentity($quote);
                    }
                }

                $quote->setPrivacyPolicy(true);
                $quote->setStatus('pending');

                $uploadDir = $this->getParameter('quote_photos_directory');
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                    throw new \RuntimeException(sprintf('Le répertoire "%s" n\'a pas pu être créé', $uploadDir));
                }

                $filesData = $request->files->get('admin_manual_quote');
                $createdItems = [];
                $lineIndex = 0;
                foreach ($form->get('articleLines') as $lineForm) {
                    $line = $lineForm->getData();
                    if (!is_array($line)) {
                        ++$lineIndex;
                        continue;
                    }

                    $item = new QuoteItem();
                    $item->setProductType($line['productType'] ?? null);
                    $item->setDescription($line['description'] ?? null);
                    $item->setQuantity(isset($line['quantity']) ? (int) $line['quantity'] : null);
                    $quote->addItem($item);

                    $uploadedPhotoFilename = null;
                    if (isset($filesData['articleLines'][$lineIndex]['photoFile']) && $filesData['articleLines'][$lineIndex]['photoFile']) {
                        $photoFile = $filesData['articleLines'][$lineIndex]['photoFile'];
                        $originalFilename = pathinfo($photoFile->getClientOriginalName(), PATHINFO_FILENAME);
                        $safeFilename = $slugger->slug($originalFilename);
                        $newFilename = $safeFilename . '-' . uniqid() . '.' . $photoFile->guessExtension();
                        try {
                            $photoFile->move($uploadDir, $newFilename);
                            $item->setPhotoFilename($newFilename);
                            $uploadedPhotoFilename = $newFilename;

                            // Catalogue PDF = images de la proposition (product_proposals/)
                            $proposalDir = $this->getParameter('product_proposal_images_directory');
                            if (!is_dir($proposalDir) && !mkdir($proposalDir, 0755, true) && !is_dir($proposalDir)) {
                                throw new \RuntimeException(sprintf('Le répertoire "%s" n\'a pas pu être créé', $proposalDir));
                            }
                            $sourcePath = $uploadDir . DIRECTORY_SEPARATOR . $newFilename;
                            $destPath = $proposalDir . DIRECTORY_SEPARATOR . $newFilename;
                            if (!is_file($destPath)) {
                                if (!@copy($sourcePath, $destPath)) {
                                    error_log('Erreur copie photo vers product_proposals: ' . $newFilename);
                                }
                            }
                        } catch (FileException $e) {
                            error_log('Erreur upload photo article: ' . $e->getMessage());
                        }
                    }

                    $proposal = new ProductProposal();
                    $proposal->setQuoteItem($item);
                    if ($uploadedPhotoFilename) {
                        $proposal->addImage($uploadedPhotoFilename);
                    }
                    if (isset($line['unitPrice']) && $line['unitPrice'] !== '' && $line['unitPrice'] !== null) {
                        $proposal->setMaxPrice((string) $line['unitPrice']);
                        $proposal->setMinPrice((string) $line['unitPrice']);
                    }
                    if (!empty($line['dimensions'])) {
                        $proposal->setDimensions((string) $line['dimensions']);
                    }
                    if (isset($line['weight']) && $line['weight'] !== '' && $line['weight'] !== null) {
                        $proposal->setWeight((string) $line['weight']);
                    }
                    $createdItems[] = ['item' => $item, 'proposal' => $proposal];
                    ++$lineIndex;
                }

                if (count($createdItems) === 0) {
                    $this->addFlash('error', 'Ajoutez au moins un article valide.');

                    return $this->render('quote/create_manual.html.twig', [
                        'form' => $form->createView(),
                        'rmb_rate' => $rmbRate,
                        'users_json' => $this->buildUsersJsonForManualQuote($userRepository, $quoteRepository),
                        'wizard_step' => 2,
                    ]);
                }

                $shippingOptionsData = $form->get('shippingOptions')->getData();
                $hasShipping = false;
                if ($shippingOptionsData) {
                    foreach ($shippingOptionsData as $shippingOption) {
                        if ($shippingOption instanceof ShippingOption) {
                            $hasShipping = true;
                            break;
                        }
                    }
                }
                if (!$hasShipping) {
                    $this->addFlash('error', 'Ajoutez au moins un mode de transit.');

                    return $this->render('quote/create_manual.html.twig', [
                        'form' => $form->createView(),
                        'rmb_rate' => $rmbRate,
                        'users_json' => $this->buildUsersJsonForManualQuote($userRepository, $quoteRepository),
                        'wizard_step' => 2,
                    ]);
                }

                $entityManager->persist($quote);
                $entityManager->flush();

                $quoteTrackerService->createInitialHistory($quote, $this->getUser()?->getEmail() ?? 'admin');
                $quoteTrackerService->changeStatus(
                    $quote,
                    'in_progress',
                    'Créé manuellement par l\'admin',
                    $this->getUser()?->getEmail()
                );

                $offer = new QuoteOffer();
                $offer->setQuote($quote);
                $offer->setTitle((string) $form->get('offerTitle')->getData());
                $rate = $form->get('rmbMgaExchangeRate')->getData();
                if ($rate !== null && $rate !== '') {
                    $offer->setRmbMgaExchangeRate((string) $rate);
                }

                foreach ($createdItems as $pair) {
                    $offer->addProductProposal($pair['proposal']);
                }

                foreach ($shippingOptionsData as $shippingOption) {
                    if ($shippingOption instanceof ShippingOption) {
                        $offer->addShippingOption($shippingOption);
                    }
                }

                $quote->setShippingMethod($this->shippingMethodCodesFromOffer($offer));
                $entityManager->flush();

                $offer->calculateTotalPrice();
                $offer->setStatus('draft');
                $entityManager->persist($offer);
                $entityManager->flush();

                try {
                    $pdfPath = $pdfGenerator->generateQuoteOfferPdf($offer);
                    $offer->setPdfFilePath($pdfPath);
                    $entityManager->flush();
                } catch (\Exception $e) {
                    $this->addFlash('error', 'Devis créé mais erreur PDF : ' . $e->getMessage());

                    return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
                }

                if ($action === 'send') {
                    try {
                        $offerMailService->sendOfferPdfToClient($quote, $offer);

                        $offer->setStatus('sent');
                        if ($quoteTrackerService->isTransitionAllowed($quote->getStatus(), 'waiting_customer')) {
                            $quoteTrackerService->changeStatus(
                                $quote,
                                'waiting_customer',
                                'Offre créée manuellement et envoyée au client',
                                $this->getUser()?->getEmail()
                            );
                        }
                        $entityManager->flush();
                        $this->addFlash(
                            'success',
                            sprintf(
                                'Devis %s créé et email envoyé à %s (copie à %s).',
                                $quote->getQuoteNumber(),
                                $quote->getEmail(),
                                QuoteOfferClientPdfMailService::CONTACT_COPY_EMAIL
                            )
                        );
                    } catch (\Exception $e) {
                        $entityManager->flush();
                        $this->addFlash(
                            'error',
                            sprintf(
                                'Devis %s créé avec PDF, mais l\'email n\'a PAS été envoyé (%s). Vous pouvez renvoyer l\'offre depuis la fiche devis.',
                                $quote->getQuoteNumber(),
                                $e->getMessage()
                            )
                        );
                    }
                } else {
                    $entityManager->flush();
                    $this->addFlash(
                        'success',
                        sprintf('Devis %s et offre enregistrés en brouillon (PDF généré). Aucun email envoyé.', $quote->getQuoteNumber())
                    );
                }

                return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
            }
        }

        return $this->render('quote/create_manual.html.twig', [
            'form' => $form->createView(),
            'rmb_rate' => $rmbRate,
            'users_json' => $this->buildUsersJsonForManualQuote($userRepository, $quoteRepository),
            'wizard_step' => $wizardStep,
        ]);
    }

    /**
     * @return list<string>
     */
    private function shippingMethodCodesFromOffer(QuoteOffer $offer): array
    {
        $codes = [];
        foreach ($offer->getShippingOptions() as $option) {
            if ($mode = $this->shipping->findByName($option->getName())) {
                $codes[] = $mode->getCode();
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * @return list<array{id: int, firstName: ?string, lastName: ?string, email: ?string, phone: ?string, company: ?string}>
     */
    private function buildUsersJsonForManualQuote(UserRepository $userRepository, QuoteRepository $quoteRepository): array
    {
        $users = $userRepository->createQueryBuilder('u')
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.firstName', 'ASC')
            ->getQuery()
            ->getResult();

        $ids = [];
        foreach ($users as $user) {
            if ($user->getId() !== null) {
                $ids[] = $user->getId();
            }
        }
        $itemCounts = $quoteRepository->sumItemCountByUserIds($ids);

        $payload = [];
        foreach ($users as $user) {
            /** @var User $user */
            $payload[] = [
                'id' => $user->getId(),
                'firstName' => $user->getFirstName(),
                'lastName' => $user->getLastName(),
                'email' => $user->getEmail(),
                'phone' => $user->getPhone(),
                'company' => $user->getCompany(),
                'priorItems' => $itemCounts[$user->getId()] ?? 0,
            ];
        }

        return $payload;
    }

    private function addDefaultShippingOptionsFromQuote(QuoteOffer $offer, Quote $quote): void
    {
        foreach ($quote->getShippingMethod() as $methodCode) {
            if ($shippingOption = $this->shipping->createOption($methodCode)) {
                $offer->addShippingOption($shippingOption);
            }
        }
    }

    #[Route('/quote/dashboard', name: 'app_quote_dashboard')]
    public function dashboard(Request $request, EntityManagerInterface $entityManager, QuoteFeeCalculator $feeCalculator): Response
    {
        // Vérifier que l'utilisateur a le rôle ROLE_ADMIN
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $search = trim((string) $request->query->get('q', ''));
        
        // Récupération des devis avec items et user pré-chargés (une requête par statut, sans N+1)
        $quoteRepository = $entityManager->getRepository(Quote::class);
        $pendingQuotes = $quoteRepository->findForDashboard(['pending'], 'DESC', $search);
        $inProgressQuotes = $quoteRepository->findForDashboard(['in_progress'], 'DESC', $search);
        $waitingCustomerQuotes = $quoteRepository->findForDashboard(['waiting_customer'], 'DESC', $search);
        $completedQuotes = $quoteRepository->findForDashboard(['completed', 'accepted', 'converted', 'shipped', 'delivered'], 'DESC', $search);
        $rejectedQuotes = $quoteRepository->findForDashboard(['rejected'], 'DESC', $search);

        $allQuotes = array_merge($pendingQuotes, $inProgressQuotes, $waitingCustomerQuotes, $completedQuotes, $rejectedQuotes);

        // Un seul chargement des paramètres + une requête pour les comptes par user (au lieu de N)
        $userIds = array_unique(array_filter(array_map(fn (Quote $q) => $q->getUser()?->getId(), $allQuotes)));
        $userQuotesCountMap = $quoteRepository->countByUserIds($userIds);
        $itemStatsByUser = $quoteRepository->itemStatsByUserIds($userIds);
        $paidItemsByQuoteId = [];

        foreach ($allQuotes as $quote) {
            $userId = $quote->getUser()?->getId() ?? 0;
            $priorItems = QuoteRepository::sumPriorFromRows($quote, $itemStatsByUser[$userId] ?? []);
            $fee = $feeCalculator->calculateFee($quote, $priorItems);
            $paidItemsByQuoteId[$quote->getId()] = $fee['paidItems'];
        }
        $entityManager->flush();

        // IDs des devis "premier devis" du client (pour le badge "1er" sans charger quote.user.quotes)
        $firstQuoteQuoteIds = [];
        foreach ($allQuotes as $quote) {
            $user = $quote->getUser();
            if (!$user || ($userQuotesCountMap[$user->getId()] ?? 0) <= 1) {
                $firstQuoteQuoteIds[] = $quote->getId();
            }
        }

        $activeTab = 'pending';
        if ($search !== '') {
            foreach ([
                'pending' => $pendingQuotes,
                'in-progress' => $inProgressQuotes,
                'waiting-customer' => $waitingCustomerQuotes,
                'completed' => $completedQuotes,
                'rejected' => $rejectedQuotes,
            ] as $tab => $quotes) {
                if (count($quotes) > 0) {
                    $activeTab = $tab;
                    break;
                }
            }
        }

        $quotesCompletedWithoutOfferPdf = $quoteRepository->findCompletedWithoutOfferPdf();

        return $this->render('quote/dashboard.html.twig', [
            'pendingQuotes' => $pendingQuotes,
            'inProgressQuotes' => $inProgressQuotes,
            'waitingCustomerQuotes' => $waitingCustomerQuotes,
            'completedQuotes' => $completedQuotes,
            'rejectedQuotes' => $rejectedQuotes,
            'processedQuotes' => array_merge($completedQuotes, $rejectedQuotes),
            'paidItemsByQuoteId' => $paidItemsByQuoteId,
            'firstQuoteQuoteIds' => $firstQuoteQuoteIds,
            'search' => $search,
            'activeTab' => $activeTab,
            'quotesCompletedWithoutOfferPdf' => $quotesCompletedWithoutOfferPdf,
        ]);
    }

    #[Route('/quote/{id}/resend-offer-email', name: 'app_quote_resend_offer_email', methods: ['POST'])]
    public function resendOfferEmail(
        Request $request,
        Quote $quote,
        QuoteOfferClientPdfMailService $offerMailService,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $allowedStatuses = [
            'waiting_customer',
            'completed',
            'accepted',
            'converted',
            'shipped',
            'delivered',
        ];
        if (!in_array($quote->getStatus(), $allowedStatuses, true)) {
            $this->addFlash('error', 'Cette action n\'est pas disponible pour le statut actuel du devis.');

            return $this->redirectToRoute('app_quote_dashboard');
        }

        if (!$this->isCsrfTokenValid('resend_offer_'.$quote->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_quote_dashboard');
        }

        $offer = $this->findLatestOffer($quote);
        if ($offer === null) {
            $this->addFlash('error', 'Aucune offre n\'est associée à ce devis.');

            return $this->redirectToRoute('app_quote_dashboard');
        }

        try {
            $offerMailService->sendOfferPdfToClient($quote, $offer);
            $entityManager->flush();
            $this->addFlash(
                'success',
                sprintf(
                    'L\'offre a été renvoyée à %s (copie à %s).',
                    $quote->getEmail(),
                    QuoteOfferClientPdfMailService::CONTACT_COPY_EMAIL
                )
            );
        } catch (\Exception $e) {
            $this->addFlash('error', 'Une erreur est survenue lors de l\'envoi de l\'email : '.$e->getMessage());
        }

        return $this->redirectToRoute('app_quote_dashboard');
    }

    private function findLatestOffer(Quote $quote): ?QuoteOffer
    {
        $offers = $quote->getOffers()->toArray();
        if ($offers === []) {
            return null;
        }
        usort($offers, fn (QuoteOffer $a, QuoteOffer $b) => $b->getId() <=> $a->getId());

        return $offers[0];
    }

    #[Route('/quote/{id}/status/{status}', name: 'app_quote_status', methods: ['POST'])]
    public function updateStatus(Request $request, Quote $quote, string $status, QuoteTrackerService $quoteTrackerService): Response
    {
        // Vérifier que l'utilisateur a le rôle ROLE_ADMIN
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('quote_status' . $quote->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_quote_dashboard');
        }
        
        try {
            // Utiliser le service de tracking pour changer le statut
            $quoteTrackerService->changeStatus($quote, $status, null, $this->getUser()?->getEmail());
            
            // Si le statut est "completed", marquer comme traité
            if ($status === 'completed') {
                $quote->setProcessed(true);
                $quoteTrackerService->getEntityManager()->flush();
            }
            
            $this->addFlash('success', 'Le statut du devis a été mis à jour avec succès.');
            
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', 'Erreur lors de la mise à jour du statut : ' . $e->getMessage());
        }
        
        return $this->redirectToRoute('app_quote_dashboard');
    }

    /**
     * Changement de statut depuis le modal de la fiche devis (POST direct).
     */
    #[Route('/quote/{id}/change-status', name: 'app_quote_change_status', methods: ['POST'])]
    public function changeStatusFromModal(Request $request, Quote $quote, QuoteTrackerService $quoteTrackerService): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('change_status' . $quote->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
        }

        $newStatus = trim((string) $request->request->get('status', ''));
        $commentRaw = $request->request->get('comment');
        $comment = is_string($commentRaw) && trim($commentRaw) !== '' ? trim($commentRaw) : null;

        if ($newStatus === '' || $newStatus === $quote->getStatus()) {
            $this->addFlash('info', 'Aucun changement de statut.');

            return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
        }

        try {
            $quoteTrackerService->changeStatus(
                $quote,
                $newStatus,
                $comment,
                $this->getUser()?->getEmail()
            );

            if ($newStatus === 'completed') {
                $quote->setProcessed(true);
                $quoteTrackerService->getEntityManager()->flush();
            }

            $this->addFlash('success', 'Le statut du devis a été mis à jour.');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', 'Erreur lors de la mise à jour du statut : ' . $e->getMessage());
        }

        return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
    }

    #[Route('/quote/{id}/status-update', name: 'app_quote_status_update', methods: ['GET', 'POST'])]
    public function updateStatusWithComment(Request $request, Quote $quote, QuoteTrackerService $quoteTrackerService): Response
    {
        // Vérifier que l'utilisateur a le rôle ROLE_ADMIN
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        // ChoiceType attend label => value
        $statusChoices = array_flip($quoteTrackerService->getValidStatuses());
        
        // Créer un formulaire pour le changement de statut avec commentaire
        $form = $this->createFormBuilder()
            ->add('status', \Symfony\Component\Form\Extension\Core\Type\ChoiceType::class, [
                'label' => 'Nouveau statut',
                'choices' => $statusChoices,
                'data' => $quote->getStatus(),
                'attr' => ['class' => 'form-control']
            ])
            ->add('comment', \Symfony\Component\Form\Extension\Core\Type\TextareaType::class, [
                'label' => 'Commentaire (optionnel)',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                    'placeholder' => 'Ajoutez un commentaire pour expliquer le changement de statut...'
                ]
            ])
            ->add('submit', \Symfony\Component\Form\Extension\Core\Type\SubmitType::class, [
                'label' => 'Mettre à jour le statut',
                'attr' => ['class' => 'btn btn-primary']
            ])
            ->getForm();
        
        $form->handleRequest($request);
        
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $newStatus = $data['status'];
            $comment = $data['comment'];
            
            try {
                // Utiliser le service de tracking pour changer le statut
                $quoteTrackerService->changeStatus($quote, $newStatus, $comment, $this->getUser()?->getEmail());
                
                // Si le statut est "completed", marquer comme traité
                if ($newStatus === 'completed') {
                    $quote->setProcessed(true);
                    $quoteTrackerService->getEntityManager()->flush();
                }
                
                $this->addFlash('success', 'Le statut du devis a été mis à jour avec succès.');
                return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
                
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', 'Erreur lors de la mise à jour du statut : ' . $e->getMessage());
            }
        }
        
        return $this->render('quote/status_update.html.twig', [
            'quote' => $quote,
            'form' => $form->createView(),
            'currentStatus' => $quote->getStatus(),
            'possibleTransitions' => $quoteTrackerService->getPossibleTransitions($quote->getStatus())
        ]);
    }

    #[Route('/quote/{id}/view', name: 'app_quote_view')]
    public function viewQuote(int $id, QuoteFeeCalculator $feeCalculator, EntityManagerInterface $entityManager, QuoteTrackerService $quoteTrackerService, FulfillmentService $fulfillmentService): Response
    {
        // Charger le devis manuellement
        $quote = $entityManager->getRepository(Quote::class)->find($id);
        
        // Vérifier que le devis existe
        if (!$quote) {
            throw $this->createNotFoundException('Devis introuvable.');
        }
        
        // Vérifier que l'utilisateur a le droit de voir ce devis
        $user = $this->getUser();
        
        // Si l'utilisateur n'est pas admin et n'est pas le propriétaire du devis
        if (!$this->isGranted('ROLE_ADMIN') && (!$user || $quote->getUser() !== $user)) {
            throw $this->createAccessDeniedException('Vous n\'êtes pas autorisé à accéder à cette demande de devis.');
        }

        $quoteOfferRepository = $entityManager->getRepository(QuoteOffer::class);

        $offers = $quoteOfferRepository->findByQuote($quote);
        
        // Calculer les frais de devis pour avoir les informations détaillées
        $feeDetails = $feeCalculator->calculateFee($quote);
        
        // Récupérer l'historique des changements de statut
        $statusHistory = $quoteTrackerService->getStatusHistory($quote);
        
        // Sauvegarder les changements potentiels de statut de paiement
        $entityManager->flush();

        $hasOfferPdf = false;
        foreach ($offers as $offer) {
            if ($offer->getPdfFilePath()) {
                $hasOfferPdf = true;
                break;
            }
        }
        $treatedStatuses = ['completed', 'accepted', 'converted', 'shipped', 'delivered'];
        $canReopenForOffer = $this->isGranted('ROLE_ADMIN')
            && in_array($quote->getStatus(), $treatedStatuses, true)
            && !$hasOfferPdf;

        $fulfillment = $fulfillmentService->ensureForQuote($quote);
        $supplyChain = $fulfillment ? \App\SupplyChain\SupplyChain::present($fulfillment->snapshot()) : null;
        
        return $this->render('quote/view.html.twig', [
            'quote' => $quote,
            'feeDetails' => $feeDetails,
            'offers' => $offers,
            'statusHistory' => $statusHistory,
            'quoteTrackerService' => $quoteTrackerService,
            'canReopenForOffer' => $canReopenForOffer,
            'fulfillment' => $fulfillment,
            'supplyChain' => $supplyChain,
            'supplyChainBlocked' => $quote->getStatus() === 'converted' && $fulfillment === null && $quote->isPaymentRequired() && !$quote->isPaid(),
        ]);
    }

    /**
     * Remet un devis traité sans PDF en cours, puis ouvre la création d'offre.
     */
    #[Route('/quote/{id}/reopen-for-offer', name: 'app_quote_reopen_for_offer', methods: ['POST'])]
    public function reopenForOffer(Request $request, Quote $quote, QuoteTrackerService $quoteTrackerService): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('reopen_for_offer' . $quote->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $treatedStatuses = ['completed', 'accepted', 'converted', 'shipped', 'delivered'];
        if (!in_array($quote->getStatus(), $treatedStatuses, true)) {
            $this->addFlash('error', 'Seuls les devis traités peuvent être remis en cours pour générer une offre.');
            return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
        }

        foreach ($quote->getOffers() as $offer) {
            if ($offer->getPdfFilePath()) {
                $this->addFlash('info', 'Ce devis a déjà une offre PDF. Vous pouvez la consulter depuis le suivi ou l’édition de l’offre.');
                return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
            }
        }

        try {
            if ($quote->getStatus() !== 'in_progress') {
                $quoteTrackerService->changeStatus(
                    $quote,
                    'in_progress',
                    'Remis en cours pour générer l\'offre PDF manquante',
                    $this->getUser()?->getEmail() ?? 'admin'
                );
            }
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', 'Impossible de remettre le devis en cours : ' . $e->getMessage());
            return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
        }

        $this->addFlash('success', 'Le devis a été remis en cours. Vous pouvez maintenant créer l\'offre.');

        return $this->redirectToRoute('app_quote_offer_create', ['id' => $quote->getId()]);
    }

    #[Route('/quote/{id}/process', name: 'app_quote_process', methods: ['POST'])]
    public function processQuote(Request $request, Quote $quote, QuoteTrackerService $quoteTrackerService): Response
    {
        // Vérifier que l'utilisateur a le rôle ROLE_ADMIN
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('quote_process' . $quote->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
        }
        
        // Vérifier si un paiement est requis
        if ($quote->isPaymentRequired()) {
            // Si le paiement est requis mais pas encore effectué
            if (!$quote->isPaid()) {
                $this->addFlash('error', 'Ce devis nécessite un paiement avant de pouvoir être traité. Veuillez confirmer le paiement d\'abord.');
                return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
            }
        }
        
        try {
            // Utiliser le service de tracking pour changer le statut
            $quoteTrackerService->changeStatus(
                $quote, 
                'in_progress', 
                'Devis pris en charge par l\'équipe commerciale', 
                $this->getUser()?->getEmail()
            );
            
            $this->addFlash('success', 'Le devis a été marqué comme "En cours de traitement".');
            
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', 'Erreur lors de la mise à jour du statut : ' . $e->getMessage());
        }
        
        // Rediriger vers la page de détail du devis
        return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
    }

    #[Route('/quote/{id}/convert', name: 'app_quote_convert', methods: ['POST'])]
    public function convertQuote(Request $request, Quote $quote, QuoteTrackerService $quoteTrackerService, FulfillmentService $fulfillmentService): Response
    {
        // Vérifier que l'utilisateur a le rôle ROLE_ADMIN
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('quote_convert' . $quote->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
        }
        
        // Vérifier que le devis est accepté
        if ($quote->getStatus() !== 'accepted') {
            $this->addFlash('error', 'Vous ne pouvez convertir que des devis acceptés.');
            return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
        }
        
        try {
            // Utiliser le service de tracking pour changer le statut
            $quoteTrackerService->changeStatus(
                $quote, 
                'converted', 
                'Devis converti en commande - processus d\'achat et d\'expédition lancé', 
                $this->getUser()?->getEmail()
            );
            
            if ($fulfillmentService->ensureForQuote($quote) instanceof \App\Entity\FulfillmentCase) {
                $this->addFlash('success', 'Le devis a été converti en commande. Le suivi logistique est ouvert.');
            } else {
                $this->addFlash('success', 'Le devis a été converti en commande. Confirmez le paiement pour ouvrir le suivi logistique.');
            }
            
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', 'Erreur lors de la conversion : ' . $e->getMessage());
        }
        
        // Rediriger vers la page de détail du devis
        return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
    }

    #[Route('/quote/{id}/mark-as-paid', name: 'app_quote_mark_as_paid')]
    public function markAsPaid(Request $request, Quote $quote, EntityManagerInterface $entityManager, FulfillmentService $fulfillmentService): Response
    {
        // Vérifier que l'utilisateur a le rôle ROLE_ADMIN
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        
        // Vérifier si le paiement est requis
        if (!$quote->isPaymentRequired()) {
            $this->addFlash('warning', 'Ce devis ne nécessite pas de paiement.');
            return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
        }
        
        // Vérifier si le devis est déjà payé
        if ($quote->isPaid()) {
            $this->addFlash('info', 'Ce devis a déjà été marqué comme payé.');
            return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
        }
        
        // Créer un formulaire pour les informations de paiement
        $form = $this->createFormBuilder($quote)
            ->add('transactionReference', TextType::class, [
                'label' => 'Référence de transaction',
                'required' => true,
                'attr' => ['class' => 'form-control']
            ])
            ->add('paymentDate', DateTimeType::class, [
                'label' => 'Date de paiement',
                'required' => true,
                'widget' => 'single_text',
                'attr' => ['class' => 'form-control'],
                'data' => new \DateTime()
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'Confirmer le paiement',
                'attr' => ['class' => 'btn btn-success']
            ])
            ->getForm();
        
        $form->handleRequest($request);
        
        if ($form->isSubmitted() && $form->isValid()) {
            $previousStatus = (string) $quote->getStatus();

            // Marquer le devis comme payé
            $quote->setPaymentStatus('completed');

            // Historiser explicitement la confirmation de paiement (sans changer le statut métier du devis)
            $history = new QuoteStatusHistory();
            $history->setQuote($quote);
            $history->setOldStatus($previousStatus);
            $history->setNewStatus($previousStatus);
            $history->setChangedBy($this->getUser()?->getEmail() ?? 'system');
            $history->setComment(sprintf(
                'Paiement confirme (reference: %s, date: %s).',
                $quote->getTransactionReference() ?? 'N/A',
                $quote->getPaymentDate()?->format('d/m/Y H:i') ?? 'N/A'
            ));
            $entityManager->persist($history);

            $entityManager->flush();
            if ($quote->getStatus() === 'converted') {
                $fulfillmentService->ensureForQuote($quote);
            }
            
            $this->addFlash('success', 'Le paiement du devis a été confirmé. Vous pouvez maintenant le traiter.');
            return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
        }
        
        return $this->render('quote/mark_as_paid.html.twig', [
            'quote' => $quote,
            'form' => $form->createView()
        ]);
    }
} 