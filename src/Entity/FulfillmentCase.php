<?php

namespace App\Entity;

use App\Repository\FulfillmentCaseRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FulfillmentCaseRepository::class)]
#[ORM\Table(name: 'fulfillment_cases')]
#[ORM\HasLifecycleCallbacks]
class FulfillmentCase
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE', unique: true)]
    private ?Quote $quote = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE', unique: true)]
    private ?ImportOrder $importOrder = null;

    #[ORM\Column(length: 40)]
    private string $reference = '';

    #[ORM\Column(length: 200)]
    private string $clientName = '';

    #[ORM\Column(length: 180)]
    private string $clientEmail = '';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $deliveryAddress = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $preferredMode = null;

    #[ORM\Column]
    private \DateTimeImmutable $confirmedAt;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $floor = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $awaitingDeparture = false;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $nextDepartureOn = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $supplierDelay = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $customsHold = false;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $customsNote = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    /** @var Collection<int, FulfillmentLine> */
    #[ORM\OneToMany(mappedBy: 'fulfillmentCase', targetEntity: FulfillmentLine::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $lines;

    /** @var Collection<int, FulfillmentShipment> */
    #[ORM\OneToMany(mappedBy: 'fulfillmentCase', targetEntity: FulfillmentShipment::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $shipments;

    public function __construct()
    {
        $this->confirmedAt = new \DateTimeImmutable();
        $this->createdAt = new \DateTimeImmutable();
        $this->lines = new ArrayCollection();
        $this->shipments = new ArrayCollection();
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getQuote(): ?Quote
    {
        return $this->quote;
    }

    public function setQuote(?Quote $quote): self
    {
        $this->quote = $quote;

        return $this;
    }

    public function getImportOrder(): ?ImportOrder
    {
        return $this->importOrder;
    }

    public function setImportOrder(?ImportOrder $importOrder): self
    {
        $this->importOrder = $importOrder;

        return $this;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function setReference(string $reference): self
    {
        $this->reference = $reference;

        return $this;
    }

    public function getClientName(): string
    {
        return $this->clientName;
    }

    public function setClientName(string $clientName): self
    {
        $this->clientName = $clientName;

        return $this;
    }

    public function getClientEmail(): string
    {
        return $this->clientEmail;
    }

    public function setClientEmail(string $clientEmail): self
    {
        $this->clientEmail = $clientEmail;

        return $this;
    }

    public function getDeliveryAddress(): ?string
    {
        return $this->deliveryAddress;
    }

    public function setDeliveryAddress(?string $deliveryAddress): self
    {
        $this->deliveryAddress = $deliveryAddress;

        return $this;
    }

    public function getPreferredMode(): ?string
    {
        return $this->preferredMode;
    }

    public function setPreferredMode(?string $preferredMode): self
    {
        $this->preferredMode = $preferredMode;

        return $this;
    }

    public function getConfirmedAt(): \DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function setConfirmedAt(\DateTimeImmutable $confirmedAt): self
    {
        $this->confirmedAt = $confirmedAt;

        return $this;
    }

    public function getFloor(): ?string
    {
        return $this->floor;
    }

    public function setFloor(?string $floor): self
    {
        $this->floor = $floor;

        return $this;
    }

    public function isAwaitingDeparture(): bool
    {
        return $this->awaitingDeparture;
    }

    public function setAwaitingDeparture(bool $awaitingDeparture): self
    {
        $this->awaitingDeparture = $awaitingDeparture;

        return $this;
    }

    public function getNextDepartureOn(): ?\DateTimeImmutable
    {
        return $this->nextDepartureOn;
    }

    public function setNextDepartureOn(?\DateTimeImmutable $nextDepartureOn): self
    {
        $this->nextDepartureOn = $nextDepartureOn;

        return $this;
    }

    public function isSupplierDelay(): bool
    {
        return $this->supplierDelay;
    }

    public function setSupplierDelay(bool $supplierDelay): self
    {
        $this->supplierDelay = $supplierDelay;

        return $this;
    }

    public function isCustomsHold(): bool
    {
        return $this->customsHold;
    }

    public function setCustomsHold(bool $customsHold): self
    {
        $this->customsHold = $customsHold;

        return $this;
    }

    public function getCustomsNote(): ?string
    {
        return $this->customsNote;
    }

    public function setCustomsNote(?string $customsNote): self
    {
        $this->customsNote = $customsNote;

        return $this;
    }

    /**
     * @return Collection<int, FulfillmentLine>
     */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    public function addLine(FulfillmentLine $line): self
    {
        if (!$this->lines->contains($line)) {
            $this->lines->add($line);
            $line->setFulfillmentCase($this);
        }

        return $this;
    }

    public function removeLine(FulfillmentLine $line): self
    {
        $this->lines->removeElement($line);

        return $this;
    }

    /**
     * @return Collection<int, FulfillmentShipment>
     */
    public function getShipments(): Collection
    {
        return $this->shipments;
    }

    public function addShipment(FulfillmentShipment $shipment): self
    {
        if (!$this->shipments->contains($shipment)) {
            $this->shipments->add($shipment);
            $shipment->setFulfillmentCase($this);
        }

        return $this;
    }

    public function findLine(int $id): ?FulfillmentLine
    {
        foreach ($this->lines as $line) {
            if ($line->getId() === $id) {
                return $line;
            }
        }

        return null;
    }

    public function findShipment(int $id): ?FulfillmentShipment
    {
        foreach ($this->shipments as $shipment) {
            if ($shipment->getId() === $id) {
                return $shipment;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'confirmedAt' => $this->confirmedAt,
            'floor' => $this->floor,
            'awaitingDeparture' => $this->awaitingDeparture,
            'nextDepartureOn' => $this->nextDepartureOn,
            'supplierDelay' => $this->supplierDelay,
            'customsHold' => $this->customsHold,
            'customsNote' => $this->customsNote,
            'lines' => array_map(static fn (FulfillmentLine $line): array => $line->snapshot(), $this->lines->toArray()),
            'shipments' => array_map(static fn (FulfillmentShipment $shipment): array => $shipment->snapshot(), $this->shipments->toArray()),
        ];
    }
}
