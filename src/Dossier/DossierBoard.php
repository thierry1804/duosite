<?php

namespace App\Dossier;

use App\Entity\FulfillmentCase;
use App\Entity\ImportOrder;
use App\Entity\PapiPayment;
use App\Entity\Quote;
use App\Repository\FulfillmentCaseRepository;
use App\Repository\ImportOrderRepository;
use App\Repository\PapiPaymentRepository;
use App\Repository\QuoteRepository;
use App\SupplyChain\SupplyChain;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Lecture seule des dossiers en cours, pour le tableau de bord, le menu et les listes de l'admin.
 */
class DossierBoard
{
    private const OPEN_QUOTES = ['pending', 'in_progress', 'waiting_customer', 'accepted', 'converted', 'shipped'];
    private const OPEN_ORDERS = ['registered', 'paid', 'shipped_from_china', 'in_transit'];

    /** @var array{quote: array<int, FulfillmentCase>, order: array<int, FulfillmentCase>}|null */
    private ?array $cases = null;

    /** @var list<array<string, mixed>>|null */
    private ?array $rows = null;

    /** @var list<PapiPayment>|null */
    private ?array $unmatched = null;

    public function __construct(
        private readonly QuoteRepository $quotes,
        private readonly ImportOrderRepository $orders,
        private readonly FulfillmentCaseRepository $fulfillmentCases,
        private readonly PapiPaymentRepository $payments,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function quoteRoute(Quote $quote): DossierRoute
    {
        $case = $this->cases()['quote'][$quote->getId()] ?? null;

        return DossierRoute::forQuote(
            (string) $quote->getStatus(),
            $quote->isPaymentRequired() && !$quote->isPaid(),
            $case?->snapshot(),
        );
    }

    public function orderRoute(ImportOrder $order): DossierRoute
    {
        $case = $this->cases()['order'][$order->getId()] ?? null;

        return DossierRoute::forOrder($order->getStatus(), $case?->snapshot());
    }

    /**
     * Dossiers ouverts, les plus récemment modifiés d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public function openRows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $rows = [];
        foreach ($this->quotes->findForDashboard(self::OPEN_QUOTES) as $quote) {
            $rows[] = $this->quoteRow($quote);
        }
        foreach ($this->orders->findByStatuses(self::OPEN_ORDERS, 500) as $order) {
            $rows[] = $this->orderRow($order);
        }
        $rows = array_values(array_filter($rows, static fn (array $row): bool => $row['route']->isOpen()));
        usort($rows, static fn (array $a, array $b): int => $b['since'] <=> $a['since']);

        return $this->rows = $rows;
    }

    /**
     * Paiements du registre sans devis ni commande correspondants. Pas d'appel à l'API Papi.
     *
     * @return list<PapiPayment>
     */
    public function unmatchedPayments(): array
    {
        if ($this->unmatched !== null) {
            return $this->unmatched;
        }

        $quoteIds = $this->quotes->mapIdsByQuoteNumber();
        $orderNumbers = array_flip($this->orders->listOrderNumbers());
        $rows = [];
        foreach ($this->payments->findPayments() as $payment) {
            $reference = $payment->getReference();
            if (!isset($quoteIds[$reference]) && !isset($orderNumbers[$reference])) {
                $rows[] = $payment;
            }
        }

        return $this->unmatched = $rows;
    }

    /**
     * Compteurs du menu : ce qui attend une action de l'équipe.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $late = 0;
        foreach ($this->cases() as $cases) {
            foreach ($cases as $case) {
                $view = SupplyChain::present($case->snapshot());
                if ($view['current'] !== SupplyChain::HANDED_OVER
                    && (!empty($view['alerts']['supplier_delay']) || !empty($view['alerts']['non_conform']) || !empty($view['alerts']['customs_hold']))) {
                    ++$late;
                }
            }
        }

        $suspects = $this->cache->getItem('admin.suspicious_users_count');

        return [
            'quotes' => $this->quotes->count(['status' => ['pending', 'in_progress', 'accepted']]),
            'orders' => $this->orders->count(['status' => ['registered', 'paid']]),
            'supply' => $late,
            'payments' => count($this->unmatchedPayments()),
            'suspects' => $suspects->isHit() ? (int) $suspects->get() : 0,
        ];
    }

    /**
     * @return array{quote: array<int, FulfillmentCase>, order: array<int, FulfillmentCase>}
     */
    private function cases(): array
    {
        if ($this->cases !== null) {
            return $this->cases;
        }

        $map = ['quote' => [], 'order' => []];
        foreach ($this->fulfillmentCases->findOpenWithDetails() as $case) {
            if ($case->getQuote() !== null) {
                $map['quote'][$case->getQuote()->getId()] = $case;
            } elseif ($case->getImportOrder() !== null) {
                $map['order'][$case->getImportOrder()->getId()] = $case;
            }
        }

        return $this->cases = $map;
    }

    /**
     * @return array<string, mixed>
     */
    private function quoteRow(Quote $quote): array
    {
        $items = [];
        foreach ($quote->getRetainedItems() as $item) {
            $name = $item->getDescription() ?: ($item->getOtherProductType() ?: (string) $item->getProductType());
            $items[] = ['name' => SupplyChain::articleName($name), 'quantity' => $item->getQuantity()];
        }

        $amount = null;
        foreach ($quote->getOffers() as $offer) {
            if ($offer->getStatus() === 'accepted') {
                $amount = $offer->getTotalPrice();
                break;
            }
            if ($offer->getStatus() === 'sent') {
                $amount = $offer->getTotalPrice();
            }
        }

        return [
            'type' => 'quote',
            'id' => $quote->getId(),
            'ref' => '#'.$quote->getId(),
            'client' => $quote->getFullName() ?: (string) $quote->getEmail(),
            'email' => $quote->getEmail(),
            'items' => $items,
            'amount' => $amount,
            'since' => $quote->getUpdatedAt() ?? $quote->getCreatedAt(),
            'route' => $this->quoteRoute($quote),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function orderRow(ImportOrder $order): array
    {
        $items = [];
        foreach ($order->getItems() as $item) {
            $items[] = ['name' => (string) $item->getProductName(), 'quantity' => $item->getQuantity()];
        }
        if ($items === [] && $order->getProductName() !== null) {
            $items[] = ['name' => $order->getProductName(), 'quantity' => 1];
        }

        return [
            'type' => 'order',
            'id' => $order->getId(),
            'ref' => $order->getOrderNumber(),
            'client' => $order->getFullName(),
            'email' => $order->getEmail(),
            'items' => $items,
            'amount' => (float) $order->getTotalAmount() > 0 ? $order->getTotalAmount() : null,
            'since' => $order->getUpdatedAt() ?? $order->getCreatedAt(),
            'route' => $this->orderRoute($order),
        ];
    }
}
