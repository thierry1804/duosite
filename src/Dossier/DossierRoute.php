<?php

namespace App\Dossier;

use App\SupplyChain\SupplyChain;

/**
 * Position d'un dossier (devis ou commande) sur la route affichée dans l'admin.
 * Règles sans base de données : le suivi logistique, quand il existe, prime sur le statut.
 */
final class DossierRoute
{
    public const STAGES = ['Demande', 'Offre', 'Paiement', 'Achat', 'Transport', 'Douane', 'Livré'];

    /** Tons : '' (à faire ou neutre), 'wait' (attente d'un tiers), 'late' (problème), 'done', 'closed'. */
    private function __construct(
        public readonly int $stage,
        public readonly string $label,
        public readonly string $tone = '',
        public readonly ?string $action = null,
    ) {
    }

    public function isTodo(): bool
    {
        return $this->action !== null;
    }

    public function isOpen(): bool
    {
        return $this->tone !== 'done' && $this->tone !== 'closed';
    }

    public function stageName(): string
    {
        return self::STAGES[$this->stage];
    }

    /**
     * @param array<string, mixed>|null $case instantané du dossier logistique
     */
    public static function forQuote(string $status, bool $feeDue, ?array $case = null): self
    {
        $closed = match ($status) {
            'rejected' => new self(0, 'Rejeté', 'closed'),
            'canceled' => new self(0, 'Annulé', 'closed'),
            'declined' => new self(1, 'Refusé par le client', 'closed'),
            default => null,
        };
        if ($closed !== null) {
            return $closed;
        }

        $fromCase = self::fromCase($case);
        if ($fromCase !== null) {
            return $fromCase;
        }

        // Les frais de devis bloquent le traitement d'une demande et sa conversion.
        if ($feeDue && in_array($status, ['pending', 'accepted', 'converted'], true)) {
            return new self($status === 'pending' ? 0 : 2, 'Paiement à confirmer', '', 'Confirmer le paiement');
        }

        return match ($status) {
            'in_progress' => new self(1, 'Offre à envoyer', '', 'Créer l\'offre'),
            'waiting_customer' => new self(1, 'Réponse du client attendue', 'wait'),
            'completed' => new self(1, 'Terminé'),
            'accepted' => new self(2, 'À convertir en commande', '', 'Convertir'),
            'converted' => new self(3, 'À commander', '', 'Ouvrir'),
            'shipped' => new self(4, 'En transit', 'wait'),
            'delivered' => new self(6, 'Livré', 'done'),
            default => new self(0, 'À traiter', '', 'Traiter'),
        };
    }

    /**
     * @param array<string, mixed>|null $case
     */
    public static function forOrder(string $status, ?array $case = null): self
    {
        if ($status === 'canceled') {
            return new self(2, 'Annulée', 'closed');
        }

        return self::fromCase($case) ?? match ($status) {
            'paid' => new self(3, 'À commander', '', 'Ouvrir'),
            'shipped_from_china', 'in_transit' => new self(4, 'En transit', 'wait'),
            'delivered' => new self(6, 'Livrée', 'done'),
            default => new self(2, 'Paiement à confirmer', '', 'Ouvrir'),
        };
    }

    /**
     * @param array<string, mixed>|null $case
     */
    private static function fromCase(?array $case): ?self
    {
        if ($case === null) {
            return null;
        }
        $view = SupplyChain::present($case);
        $current = $view['current'];
        if ($current === null) {
            return null;
        }

        [$stage, $label, $tone, $action] = match ($current) {
            SupplyChain::CONFIRMED => [3, 'À commander', '', 'Ouvrir'],
            SupplyChain::PURCHASED => [3, 'En attente du fournisseur', 'wait', null],
            SupplyChain::RECEIVED => [3, 'Reçu du fournisseur', '', 'Ouvrir'],
            SupplyChain::WAREHOUSED => [3, 'Au dépôt en Chine', '', 'Ouvrir'],
            SupplyChain::DEPARTED => [4, 'En transit', 'wait', null],
            SupplyChain::ARRIVED => [5, 'Arrivé à Madagascar', '', 'Ouvrir'],
            SupplyChain::AVAILABLE => [5, 'À remettre', '', 'Ouvrir'],
            default => [6, 'Remis', 'done', null],
        };

        if ($tone === 'done') {
            return new self($stage, $label, $tone);
        }

        foreach ([
            'supplier_delay' => 'Retard fournisseur',
            'non_conform' => 'Écart à la réception',
            'customs_hold' => 'Bloqué aux formalités',
        ] as $alert => $problem) {
            if (!empty($view['alerts'][$alert])) {
                return new self($stage, $problem, 'late', 'Ouvrir');
            }
        }
        if (!empty($view['alerts']['awaiting_departure'])) {
            return new self($stage, 'En attente de départ', 'wait');
        }

        return new self($stage, $label, $tone, $action);
    }
}
