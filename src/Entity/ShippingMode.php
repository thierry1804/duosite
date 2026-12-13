<?php

namespace App\Entity;

use App\Repository\ShippingModeRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Mode d'envoi géré depuis le backoffice.
 * Le code est fixé à la création : devis, commandes et envois l'enregistrent.
 */
#[ORM\Entity(repositoryClass: ShippingModeRepository::class)]
#[ORM\Table(name: 'shipping_mode')]
#[UniqueEntity(fields: ['name'], message: 'Un mode porte déjà ce nom.')]
class ShippingMode
{
    public const UNIT_KG = 'kg';
    public const UNIT_CBM = 'cbm';

    public const UNITS = ['Au kilo (kg)' => self::UNIT_KG, 'Au volume (m³)' => self::UNIT_CBM];
    public const CURRENCIES = ['Ariary (MGA)' => 'MGA', 'Dollar (USD)' => 'USD'];

    /** Icônes proposées : libellé => nom Lucide. */
    public const ICONS = [
        'Avion' => 'plane',
        'Éclair (express)' => 'zap',
        'Bateau' => 'ship',
        'Camion' => 'truck',
        'Train' => 'train-front',
        'Colis' => 'package',
    ];

    private const FONT_AWESOME = [
        'plane' => 'fa-plane',
        'zap' => 'fa-plane-departure',
        'ship' => 'fa-ship',
        'truck' => 'fa-truck',
        'train-front' => 'fa-train',
        'package' => 'fa-box',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32, unique: true)]
    private string $code = '';

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 50)]
    private string $name = '';

    #[ORM\Column]
    #[Assert\NotNull(message: 'Valeur obligatoire.')]
    #[Assert\Positive(message: 'La valeur doit être positive.')]
    private ?int $minDays = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'Valeur obligatoire.')]
    #[Assert\Positive(message: 'La valeur doit être positive.')]
    private ?int $maxDays = null;

    #[ORM\Column(length: 3)]
    #[Assert\Choice(choices: [self::UNIT_KG, self::UNIT_CBM])]
    private string $billingUnit = self::UNIT_KG;

    #[ORM\Column(length: 3)]
    #[Assert\Choice(choices: ['MGA', 'USD'])]
    private string $currency = 'MGA';

    #[ORM\Column]
    #[Assert\NotNull(message: 'Valeur obligatoire.')]
    #[Assert\Positive(message: 'La valeur doit être positive.')]
    private ?float $price = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'La valeur doit être positive.')]
    private ?float $reducedPrice = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'La valeur doit être positive.')]
    private ?float $reducedFrom = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'La valeur doit être positive.')]
    private ?float $minQuantity = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 20)]
    private string $icon = 'plane';

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column]
    private bool $active = true;

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        if ($this->minDays !== null && $this->maxDays !== null && $this->maxDays < $this->minDays) {
            $context->buildViolation('Le délai maximal doit être supérieur ou égal au délai minimal.')
                ->atPath('maxDays')->addViolation();
        }
        if (($this->reducedPrice === null) !== ($this->reducedFrom === null)) {
            $context->buildViolation('Renseignez le tarif réduit et son seuil ensemble, ou aucun des deux.')
                ->atPath($this->reducedPrice === null ? 'reducedPrice' : 'reducedFrom')->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): self
    {
        $this->code = $code;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->name = trim((string) $name);

        return $this;
    }

    public function getMinDays(): ?int
    {
        return $this->minDays;
    }

    public function setMinDays(?int $minDays): self
    {
        $this->minDays = $minDays;

        return $this;
    }

    public function getMaxDays(): ?int
    {
        return $this->maxDays;
    }

    public function setMaxDays(?int $maxDays): self
    {
        $this->maxDays = $maxDays;

        return $this;
    }

    public function getBillingUnit(): string
    {
        return $this->billingUnit;
    }

    public function setBillingUnit(string $billingUnit): self
    {
        $this->billingUnit = $billingUnit;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): self
    {
        $this->currency = $currency;

        return $this;
    }

    public function getPrice(): ?float
    {
        return $this->price;
    }

    public function setPrice(?float $price): self
    {
        $this->price = $price;

        return $this;
    }

    public function getReducedPrice(): ?float
    {
        return $this->reducedPrice;
    }

    public function setReducedPrice(?float $reducedPrice): self
    {
        $this->reducedPrice = $reducedPrice;

        return $this;
    }

    public function getReducedFrom(): ?float
    {
        return $this->reducedFrom;
    }

    public function setReducedFrom(?float $reducedFrom): self
    {
        $this->reducedFrom = $reducedFrom;

        return $this;
    }

    public function getMinQuantity(): ?float
    {
        return $this->minQuantity;
    }

    public function setMinQuantity(?float $minQuantity): self
    {
        $this->minQuantity = $minQuantity;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getIcon(): string
    {
        return $this->icon;
    }

    public function setIcon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(?int $position): self
    {
        $this->position = (int) $position;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): self
    {
        $this->active = $active;

        return $this;
    }

    public function getFontAwesomeIcon(): string
    {
        return self::FONT_AWESOME[$this->icon] ?? 'fa-box';
    }

    /** « 3 à 5 », ou « 5 » si les deux bornes sont égales. */
    public function getDelayRange(string $separator = ' à '): string
    {
        return $this->minDays === $this->maxDays
            ? (string) $this->maxDays
            : $this->minDays.$separator.$this->maxDays;
    }

    /** « Envoi aérien express (délai estimé : 3-5 jours) » */
    public function getFullLabel(): string
    {
        return sprintf('Envoi %s (délai estimé : %s jours)', mb_strtolower($this->name), $this->getDelayRange('-'));
    }

    public function getCurrencySymbol(): string
    {
        return $this->currency === 'USD' ? '$' : 'MGA';
    }

    public function getUnitLabel(): string
    {
        return $this->billingUnit === self::UNIT_CBM ? 'm³' : 'kg';
    }

    /** Quantité minimale facturée, lisible : « 200 g », « 1,5 kg », « 0,1 m³ ». */
    public function getMinQuantityLabel(): ?string
    {
        if ($this->minQuantity === null) {
            return null;
        }
        if ($this->billingUnit === self::UNIT_KG && $this->minQuantity < 1) {
            return round($this->minQuantity * 1000).' g';
        }

        return str_replace('.', ',', (string) $this->minQuantity).' '.$this->getUnitLabel();
    }
}
