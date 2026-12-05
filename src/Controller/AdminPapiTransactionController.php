<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\ImportOrderRepository;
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
    ) {
    }

    #[Route('', name: 'app_admin_papi_transactions', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $quoteIds = $this->quoteRepository->mapIdsByQuoteNumber();
        $payments = $this->papi->findKnownPayments(array_merge(
            $this->quoteRepository->listQuoteNumbersByPaymentStatus(['pending', 'completed']),
            $this->importOrderRepository->listOrderNumbers()
        ));

        $rows = [];
        foreach ($payments as $reference => $payment) {
            $rows[] = [
                'reference' => $reference,
                'payment' => $payment,
                'quoteId' => $quoteIds[$reference] ?? null,
                'paidAt' => $this->paidAt($payment, null),
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            return ($b['paidAt']?->getTimestamp() ?? 0) <=> ($a['paidAt']?->getTimestamp() ?? 0);
        });

        return $this->render('admin/papi_transactions.html.twig', [
            'rows' => $rows,
            'testResult' => $this->readTestResult((string) $request->query->get('testRef', '')),
            'checkoutReady' => $this->sandbox->isApiCheckout(),
        ]);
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

    private function paidAt(array $payment, ?\DateTimeImmutable $fallback): ?\DateTimeImmutable
    {
        $createdAt = $payment['createdAt'] ?? $payment['linkCreationDateTime'] ?? null;
        if (is_numeric($createdAt)) {
            $seconds = (int) $createdAt;
            if ($seconds > 9999999999) {
                $seconds = (int) floor($seconds / 1000);
            }

            return (new \DateTimeImmutable('@' . $seconds))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        }

        return $fallback;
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
