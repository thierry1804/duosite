<?php

namespace App\Service;

use App\Repository\PapiPaymentRepository;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Passerelle de paiement mobile money Papi (MVola, Orange Money, Airtel Money) pour Madagascar.
 *
 * @see https://docs.papi.mg/docs/quickstart
 * @see https://docs.papi.mg/docs/developper-guide/securing-notifications
 */
class PapiPaymentService
{
    private const SIGNATURE_TOLERANCE_SECONDS = 300;

    public function __construct(
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
        private string $apiKey,
        private string $webhookSecret,
        private string $apiBaseUrl = 'https://app.papi.mg/engine/api',
        private ?PapiSandbox $sandbox = null,
        private ?PapiPaymentRepository $ledger = null,
    ) {
    }

    /**
     * Crée un lien de paiement à envoyer/rediriger vers le client.
     *
     * @param string|null $provider Restreint le lien à un prestataire : MVOLA, AIRTEL_MONEY, ORANGE_MONEY, BRED.
     *                               Laisser null pour que le client choisisse sur la page de paiement.
     *
     * @return array{paymentLink: string, shortLink: string, notificationToken: string, isTestMode: bool}
     *
     * @throws \RuntimeException si Papi renvoie une erreur
     */
    public function createPaymentLink(
        float $amount,
        string $clientName,
        string $reference,
        string $description,
        ?string $notificationUrl = null,
        ?string $successUrl = null,
        ?string $failureUrl = null,
        ?string $provider = null,
    ): array {
        if (!$this->sandbox?->isLocalSimulation()) {
            $this->ledger?->record($reference, ['clientName' => $clientName, 'amount' => $amount]);
        }

        if ($this->sandbox?->isEnabled()) {
            return $this->sandbox->createLink(
                $amount,
                $clientName,
                $reference,
                $description,
                $notificationUrl,
                $successUrl,
                $failureUrl,
                $provider
            );
        }

        $body = array_filter([
            'amount' => $amount,
            'clientName' => $clientName,
            'reference' => $reference,
            'description' => $description,
            'notificationUrl' => $notificationUrl,
            'successUrl' => $successUrl,
            'failureUrl' => $failureUrl,
            'provider' => $provider,
        ], static fn ($v) => $v !== null);

        try {
            $response = $this->httpClient->request('POST', $this->apiBaseUrl . '/payment-links', [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Token' => $this->apiKey,
                ],
                'json' => $body,
            ]);

            $statusCode = $response->getStatusCode();
            $data = $response->toArray(false);

            if ($statusCode !== 200) {
                $this->logger->error('Papi: échec de création du lien de paiement', [
                    'status' => $statusCode,
                    'reference' => $reference,
                    'response' => $data,
                ]);
                throw new \RuntimeException(sprintf('Papi: création du lien de paiement échouée (HTTP %d).', $statusCode));
            }

            $this->logger->info('Papi: lien de paiement créé', [
                'reference' => $reference,
                'is_test_mode' => $data['data']['isTestMode'] ?? null,
            ]);

            return $data['data'];
        } catch (\Symfony\Contracts\HttpClient\Exception\ExceptionInterface $e) {
            $this->logger->error('Papi: erreur réseau lors de la création du lien de paiement', [
                'reference' => $reference,
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Papi: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Payment API (paiement direct, sans page hébergée) : initie un paiement mobile money.
     * Fonctionne avec une clé sandbox (paiements de test) ou production (paiements réels).
     *
     * Renvoie toujours HTTP 200 côté Papi, même pour un refus : lire `paymentStatus`
     * (PENDING / SUCCESS / FAILED) et `error` (code, source, message) dans le résultat.
     *
     * @param string      $paymentMethod MVOLA, AIRTEL_MONEY ou ORANGE_MONEY
     * @param int         $amount        Entier en Ar, minimum 300, hors frais payeur
     * @param string|null $temporaryCode Orange Money uniquement (code obtenu via #144*3*3#)
     *
     * @return array<string, mixed> data : papiPaymentReference, reference, paymentStatus, amount, payerFee, totalAmount, error, ...
     *
     * @throws \RuntimeException si Papi rejette la requête (400/401/409...) ou injoignable
     */
    public function initiatePayment(
        string $paymentMethod,
        int $amount,
        string $reference,
        string $description,
        string $clientName,
        string $phoneNumber,
        ?string $temporaryCode = null,
        ?string $notificationUrl = null,
    ): array {
        $body = array_filter([
            'paymentMethod' => $paymentMethod,
            'amount' => $amount,
            'currency' => 'MGA',
            'reference' => $reference,
            'description' => $description,
            'clientName' => $clientName,
            'phoneNumber' => $phoneNumber,
            'temporaryCode' => $temporaryCode,
            'notificationUrl' => $notificationUrl,
        ], static fn ($v) => $v !== null && $v !== '');

        $this->ledger?->record($reference, ['clientName' => $clientName, 'amount' => $amount, 'phoneNumber' => $phoneNumber]);

        $data = $this->paymentApiRequest('POST', '/v1/payments', $reference, ['json' => $body]);
        $this->ledger?->record($reference, $data);

        return $data;
    }

    /**
     * Payment API : relit un paiement direct via votre référence (utile pour le polling).
     *
     * @return array<string, mixed>
     */
    public function getPayment(string $reference): array
    {
        return $this->paymentApiRequest('GET', '/v1/payments/' . rawurlencode($reference), $reference);
    }

    /**
     * Paiement connu de Papi pour cette référence marchand, ou null s'il n'existe pas.
     * Essaie le paiement direct, puis le lien de paiement. Un lien jamais payé ne compte pas.
     *
     * @return array<string, mixed>|null
     */
    public function findKnownPayment(string $reference): ?array
    {
        foreach ([
            '/v1/payments/' . rawurlencode($reference),
            '/payment-links/' . rawurlencode($reference),
        ] as $path) {
            try {
                $response = $this->httpClient->request('GET', $this->apiBaseUrl . $path, [
                    'headers' => [
                        'Token' => $this->apiKey,
                        'Accept' => 'application/json',
                    ],
                ]);
            } catch (\Symfony\Contracts\HttpClient\Exception\ExceptionInterface $e) {
                $this->logger->error('Papi: erreur réseau lors de la lecture d\'un paiement', [
                    'path' => $path,
                    'reference' => $reference,
                    'error' => $e->getMessage(),
                ]);
                continue;
            }

            if ($response->getStatusCode() !== 200) {
                continue;
            }

            $data = $response->toArray(false);
            $payload = $data['data'] ?? null;
            if (!is_array($payload)) {
                continue;
            }

            $status = $payload['paymentStatus'] ?? null;
            if (!is_string($status) || $status === '') {
                continue;
            }

            return $payload;
        }

        return null;
    }

    /**
     * Paiements Papi existants parmi ces références marchandes.
     * Les références inconnues de Papi sont absentes du résultat.
     *
     * @param list<string> $references
     *
     * @return array<string, array<string, mixed>>
     */
    public function findKnownPayments(array $references): array
    {
        $references = array_values(array_unique(array_filter(
            $references,
            static fn ($reference) => is_string($reference) && $reference !== ''
        )));

        $found = $this->requestPayments($references, '/v1/payments/');
        $missing = array_values(array_diff($references, array_keys($found)));
        foreach ($this->requestPayments($missing, '/payment-links/') as $reference => $payload) {
            $found[$reference] = $payload;
        }

        return $found;
    }

    /**
     * @param list<string> $references
     *
     * @return array<string, array<string, mixed>>
     */
    private function requestPayments(array $references, string $prefix): array
    {
        if ($references === []) {
            return [];
        }

        $responses = [];
        foreach ($references as $reference) {
            $responses[$reference] = $this->httpClient->request(
                'GET',
                $this->apiBaseUrl . $prefix . rawurlencode($reference),
                [
                    'headers' => [
                        'Token' => $this->apiKey,
                        'Accept' => 'application/json',
                    ],
                    'timeout' => 20,
                ]
            );
        }

        $found = [];
        foreach ($responses as $reference => $response) {
            try {
                if ($response->getStatusCode() !== 200) {
                    continue;
                }
                $data = $response->toArray(false);
            } catch (\Throwable) {
                continue;
            }

            $payload = $data['data'] ?? null;
            if (!is_array($payload)) {
                continue;
            }

            $status = $payload['paymentStatus'] ?? null;
            if (!is_string($status) || $status === '') {
                continue;
            }

            if (!isset($payload['reference']) && isset($payload['merchantPaymentReference'])) {
                $payload['reference'] = $payload['merchantPaymentReference'];
            }

            $found[$reference] = $payload;
        }

        return $found;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function paymentApiRequest(string $method, string $path, string $reference, array $options = []): array
    {
        $options['headers'] = ['Token' => $this->apiKey, 'Content-Type' => 'application/json'];

        try {
            $response = $this->httpClient->request($method, $this->apiBaseUrl . $path, $options);
            $statusCode = $response->getStatusCode();
            $data = $response->toArray(false);

            if ($statusCode !== 200) {
                $message = $data['error']['message'] ?? sprintf('HTTP %d', $statusCode);
                $this->logger->error('Papi Payment API: requête refusée', [
                    'path' => $path,
                    'status' => $statusCode,
                    'reference' => $reference,
                    'response' => $data,
                ]);
                throw new \RuntimeException('Papi: ' . $message . ' (' . ($data['error']['code'] ?? $statusCode) . ')');
            }

            return $data['data'] ?? [];
        } catch (\Symfony\Contracts\HttpClient\Exception\ExceptionInterface $e) {
            $this->logger->error('Papi Payment API: erreur réseau', [
                'path' => $path,
                'reference' => $reference,
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Papi: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Relit l'état d'un lien de paiement via votre référence marchand.
     * À utiliser quand une notification n'est jamais arrivée (serveur down, etc.).
     *
     * @return array{linkStatus: string, paymentStatus: ?string}
     */
    public function getPaymentLinkStatus(string $merchantPaymentReference): array
    {
        try {
            $response = $this->httpClient->request(
                'GET',
                $this->apiBaseUrl . '/payment-links/' . rawurlencode($merchantPaymentReference),
                [
                    'headers' => [
                        'Token' => $this->apiKey,
                    ],
                ]
            );

            $statusCode = $response->getStatusCode();
            $data = $response->toArray(false);

            if ($statusCode !== 200) {
                $this->logger->error('Papi: échec de lecture du statut du lien de paiement', [
                    'status' => $statusCode,
                    'reference' => $merchantPaymentReference,
                    'response' => $data,
                ]);
                throw new \RuntimeException(sprintf('Papi: lecture du statut échouée (HTTP %d).', $statusCode));
            }

            return $data['data'];
        } catch (\Symfony\Contracts\HttpClient\Exception\ExceptionInterface $e) {
            $this->logger->error('Papi: erreur réseau lors de la lecture du statut du lien de paiement', [
                'reference' => $merchantPaymentReference,
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Papi: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Vérifie l'en-tête X-Papi-Signature d'une notification (callback) Papi.
     *
     * Ne fait confiance au corps de la requête QUE si cette méthode renvoie true.
     * Voir https://docs.papi.mg/docs/developper-guide/securing-notifications
     *
     * @param string $rawBody Corps brut de la requête (octets exacts reçus, non reparsé)
     * @param string|null $signatureHeader Valeur de l'en-tête X-Papi-Signature, ex. "t=1757750400,v1=66c4..."
     */
    public function verifyNotificationSignature(
        string $rawBody,
        ?string $signatureHeader,
        int $toleranceSeconds = self::SIGNATURE_TOLERANCE_SECONDS,
    ): bool {
        if ($signatureHeader === null || $signatureHeader === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $signatureHeader) as $item) {
            $pair = explode('=', trim($item), 2);
            if (count($pair) === 2) {
                $parts[$pair[0]] = $pair[1];
            }
        }

        $timestamp = $parts['t'] ?? null;
        $signature = $parts['v1'] ?? null;

        if ($timestamp === null || $signature === null) {
            return false;
        }
        if (!preg_match('/^\d+$/', $timestamp) || !preg_match('/^[0-9a-f]{64}$/', $signature)) {
            return false;
        }

        if ($toleranceSeconds > 0 && abs(time() - (int) $timestamp) > $toleranceSeconds) {
            $this->logger->warning('Papi: notification rejetée, timestamp hors tolérance (rejeu possible)', [
                'timestamp' => $timestamp,
            ]);

            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $this->webhookSecret);

        return hash_equals($expected, $signature);
    }
}
