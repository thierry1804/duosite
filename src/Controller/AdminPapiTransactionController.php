<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\ImportOrderRepository;
use App\Repository\PapiPaymentRepository;
use App\Repository\QuoteRepository;
use App\Service\PapiPaymentService;
use App\Service\PapiSandbox;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route('/admin/papi-transactions')]
class AdminPapiTransactionController extends AbstractController
{
    private const TEST_AMOUNT = 300;

    public function __construct(
        private QuoteRepository $quoteRepository,
        private ImportOrderRepository $importOrderRepository,
        private PapiPaymentService $papi,
        private PapiSandbox $sandbox,
        private PapiPaymentRepository $ledger,
    ) {
    }

    #[Route('', name: 'app_admin_papi_transactions', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $this->synchronize();
        $quoteIds = $this->quoteRepository->mapIdsByQuoteNumber();

        $rows = [];
        foreach ($this->ledger->findPayments() as $payment) {
            $rows[] = [
                'payment' => $payment,
                'quoteId' => $quoteIds[$payment->getReference()] ?? null,
            ];
        }

        return $this->render('admin/papi_transactions.html.twig', [
            'rows' => $rows,
            'testResult' => $this->readTestResult((string) $request->query->get('testRef', '')),
            'checkoutReady' => $this->sandbox->isApiCheckout(),
        ]);
    }

    /** Ajoute au registre un paiement fait avant son existence ou en dehors du site. */
    #[Route('/import', name: 'app_admin_papi_transactions_import', methods: ['POST'])]
    public function import(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('papi_import', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de formulaire invalide.');
        }

        $reference = trim((string) $request->request->get('reference', ''));
        $payment = $reference === '' ? null : $this->papi->findKnownPayments([$reference])[$reference] ?? null;

        if ($payment === null) {
            $this->addFlash('danger', 'Papi ne connaît aucun paiement pour cette référence marchand.');
        } else {
            $this->ledger->record($reference, $payment);
            $this->addFlash('success', sprintf('Paiement %s ajouté.', $reference));
        }

        return $this->redirectToRoute('app_admin_papi_transactions');
    }

    /** Relit chez Papi les références qui ne sont pas encore enregistrées comme payées. */
    private function synchronize(): void
    {
        $references = array_diff(
            array_merge(
                $this->ledger->listUnsettledReferences(),
                $this->quoteRepository->listQuoteNumbersByPaymentStatus(['pending', 'completed']),
                $this->importOrderRepository->listOrderNumbers()
            ),
            $this->ledger->listSettledReferences()
        );

        foreach ($this->papi->findKnownPayments(array_values($references)) as $reference => $payment) {
            $this->ledger->record((string) $reference, $payment);
        }
    }

    #[Route('/test', name: 'app_admin_papi_transactions_test', methods: ['POST'])]
    public function test(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('papi_test', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de formulaire invalide.');
        }

        if (!$this->sandbox->isApiCheckout()) {
            $this->addFlash('danger', 'Activez « Paiement sur le site (API Papi) » dans Coordonnées du site.');

            return $this->redirectToRoute('app_admin_papi_transactions');
        }

        $reference = 'PAPI-TEST-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2));
        $returnUrl = $this->generateUrl(
            'app_admin_papi_transactions',
            ['testRef' => $reference],
            UrlGeneratorInterface::ABSOLUTE_URL
        );
        $admin = $this->getUser();
        $clientName = 'Admin Duo Import';
        if ($admin instanceof User) {
            $clientName = trim(($admin->getFirstName() ?? '') . ' ' . ($admin->getLastName() ?? '')) ?: $clientName;
        }

        try {
            $link = $this->papi->createPaymentLink(
                (float) self::TEST_AMOUNT,
                $clientName,
                $reference,
                'Test paiement réel DUOIM',
                $this->generateUrl('app_papi_notification', [], UrlGeneratorInterface::ABSOLUTE_URL),
                $returnUrl,
                $returnUrl
            );
        } catch (\Throwable $e) {
            $this->addFlash('danger', 'Impossible de préparer le paiement test : ' . $e->getMessage());

            return $this->redirectToRoute('app_admin_papi_transactions');
        }

        return $this->redirect($link['paymentLink']);
    }

    /** @return array<string, mixed>|null */
    private function readTestResult(string $testRef): ?array
    {
        if (!preg_match('/^PAPI-TEST-\d{8}-\d{6}-[a-f0-9]{4}$/', $testRef)) {
            return null;
        }

        $payment = $this->readPayment($testRef);

        return [
            'reference' => $testRef,
            'payment' => $payment,
        ];
    }

    /** @return array<string, mixed> */
    private function readPayment(string $reference): array
    {
        try {
            return [
                'error' => null,
                'data' => $this->papi->getPayment($reference),
            ];
        } catch (\Throwable $e) {
            return [
                'error' => $e->getMessage(),
                'data' => null,
            ];
        }
    }
}
