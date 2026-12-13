<?php

namespace App\Entity;

use App\Repository\QuoteSettingsRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: QuoteSettingsRepository::class)]
#[ORM\Table(name: 'quote_settings')]
class QuoteSettings
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $freeItemsLimit = 2;

    #[ORM\Column]
    private int $itemPrice = 2000;

    #[ORM\Column]
    private bool $quotesEnabled = true;

    // Tarifs de transport : aérien en MGA par kg, maritime en dollars par m³

    #[ORM\Column(options: ['default' => 95000])]
    private int $airExpressPricePerKg = 95000;

    #[ORM\Column(options: ['default' => 80000])]
    private int $airNormalPricePerKg = 80000;

    #[ORM\Column(options: ['default' => 200])]
    private int $airMinWeightGrams = 200;

    #[ORM\Column(options: ['default' => 420])]
    private int $seaPricePerCbm = 420;

    #[ORM\Column(options: ['default' => 400])]
    private int $seaReducedPricePerCbm = 400;

    #[ORM\Column(options: ['default' => 0.3])]
    private float $seaReducedFromCbm = 0.3;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFreeItemsLimit(): int
    {
        return $this->freeItemsLimit;
    }

    public function setFreeItemsLimit(int $freeItemsLimit): self
    {
        $this->freeItemsLimit = $freeItemsLimit;
        return $this;
    }

    public function getItemPrice(): int
    {
        return $this->itemPrice;
    }

    public function setItemPrice(int $itemPrice): self
    {
        $this->itemPrice = $itemPrice;
        return $this;
    }

    public function isQuotesEnabled(): bool
    {
        return $this->quotesEnabled;
    }

    public function setQuotesEnabled(bool $quotesEnabled): self
    {
        $this->quotesEnabled = $quotesEnabled;

        return $this;
    }

    public function getAirExpressPricePerKg(): int
    {
        return $this->airExpressPricePerKg;
    }

    public function setAirExpressPricePerKg(int $airExpressPricePerKg): self
    {
        $this->airExpressPricePerKg = $airExpressPricePerKg;

        return $this;
    }

    public function getAirNormalPricePerKg(): int
    {
        return $this->airNormalPricePerKg;
    }

    public function setAirNormalPricePerKg(int $airNormalPricePerKg): self
    {
        $this->airNormalPricePerKg = $airNormalPricePerKg;

        return $this;
    }

    public function getAirMinWeightGrams(): int
    {
        return $this->airMinWeightGrams;
    }

    public function setAirMinWeightGrams(int $airMinWeightGrams): self
    {
        $this->airMinWeightGrams = $airMinWeightGrams;

        return $this;
    }

    public function getSeaPricePerCbm(): int
    {
        return $this->seaPricePerCbm;
    }

    public function setSeaPricePerCbm(int $seaPricePerCbm): self
    {
        $this->seaPricePerCbm = $seaPricePerCbm;

        return $this;
    }

    public function getSeaReducedPricePerCbm(): int
    {
        return $this->seaReducedPricePerCbm;
    }

    public function setSeaReducedPricePerCbm(int $seaReducedPricePerCbm): self
    {
        $this->seaReducedPricePerCbm = $seaReducedPricePerCbm;

        return $this;
    }

    public function getSeaReducedFromCbm(): float
    {
        return $this->seaReducedFromCbm;
    }

    public function setSeaReducedFromCbm(float $seaReducedFromCbm): self
    {
        $this->seaReducedFromCbm = $seaReducedFromCbm;

        return $this;
    }
} 