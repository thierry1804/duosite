<?php

namespace App\Entity;

use App\Repository\PapiPaymentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Référence marchande envoyée à Papi (ou reçue de Papi). L'API Papi n'offre aucune liste des
 * paiements : sans ce registre, un paiement hors devis/commande serait introuvable.
 * Écrit uniquement par PapiPaymentRepository::record().
 */
#[ORM\Entity(repositoryClass: PapiPaymentRepository::class)]
#[ORM\Table(name: 'papi_payment')]
#[ORM\UniqueConstraint(name: 'uniq_papi_payment_reference', columns: ['reference'])]
class PapiPayment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 191)]
    private string $reference;

    #[ORM\Column(name: 'papi_reference', length: 191, nullable: true)]
    private ?string $papiReference = null;

    #[ORM\Column(name: 'client_name', length: 255, nullable: true)]
    private ?string $clientName = null;

    #[ORM\Column(nullable: true)]
    private ?int $amount = null;

    /** SUCCESS, PENDING, FAILED ; null tant que Papi ne connaît aucun paiement. */
    #[ORM\Column(length: 16, nullable: true)]
    private ?string $status = null;

    #[ORM\Column(name: 'payment_method', length: 32, nullable: true)]
    private ?string $paymentMethod = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(name: 'paid_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getPapiReference(): ?string
    {
        return $this->papiReference;
    }

    public function getClientName(): ?string
    {
        return $this->clientName;
    }

    public function getAmount(): ?int
    {
        return $this->amount;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function getPaymentMethod(): ?string
    {
        return $this->paymentMethod;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }
}
