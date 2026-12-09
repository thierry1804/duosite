<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'fulfillment_lines')]
class FulfillmentLine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?FulfillmentCase $fulfillmentCase = null;

    #[ORM\ManyToOne(inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?FulfillmentShipment $shipment = null;

    #[ORM\Column(length: 180)]
    private string $label = '';

    #[ORM\Column]
    private int $quantity = 1;

    #[ORM\Column(options: ['default' => false])]
    private bool $purchased = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $purchasedAt = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $supplierReference = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $expectedWarehouseOn = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $received = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    #[ORM\Column(nullable: true)]
    private ?int $quantityReceived = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $warehoused = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $warehousedAt = null;

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $inspection = null;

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

    public function getShipment(): ?FulfillmentShipment
    {
        return $this->shipment;
    }

    public function setShipment(?FulfillmentShipment $shipment): self
    {
        $this->shipment = $shipment;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): self
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function isPurchased(): bool
    {
        return $this->purchased;
    }

    public function setPurchased(bool $purchased): self
    {
        $this->purchased = $purchased;

        return $this;
    }

    public function getPurchasedAt(): ?\DateTimeImmutable
    {
        return $this->purchasedAt;
    }

    public function setPurchasedAt(?\DateTimeImmutable $purchasedAt): self
    {
        $this->purchasedAt = $purchasedAt;

        return $this;
    }

    public function getSupplierReference(): ?string
    {
        return $this->supplierReference;
    }

    public function setSupplierReference(?string $supplierReference): self
    {
        $this->supplierReference = $supplierReference;

        return $this;
    }

    public function getExpectedWarehouseOn(): ?\DateTimeImmutable
    {
        return $this->expectedWarehouseOn;
    }

    public function setExpectedWarehouseOn(?\DateTimeImmutable $expectedWarehouseOn): self
    {
        $this->expectedWarehouseOn = $expectedWarehouseOn;

        return $this;
    }

    public function isReceived(): bool
    {
        return $this->received;
    }

    public function setReceived(bool $received): self
    {
        $this->received = $received;

        return $this;
    }

    public function getReceivedAt(): ?\DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function setReceivedAt(?\DateTimeImmutable $receivedAt): self
    {
        $this->receivedAt = $receivedAt;

        return $this;
    }

    public function getQuantityReceived(): ?int
    {
        return $this->quantityReceived;
    }

    public function setQuantityReceived(?int $quantityReceived): self
    {
        $this->quantityReceived = $quantityReceived;

        return $this;
    }

    public function isWarehoused(): bool
    {
        return $this->warehoused;
    }

    public function setWarehoused(bool $warehoused): self
    {
        $this->warehoused = $warehoused;

        return $this;
    }

    public function getWarehousedAt(): ?\DateTimeImmutable
    {
        return $this->warehousedAt;
    }

    public function setWarehousedAt(?\DateTimeImmutable $warehousedAt): self
    {
        $this->warehousedAt = $warehousedAt;

        return $this;
    }

    public function getInspection(): ?string
    {
        return $this->inspection;
    }

    public function setInspection(?string $inspection): self
    {
        $this->inspection = $inspection;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'id' => $this->id ?? 0,
            'label' => $this->label,
            'quantity' => $this->quantity,
            'purchased' => $this->purchased,
            'purchasedAt' => $this->purchasedAt,
            'supplierReference' => $this->supplierReference,
            'received' => $this->received,
            'receivedAt' => $this->receivedAt,
            'quantityReceived' => $this->quantityReceived,
            'warehoused' => $this->warehoused,
            'warehousedAt' => $this->warehousedAt,
            'inspection' => $this->inspection,
            'shipmentId' => $this->shipment?->getId(),
        ];
    }
}
