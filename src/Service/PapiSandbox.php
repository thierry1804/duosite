<?php

namespace App\Service;

use App\Repository\SiteContactSettingsRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Checkout Papi dans l'application (le client ne quitte pas le site). PAPI_CHECKOUT_MODE :
 *  - "" (défaut)  : désactivé, lien hébergé Papi classique (redirection).
 *  - "api"        : formulaire dans l'app + vraie Payment API Papi (sandbox ou production selon la clé).
 *                   Hors prod, le montant à payer est modifiable (tests).
 *  - "local"      : fausse page de paiement, aucun appel à Papi. Ignoré en prod (on ne doit jamais
 *                   pouvoir fabriquer un faux paiement en production).
 *
 * L'état du paiement (montant, référence, URLs de retour) n'est pas stocké : il voyage dans un
 * jeton signé (HMAC) placé dans l'URL de la fausse page de paiement.
 */
class PapiSandbox
{
    /**
     * Scénarios simulés. Les numéros reprennent la convention de test de Papi
     * (dernier chiffre : 1 succès, 2 solde insuffisant, 3 numéro invalide, 4 compte bloqué).
     */
    public const SCENARIOS = [
        'success' => ['label' => 'Paiement réussi', 'status' => 'SUCCESS', 'message' => 'Paiement effectué.'],
        'pending' => ['label' => 'Paiement en attente (le client n\'a pas encore validé)', 'status' => 'PENDING', 'message' => 'En attente de confirmation du client.'],
        'insufficient' => ['label' => 'Solde insuffisant', 'status' => 'FAILED', 'message' => 'Solde insuffisant.'],
        'invalid_phone' => ['label' => 'Numéro invalide', 'status' => 'FAILED', 'message' => 'Numéro de téléphone invalide.'],
        'blocked' => ['label' => 'Compte bloqué', 'status' => 'FAILED', 'message' => 'Compte bloqué.'],
    ];

    /** Numéros de test Papi par prestataire (succès). */
    public const TEST_PHONES = [
        'MVOLA' => '0341230001',
        'ORANGE_MONEY' => '0321230001',
        'AIRTEL_MONEY' => '0331230001',
    ];

    private string $envMode;
    private bool $isProd;
    private ?string $resolvedMode = null;

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private string $webhookSecret,
        private string $appSecret,
        string $mode,
        string $environment,
        private ?SiteContactSettingsRepository $settingsRepository = null,
    ) {
        $this->isProd = $environment === 'prod';
        $this->envMode = $mode;
    }

    /** Mode issu de l'environnement, sans le réglage admin. */
    public function envCheckoutMode(): string
    {
        return $this->normalize($this->envMode);
    }

    public function isEnabled(): bool
    {
        return $this->resolveMode() !== '';
    }

    /** Fausse page locale, aucun appel à Papi. */
    public function isLocalSimulation(): bool
    {
        return $this->resolveMode() === 'local';
    }

    /** Formulaire dans l'app + vraie Payment API Papi. */
    public function isApiCheckout(): bool
    {
        return $this->resolveMode() === 'api';
    }

    /** Montant libre pour les tests : jamais en production. */
    public function canEditAmount(): bool
    {
        return $this->isEnabled() && !$this->isProd;
    }

    /**
     * Même contrat que PapiPaymentService::createPaymentLink().
     *
     * @return array{paymentLink: string, shortLink: string, notificationToken: string, isTestMode: bool}
     */
    public function createLink(
        float $amount,
        string $clientName,
        string $reference,
        string $description,
        ?string $notificationUrl,
        ?string $successUrl,
        ?string $failureUrl,
        ?string $provider,
    ): array {
        $token = $this->encode([
            'amount' => $amount,
            'clientName' => $clientName,
            'reference' => $reference,
            'description' => $description,
            'notificationUrl' => $notificationUrl,
            'successUrl' => $successUrl,
            'failureUrl' => $failureUrl,
            'provider' => $provider,
            'iat' => time(),
        ]);

        $url = $this->urlGenerator->generate('app_papi_sandbox_pay', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);

        return [
            'paymentLink' => $url,
            'shortLink' => $url,
            'notificationToken' => bin2hex(random_bytes(16)),
            'isTestMode' => true,
        ];
    }

    /**
     * @return array<string, mixed>|null null si le jeton est invalide, falsifié ou expiré (24 h)
     */
    public function decode(string $token): ?array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$encoded, $signature] = $parts;
        if (!hash_equals($this->sign($encoded), $signature)) {
            return null;
        }

        $json = base64_decode(strtr($encoded, '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);
        if (!is_array($data) || !isset($data['reference'], $data['amount'], $data['iat'])) {
            return null;
        }
        if (time() - (int) $data['iat'] > 86400) {
            return null;
        }

        return $data;
    }

    /**
     * Construit le corps de notification tel que Papi l'enverrait.
     *
     * @param array<string, mixed> $payment contenu décodé du jeton
     *
     * @return array<string, mixed>
     */
    public function buildNotification(array $payment, string $scenario, string $phone): array
    {
        $def = self::SCENARIOS[$scenario] ?? self::SCENARIOS['success'];

        return [
            'paymentStatus' => $def['status'],
            'paymentMethod' => $payment['provider'] ?? 'MVOLA',
            'currency' => 'MGA',
            'displayCurrency' => 'MGA',
            'amount' => $payment['amount'],
            'estimatedAmount' => $payment['amount'],
            'fee' => 0,
            'clientName' => $payment['clientName'] ?? '',
            'description' => $payment['description'] ?? '',
            'merchantPaymentReference' => $payment['reference'],
            'paymentReference' => 'sandbox-' . bin2hex(random_bytes(8)),
            'notificationToken' => bin2hex(random_bytes(16)),
            'message' => $def['message'],
            'payerEmail' => null,
            'payerPhone' => $phone,
        ];
    }

    /**
     * Transforme la réponse de la Payment API en corps de notification équivalent au webhook Papi.
     *
     * @param array<string, mixed> $paymentData data renvoyé par POST/GET /v1/payments
     *
     * @return array<string, mixed>
     */
    public function notificationFromPayment(array $paymentData): array
    {
        return [
            'paymentStatus' => $paymentData['paymentStatus'] ?? 'PENDING',
            'paymentMethod' => $paymentData['paymentMethod'] ?? null,
            'currency' => $paymentData['currency'] ?? 'MGA',
            'amount' => $paymentData['amount'] ?? null,
            'fee' => $paymentData['payerFee'] ?? 0,
            'clientName' => $paymentData['clientName'] ?? '',
            'description' => $paymentData['description'] ?? '',
            'merchantPaymentReference' => $paymentData['reference'] ?? null,
            'paymentReference' => $paymentData['papiPaymentReference'] ?? null,
            'notificationToken' => $paymentData['notificationToken'] ?? null,
            'message' => $paymentData['error']['message'] ?? null,
            'payerPhone' => $paymentData['phoneNumber'] ?? null,
        ];
    }

    /** En-tête X-Papi-Signature valide pour ce corps brut (même algorithme que Papi). */
    public function signatureHeader(string $rawBody): string
    {
        $t = (string) time();

        return sprintf('t=%s,v1=%s', $t, hash_hmac('sha256', $t . '.' . $rawBody, $this->webhookSecret));
    }

    /** @param array<string, mixed> $payload */
    private function encode(array $payload): string
    {
        $encoded = rtrim(strtr(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $encoded . '.' . $this->sign($encoded);
    }

    private function sign(string $encoded): string
    {
        return hash_hmac('sha256', $encoded, $this->appSecret);
    }

    private function resolveMode(): string
    {
        if ($this->resolvedMode !== null) {
            return $this->resolvedMode;
        }

        $raw = $this->envMode;
        if ($this->settingsRepository !== null) {
            $stored = $this->settingsRepository->getSettings()->getPapiCheckoutMode();
            if ($stored !== null && $stored !== '') {
                $raw = $stored;
            }
        }

        return $this->resolvedMode = $this->normalize($raw);
    }

    private function normalize(string $mode): string
    {
        $mode = strtolower(trim($mode));

        return match (true) {
            $mode === 'api' => 'api',
            $mode === 'local' && !$this->isProd => 'local',
            default => '',
        };
    }
}
