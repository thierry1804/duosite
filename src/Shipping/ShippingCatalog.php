<?php

namespace App\Shipping;

use App\Entity\ShippingMode;
use App\Entity\ShippingOption;
use App\Repository\ShippingModeRepository;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Lecture des modes d'envoi (table shipping_mode), mise en cache le temps d'une requête.
 */
class ShippingCatalog implements ResetInterface
{
    /** Anciens codes des commandes d'import. */
    private const LEGACY_CODES = ['air_express' => 'aerien_express', 'air_normal' => 'aerien_normal'];

    /** @var array<string, ShippingMode>|null */
    private ?array $modes = null;

    public function __construct(private readonly ShippingModeRepository $repository)
    {
    }

    public function reset(): void
    {
        $this->modes = null;
    }

    /** @return array<string, ShippingMode> Tous les modes, indexés par code. */
    public function all(): array
    {
        if ($this->modes === null) {
            $this->modes = [];
            foreach ($this->repository->findOrdered() as $mode) {
                $this->modes[$mode->getCode()] = $mode;
            }
        }

        return $this->modes;
    }

    /** @return array<string, ShippingMode> Modes proposés aux clients. */
    public function active(): array
    {
        return array_filter($this->all(), static fn (ShippingMode $mode): bool => $mode->isActive());
    }

    public function normalize(?string $code): ?string
    {
        return $code === null ? null : (self::LEGACY_CODES[$code] ?? $code);
    }

    public function get(?string $code): ?ShippingMode
    {
        return $this->all()[$this->normalize($code) ?? ''] ?? null;
    }

    public function findByName(?string $name): ?ShippingMode
    {
        foreach ($this->all() as $mode) {
            if ($mode->getName() === $name) {
                return $mode;
            }
        }

        return null;
    }

    public function name(?string $code): string
    {
        return $this->get($code)?->getName() ?? (string) $code;
    }

    public function fullLabel(?string $code): string
    {
        return $this->get($code)?->getFullLabel() ?? (string) $code;
    }

    /** Option d'offre préremplie à partir d'un mode ; le tarif reste à saisir. */
    public function createOption(?string $code): ?ShippingOption
    {
        $mode = $this->get($code);
        if ($mode === null) {
            return null;
        }

        $option = new ShippingOption();
        $option->setName($mode->getName());
        $option->setCurrency($mode->getCurrency());
        $option->setDescription($mode->getDescription() ?? 'Option d\'expédition choisie par le client');
        $option->setEstimatedDeliveryDays($mode->getMaxDays());
        $option->setPrice('0');

        return $option;
    }
}
