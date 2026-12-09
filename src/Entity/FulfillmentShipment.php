<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'fulfillment_shipments')]
class FulfillmentShipment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'shipments')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?FulfillmentCase $fulfillmentCase = null;

    /** @var Collection<int, FulfillmentLine> */
    #[ORM\OneToMany(mappedBy: 'shipment', targetEntity: FulfillmentLine::class)]
    private Collection $lines;

    #[ORM\Column(options: ['default' => false])]
    private bool $legacy = false;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $shippingMode = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 3, nullable: true)]
    private ?string $weightKg = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 3, nullable: true)]
    private ?string $volumeM3 = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $freightCost = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $goodsValue = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $quotedFreight = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $transportReference = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $departed = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $departedAt = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $etaOn = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $arrived = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $arrivedAt = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $arrivalPlace = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $available = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $availableAt = null;

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $handoverMode = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $handoverPlace = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $handedOver = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $handedOverAt = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $receivedBy = null;

    public function __construct()
    {
        $this->lines = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFulfillmentCase(): ?FulfillmentCase
    {
        return $this->fulfillmentCase;
    }

    public function setFulfillmentCase(?FulfillmentCase $fulfillmentCase): self
    {
        $this->fulfillmentCase = $fulfillmentCase;

        return $this;
    }

    public function isLegacy(): bool
    {
        return $this->legacy;
    }

    public function setLegacy(bool $legacy): self
    {
        $this->legacy = $legacy;

        return $this;
    }

    public function getShippingMode(): ?string
    {
        return $this->shippingMode;
    }

    public function setShippingMode(?string $shippingMode): self
    {
        $this->shippingMode = $shippingMode;

        return $this;
    }

    public function getWeightKg(): ?string
    {
        return $this->weightKg;
    }

    public function setWeightKg(?string $weightKg): self
    {
        $this->weightKg = $weightKg;

        return $this;
    }

    public function getVolumeM3(): ?string
    {
        return $this->volumeM3;
    }

    public function setVolumeM3(?string $volumeM3): self
    {
        $this->volumeM3 = $volumeM3;

        return $this;
    }

    public function getFreightCost(): ?string
    {
        return $this->freightCost;
    }

    public function setFreightCost(?string $freightCost): self
    {
        $this->freightCost = $freightCost;

        return $this;
    }

    public function getGoodsValue(): ?string
    {
        return $this->goodsValue;
    }

    public function setGoodsValue(?string $goodsValue): self
    {
        $this->goodsValue = $goodsValue;

        return $this;
    }

    public function getQuotedFreight(): ?string
    {
        return $this->quotedFreight;
    }

    public function setQuotedFreight(?string $quotedFreight): self
    {
        $this->quotedFreight = $quotedFreight;

        return $this;
    }

    public function getTransportReference(): ?string
    {
        return $this->transportReference;
    }

    public function setTransportReference(?string $transportReference): self
    {
        $this->transportReference = $transportReference;

        return $this;
    }

    public function isDeparted(): bool
    {
        return $this->departed;
    }

    public function setDeparted(bool $departed): self
    {
        $this->departed = $departed;

        return $this;
    }

    public function getDepartedAt(): ?\DateTimeImmutable
    {
        return $this->departedAt;
    }

    public function setDepartedAt(?\DateTimeImmutable $departedAt): self
    {
        $this->departedAt = $departedAt;

        return $this;
    }

    public function getEtaOn(): ?\DateTimeImmutable
    {
        return $this->etaOn;
    }

    public function setEtaOn(?\DateTimeImmutable $etaOn): self
    {
        $this->etaOn = $etaOn;

        return $this;
    }

    public function isArrived(): bool
    {
        return $this->arrived;
    }

    public function setArrived(bool $arrived): self
    {
        $this->arrived = $arrived;

        return $this;
    }

    public function getArrivedAt(): ?\DateTimeImmutable
    {
        return $this->arrivedAt;
    }

    public function setArrivedAt(?\DateTimeImmutable $arrivedAt): self
    {
        $this->arrivedAt = $arrivedAt;

        return $this;
    }

    public function getArrivalPlace(): ?string
    {
        return $this->arrivalPlace;
    }

    public function setArrivalPlace(?string $arrivalPlace): self
    {
        $this->arrivalPlace = $arrivalPlace;

        return $this;
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function setAvailable(bool $available): self
    {
        $this->available = $available;

        return $this;
    }

    public function getAvailableAt(): ?\DateTimeImmutable
    {
        return $this->availableAt;
    }

    public function setAvailableAt(?\DateTimeImmutable $availableAt): self
    {
        $this->availableAt = $availableAt;

        return $this;
    }

    public function getHandoverMode(): ?string
    {
        return $this->handoverMode;
    }

    public function setHandoverMode(?string $handoverMode): self
    {
        $this->handoverMode = $handoverMode;

        return $this;
    }

    public function getHandoverPlace(): ?string
    {
        return $this->handoverPlace;
    }

    public function setHandoverPlace(?string $handoverPlace): self
    {
        $this->handoverPlace = $handoverPlace;

        return $this;
    }

    public function isHandedOver(): bool
    {
        return $this->handedOver;
    }

    public function setHandedOver(bool $handedOver): self
    {
        $this->handedOver = $handedOver;

        return $this;
    }

    public function getHandedOverAt(): ?\DateTimeImmutable
    {
        return $this->handedOverAt;
    }

    public function setHandedOverAt(?\DateTimeImmutable $handedOverAt): self
    {
        $this->handedOverAt = $handedOverAt;

        return $this;
    }

    public function getReceivedBy(): ?string
    {
        return $this->receivedBy;
    }

    public function setReceivedBy(?string $receivedBy): self
    {
        $this->receivedBy = $receivedBy;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'id' => $this->id ?? 0,
            'legacy' => $this->legacy,
            'shippingMode' => $this->shippingMode,
            'weightKg' => $this->weightKg,
            'volumeM3' => $this->volumeM3,
            'freightCost' => $this->freightCost,
            'goodsValue' => $this->goodsValue,
            'quotedFreight' => $this->quotedFreight,
            'transportReference' => $this->transportReference,
            'departed' => $this->departed,
            'departedAt' => $this->departedAt,
            'etaOn' => $this->etaOn,
            'arrived' => $this->arrived,
            'arrivedAt' => $this->arrivedAt,
            'arrivalPlace' => $this->arrivalPlace,
            'available' => $this->available,
            'availableAt' => $this->availableAt,
            'handoverMode' => $this->handoverMode,
            'handoverPlace' => $this->handoverPlace,
            'handedOver' => $this->handedOver,
            'handedOverAt' => $this->handedOverAt,
            'receivedBy' => $this->receivedBy,
        ];
    }
}
