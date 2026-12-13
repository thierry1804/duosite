<?php

namespace App\Entity;

use App\Repository\QuoteItemRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\HttpFoundation\File\File;

#[ORM\Entity(repositoryClass: QuoteItemRepository::class)]
#[ORM\Table(name: 'quote_items')]
#[ORM\HasLifecycleCallbacks]
class QuoteItem
{
    /** Longueur minimale de la description (formulaire + validation). */
    public const DESCRIPTION_MIN_LENGTH = 10;

    public const IF_UNAVAILABLE_REPLACE = 'replace';
    public const IF_UNAVAILABLE_CANCEL = 'cancel_line';
    public const IF_UNAVAILABLE_CONTACT = 'contact';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Quote $quote = null;

    #[ORM\Column(length: 50, nullable: true)]
    #[Assert\NotBlank(message: 'Le type de produit est obligatoire', groups: ['search'])]
    private ?string $productType = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $otherProductType = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\NotBlank(message: 'La description du produit est obligatoire', groups: ['search'])]
    #[Assert\Length(min: self::DESCRIPTION_MIN_LENGTH, minMessage: 'La description doit contenir au moins {{ limit }} caractères', groups: ['search'])]
    private ?string $description = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'La quantité doit être positive', groups: ['search', 'Default'])]
    private ?int $quantity = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero(message: 'Le budget doit être positif ou nul')]
    private ?float $budget = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $photoFilename = null;

    #[ORM\Column(length: 1000, nullable: true)]
    #[Assert\NotBlank(message: 'Le lien du produit est obligatoire', groups: ['direct'])]
    private ?string $productUrl = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $priceCnyClient = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $variantName = null;

    #[ORM\Column(length: 20, nullable: true, options: ['default' => self::IF_UNAVAILABLE_CONTACT])]
    private ?string $ifUnavailable = self::IF_UNAVAILABLE_CONTACT;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note = null;

    /**
     * @var Collection<int, QuoteItemVariant>
     */
    #[ORM\OneToMany(mappedBy: 'quoteItem', targetEntity: QuoteItemVariant::class, orphanRemoval: true, cascade: ['persist'])]
    #[Assert\Valid]
    #[Assert\Count(min: 1, minMessage: 'Ajoutez au moins une variante', groups: ['direct'])]
    private Collection $variants;

    /**
     * @var File|null
     */
    private $photoFile;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->variants = new ArrayCollection();
        $this->ifUnavailable = self::IF_UNAVAILABLE_CONTACT;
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

    public function getProductType(): ?string
    {
        return $this->productType;
    }

    public function setProductType(?string $productType): self
    {
        $this->productType = $productType;

        return $this;
    }

    public function getOtherProductType(): ?string
    {
        return $this->otherProductType;
    }

    public function setOtherProductType(?string $otherProductType): self
    {
        $this->otherProductType = $otherProductType;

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

    public function getProductUrl(): ?string
    {
        return $this->productUrl;
    }

    public function setProductUrl(?string $productUrl): self
    {
        $this->productUrl = $productUrl;

        return $this;
    }

    public function getPriceCnyClient(): ?string
    {
        return $this->priceCnyClient;
    }

    public function setPriceCnyClient(string|float|null $priceCnyClient): self
    {
        $this->priceCnyClient = $priceCnyClient === null ? null : (string) $priceCnyClient;

        return $this;
    }

    public function getVariantName(): ?string
    {
        return $this->variantName;
    }

    public function setVariantName(?string $variantName): self
    {
        $this->variantName = $variantName;

        return $this;
    }

    public function getIfUnavailable(): ?string
    {
        return $this->ifUnavailable;
    }

    public function setIfUnavailable(?string $ifUnavailable): self
    {
        $this->ifUnavailable = $ifUnavailable;

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): self
    {
        $this->note = $note;

        return $this;
    }

    /**
     * @return Collection<int, QuoteItemVariant>
     */
    public function getVariants(): Collection
    {
        return $this->variants;
    }

    public function addVariant(QuoteItemVariant $variant): self
    {
        if (!$this->variants->contains($variant)) {
            $this->variants->add($variant);
            $variant->setQuoteItem($this);
        }

        return $this;
    }

    public function removeVariant(QuoteItemVariant $variant): self
    {
        if ($this->variants->removeElement($variant)) {
            if ($variant->getQuoteItem() === $this) {
                $variant->setQuoteItem(null);
            }
        }

        return $this;
    }

    public function syncQuantityFromVariants(): void
    {
        $total = 0;
        foreach ($this->variants as $variant) {
            $total += max(0, (int) $variant->getQuantity());
        }
        $this->quantity = $total > 0 ? $total : null;
    }

    public function getQuantity(): ?int
    {
        return $this->quantity;
    }

    public function setQuantity(?int $quantity): self
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getBudget(): ?float
    {
        return $this->budget;
    }

    public function setBudget(?float $budget): self
    {
        $this->budget = $budget;

        return $this;
    }

    public function getPhotoFilename(): ?string
    {
        return $this->photoFilename;
    }

    public function setPhotoFilename(?string $photoFilename): self
    {
        $this->photoFilename = $photoFilename;

        return $this;
    }

    public function getPhotoFile(): ?File
    {
        return $this->photoFile;
    }

    public function setPhotoFile(?File $photoFile): self
    {
        $this->photoFile = $photoFile;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): self
    {
        $this->createdAt = $createdAt;

        return $this;
    }
} 