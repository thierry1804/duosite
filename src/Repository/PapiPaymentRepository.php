<?php

namespace App\Repository;

use App\Entity\PapiPayment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;

/**
 * @extends ServiceEntityRepository<PapiPayment>
 */
class PapiPaymentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private LoggerInterface $logger)
    {
        parent::__construct($registry, PapiPayment::class);
    }

    /**
     * Enregistre ou complète une référence à partir d'une réponse ou notification Papi.
     *
     * Passe par DBAL et n'échoue jamais : tenir le registre ne doit ni bloquer un paiement
     * ni fermer l'EntityManager pendant le traitement d'une notification.
     *
     * @param array<string, mixed> $payload
     */
    public function record(string $reference, array $payload = []): void
    {
        $papiReference = $payload['papiPaymentReference'] ?? $payload['paymentReference'] ?? null;
        if ($reference === '' || (is_string($papiReference) && str_starts_with($papiReference, 'sandbox-'))) {
            return;
        }

        $values = array_filter([
            'papi_reference' => $this->text($papiReference, 191),
            'client_name' => $this->text($payload['clientName'] ?? null, 255),
            'amount' => is_numeric($payload['amount'] ?? null) ? (int) round((float) $payload['amount']) : null,
            'status' => $this->text($payload['paymentStatus'] ?? null, 16),
            'payment_method' => $this->text($payload['paymentMethod'] ?? null, 32),
            'phone' => $this->text($payload['phoneNumber'] ?? $payload['payerPhone'] ?? null, 32),
            'paid_at' => $this->date($payload['createdAt'] ?? $payload['linkCreationDateTime'] ?? null),
        ], static fn ($value) => $value !== null);

        try {
            $connection = $this->getEntityManager()->getConnection();
            $current = $connection->fetchAssociative(
                'SELECT status, paid_at FROM papi_payment WHERE reference = ?',
                [$reference]
            );

            // Un paiement réussi ne redevient jamais en attente ou refusé.
            if ($current !== false && $current['status'] === 'SUCCESS' && ($values['status'] ?? null) !== 'SUCCESS') {
                return;
            }

            // Une notification ne porte pas de date : on retient l'heure de sa réception.
            if (isset($values['status']) && !isset($values['paid_at']) && ($current === false || $current['paid_at'] === null)) {
                $values['paid_at'] = new \DateTimeImmutable();
            }

            $types = isset($values['paid_at']) ? ['paid_at' => Types::DATETIME_IMMUTABLE] : [];

            if ($current === false) {
                $connection->insert('papi_payment', ['reference' => $reference] + $values, $types);
            } elseif ($values !== []) {
                $connection->update('papi_payment', $values, ['reference' => $reference], $types);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Papi: référence non enregistrée', [
                'reference' => $reference,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** @return list<string> références dont le statut peut encore changer ou reste inconnu */
    public function listUnsettledReferences(): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('p.reference AS reference')
            ->andWhere('p.status IS NULL OR p.status != :success')
            ->setParameter('success', 'SUCCESS')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'reference');
    }

    /** @return list<string> */
    public function listSettledReferences(): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('p.reference AS reference')
            ->andWhere('p.status = :success')
            ->setParameter('success', 'SUCCESS')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'reference');
    }

    /** @return PapiPayment[] paiements connus de Papi, du plus récent au plus ancien */
    public function findPayments(): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.status IS NOT NULL')
            ->orderBy('p.paidAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    private function text(mixed $value, int $length): ?string
    {
        return is_string($value) && $value !== '' ? mb_substr($value, 0, $length) : null;
    }

    /** Papi date en millisecondes depuis l'epoch. */
    private function date(mixed $value): ?\DateTimeImmutable
    {
        if (!is_numeric($value)) {
            return null;
        }

        $seconds = (int) $value;
        if ($seconds > 9999999999) {
            $seconds = intdiv($seconds, 1000);
        }

        return (new \DateTimeImmutable('@' . $seconds))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
}
