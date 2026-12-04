<?php

namespace App\Controller;

use App\Service\PapiPaymentService;
use App\Service\PapiSandbox;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Checkout Papi dans l'application (PAPI_CHECKOUT_MODE=api|local).
 *
 *  - api   : vrai appel à la Payment API de Papi (sandbox ou production selon PAPI_API_KEY).
 *  - local : fausse page, aucun appel à Papi (hors prod uniquement).
 *
 * Dans les deux cas, le résultat est rejoué dans PapiNotificationController par une
 * sous-requête interne signée : mêmes handlers que le vrai webhook (idempotents), ce qui
 * marche aussi quand Papi ne peut pas joindre une machine locale.
 */
class PapiSandboxController extends AbstractController
{
    private const PROVIDERS = [
        'MVOLA' => 'MVola',
        'ORANGE_MONEY' => 'Orange Money',
        'AIRTEL_MONEY' => 'Airtel Money',
    ];

    private const MIN_AMOUNT = 300;

    public function __construct(
        private PapiSandbox $sandbox,
        private PapiPaymentService $papi,
        private LoggerInterface $logger,
    ) {
    }

    #[Route('/paiement-papi/{token}', name: 'app_papi_sandbox_pay', requirements: ['token' => '[A-Za-z0-9_.\-]+'], methods: ['GET', 'POST'])]
    public function pay(string $token, Request $request, HttpKernelInterface $kernel): Response
    {
        $payment = $this->requirePayment($token);

        $provider = isset(self::PROVIDERS[$payment['provider'] ?? '']) ? $payment['provider'] : 'MVOLA';
        $defaultPhone = PapiSandbox::TEST_PHONES[$provider];
        $apiMode = $this->sandbox->isApiCheckout();
        $canEditAmount = $this->sandbox->canEditAmount();
        $orderAmount = (int) round((float) $payment['amount']);

        if ($request->isMethod('POST')) {
            $chosen = (string) $request->request->get('provider', $provider);
            if (isset(self::PROVIDERS[$chosen])) {
                $payment['provider'] = $chosen;
            }
            $phone = trim((string) $request->request->get('phone', '')) ?: $defaultPhone;

            $amount = $orderAmount;
            if ($canEditAmount && $request->request->has('amount')) {
                $amount = (int) preg_replace('/\D+/', '', (string) $request->request->get('amount'));
            }

            if ($apiMode) {
                return $this->payViaApi($token, $payment, $amount, $phone, $request, $kernel);
            }

            return $this->payViaLocalSimulation($token, $payment, $amount, $phone, $request, $kernel);
        }

        return $this->render('papi_sandbox/pay.html.twig', [
            'token' => $token,
            'payment' => $payment,
            'provider' => $provider,
            'providers' => self::PROVIDERS,
            'defaultPhone' => $defaultPhone,
            'testPhones' => PapiSandbox::TEST_PHONES,
            'scenarios' => PapiSandbox::SCENARIOS,
            'apiMode' => $apiMode,
            'canEditAmount' => $canEditAmount,
            'orderAmount' => $orderAmount,
            'minAmount' => self::MIN_AMOUNT,
        ]);
    }

    #[Route('/paiement-papi/{token}/attente', name: 'app_papi_sandbox_wait', requirements: ['token' => '[A-Za-z0-9_.\-]+'], methods: ['GET'])]
    public function wait(string $token): Response
    {
        $payment = $this->requirePayment($token);

        return $this->render('papi_sandbox/wait.html.twig', [
            'token' => $token,
            'payment' => $payment,
            'providerLabel' => self::PROVIDERS[$payment['provider'] ?? ''] ?? 'mobile money',
            'amount' => (int) ($payment['paidAmount'] ?? round((float) $payment['amount'])),
        ]);
    }

    /** Polling (Payment API). Quand le statut devient final, rejoue la notification puis indique où aller. */
    #[Route('/paiement-papi/{token}/statut', name: 'app_papi_sandbox_status', requirements: ['token' => '[A-Za-z0-9_.\-]+'], methods: ['GET'])]
    public function status(string $token, HttpKernelInterface $kernel): JsonResponse
    {
        $payment = $this->requirePayment($token);
        if (!$this->sandbox->isApiCheckout()) {
            throw $this->createNotFoundException();
        }

        try {
            $data = $this->papi->getPayment((string) $payment['reference']);
        } catch (\Throwable $e) {
            return new JsonResponse(['status' => 'ERROR', 'message' => $e->getMessage()], 502);
        }

        $status = (string) ($data['paymentStatus'] ?? 'PENDING');
        if ($status === 'PENDING') {
            return new JsonResponse(['status' => 'PENDING']);
        }

        $this->forwardToWebhook($payment, $this->sandbox->notificationFromPayment($data), $kernel);

        return new JsonResponse([
            'status' => $status,
            'message' => $data['error']['message'] ?? null,
            'redirect' => $status === 'SUCCESS' ? ($payment['successUrl'] ?? null) : ($payment['failureUrl'] ?? null),
        ]);
    }

    /** @return array<string, mixed> */
    private function requirePayment(string $token): array
    {
        if (!$this->sandbox->isEnabled()) {
            throw $this->createNotFoundException();
        }

        $payment = $this->sandbox->decode($token);
        if ($payment === null) {
            throw $this->createNotFoundException('Lien de paiement invalide ou expiré.');
        }

        return $payment;
    }

    /** @param array<string, mixed> $payment */
    private function payViaApi(string $token, array $payment, int $amount, string $phone, Request $request, HttpKernelInterface $kernel): Response
    {
        $method = (string) $payment['provider'];
        $code = trim((string) $request->request->get('temporary_code', ''));

        if ($amount < self::MIN_AMOUNT) {
            $this->addFlash('danger', sprintf('Le montant minimum est de %d Ar.', self::MIN_AMOUNT));

            return $this->redirectToRoute('app_papi_sandbox_pay', ['token' => $token]);
        }
        if ($method === 'ORANGE_MONEY' && $code === '') {
            $this->addFlash('danger', 'Orange Money: saisissez le code temporaire obtenu en composant #144*3*3#.');

            return $this->redirectToRoute('app_papi_sandbox_pay', ['token' => $token]);
        }

        try {
            $data = $this->papi->initiatePayment(
                $method,
                $amount,
                (string) $payment['reference'],
                (string) ($payment['description'] ?? $payment['reference']),
                (string) ($payment['clientName'] ?? 'Client'),
                $phone,
                $method === 'ORANGE_MONEY' ? $code : null,
                $payment['notificationUrl'] ?? null,
            );
        } catch (\RuntimeException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_papi_sandbox_pay', ['token' => $token]);
        }

        $status = (string) ($data['paymentStatus'] ?? 'FAILED');
        if ($status === 'PENDING') {
            // MVola / Airtel : le client valide avec son code PIN sur son téléphone.
            return $this->redirectToRoute('app_papi_sandbox_wait', ['token' => $token]);
        }

        $this->forwardToWebhook($payment, $this->sandbox->notificationFromPayment($data), $kernel);

        if ($status === 'SUCCESS') {
            return new RedirectResponse($payment['successUrl'] ?: $this->generateUrl('app_home'));
        }

        $this->addFlash('danger', 'Paiement refusé: ' . ($data['error']['message'] ?? 'raison inconnue') . '.');

        return $this->redirectToRoute('app_papi_sandbox_pay', ['token' => $token]);
    }

    /** @param array<string, mixed> $payment */
    private function payViaLocalSimulation(string $token, array $payment, int $amount, string $phone, Request $request, HttpKernelInterface $kernel): Response
    {
        $scenario = (string) $request->request->get('scenario', 'success');
        if (!isset(PapiSandbox::SCENARIOS[$scenario])) {
            $scenario = 'success';
        }
        $payment['amount'] = $amount;

        $this->forwardToWebhook($payment, $this->sandbox->buildNotification($payment, $scenario, $phone), $kernel);

        $target = $scenario === 'success' ? ($payment['successUrl'] ?? null) : ($payment['failureUrl'] ?? null);

        return new RedirectResponse($target ?: $this->generateUrl('app_home'));
    }

    /**
     * Sous-requête interne signée vers le webhook : même code que la vraie notification, sans
     * dépendre d'un second worker HTTP (le serveur PHP intégré est mono-processus).
     *
     * @param array<string, mixed> $payment
     * @param array<string, mixed> $notification
     */
    private function forwardToWebhook(array $payment, array $notification, HttpKernelInterface $kernel): void
    {
        if (empty($payment['notificationUrl'])) {
            return;
        }

        $body = json_encode($notification, JSON_THROW_ON_ERROR);
        $webhook = Request::create(
            $payment['notificationUrl'],
            'POST',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_PAPI_SIGNATURE' => $this->sandbox->signatureHeader($body),
            ],
            $body
        );
        $response = $kernel->handle($webhook, HttpKernelInterface::SUB_REQUEST);

        $this->logger->info('Papi checkout: notification rejouée en interne', [
            'reference' => $payment['reference'],
            'payment_status' => $notification['paymentStatus'] ?? null,
            'webhook_http_status' => $response->getStatusCode(),
        ]);
    }
}
