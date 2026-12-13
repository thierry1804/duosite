<?php

namespace App\Entity;

use App\Repository\FacebookPostRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FacebookPostRepository::class)]
#[ORM\Table(name: 'facebook_post')]
#[ORM\UniqueConstraint(name: 'uniq_facebook_post_fb_id', columns: ['fb_id'])]
#[ORM\Index(name: 'idx_facebook_post_visible', columns: ['visible', 'published_at'])]
class FacebookPost
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64)]
    private string $fbId;

    #[ORM\Column(type: Types::TEXT)]
    private string $message = '';

    #[ORM\Column(length: 1024)]
    private string $permalink = '';

    /** Chemin relatif à public/ de la copie locale de l'image. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imagePath = null;

    #[ORM\Column]
    private \DateTimeImmutable $publishedAt;

    #[ORM\Column]
    private bool $visible = false;

    public function __construct(string $fbId)
    {
        $this->fbId = $fbId;
        $this->publishedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFbId(): string
    {
        return $this->fbId;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function setMessage(string $message): self
    {
        $this->message = $message;

        return $this;
    }

    /** Première ligne utile du message, affichée comme titre sur l'accueil. */
    public function getTitle(): string
    {
        return $this->lines()[0] ?? '';
    }

    public function getExcerpt(): string
    {
        return implode(' ', \array_slice($this->lines(), 1));
    }

    public function isVideo(): bool
    {
        return preg_match('~/(reel|videos)/~', $this->permalink) === 1;
    }

    /**
     * NFKC ramène les « faux gras » Unicode à des lettres ordinaires (lisibles par les lecteurs d'écran).
     * Les lignes de coordonnées, redondantes sur le site, sont écartées.
     *
     * @return string[]
     */
    private function lines(): array
    {
        $text = \Normalizer::normalize($this->message, \Normalizer::FORM_KC) ?: $this->message;
        $lines = array_map('trim', preg_split('/\R/u', $text) ?: []);

        return array_values(array_filter(
            $lines,
            static fn (string $line): bool => $line !== '' && !preg_match('/^\W*(whats\s?app|site web|contact)\s*:/iu', $line),
        ));
    }

    public function getPermalink(): string
    {
        return $this->permalink;
    }

    public function setPermalink(string $permalink): self
    {
        $this->permalink = $permalink;

        return $this;
    }

    public function getImagePath(): ?string
    {
        return $this->imagePath;
    }

    public function setImagePath(?string $imagePath): self
    {
        $this->imagePath = $imagePath;

        return $this;
    }

    public function getPublishedAt(): \DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function setPublishedAt(\DateTimeImmutable $publishedAt): self
    {
        $this->publishedAt = $publishedAt;

        return $this;
    }

    public function isVisible(): bool
    {
        return $this->visible;
    }

    public function setVisible(bool $visible): self
    {
        $this->visible = $visible;

        return $this;
    }
}
