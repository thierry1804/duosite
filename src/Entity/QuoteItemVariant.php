<?php

namespace App\Entity;

use App\Repository\QuoteItemVariantRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: QuoteItemVariantRepository::class)]
#[ORM\Table(name: 'quote_item_variants')]
class QuoteItemVariant
{
    public const IF_UNAVAILABLE_REPLACE = 'replace';
    public const IF_UNAVAILABLE_CANCEL = 'cancel_line';
    public const IF_UNAVAILABLE_CONTACT = 'contact';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'variants')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?QuoteItem $quoteItem = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $color = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $size = null;

    #[ORM\Column]
    #[Assert\NotBlank(groups: ['direct'])]
    #[Assert\Positive(message: 'La quantité doit être au moins 1', groups: ['direct', 'Default'])]
    private ?int $quantity = 1;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getQuoteItem(): ?QuoteItem
    {
        return $this->quoteItem;
    }

    public function setQuoteItem(?QuoteItem $quoteItem): self
    {
        $this->quoteItem = $quoteItem;

        return $this;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): self
    {
        $this->color = $color;

        return $this;
    }

    public function getSize(): ?string
    {
        return $this->size;
    }

    public function setSize(?string $size): self
    {
        $this->size = $size;

        return $this;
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
}
