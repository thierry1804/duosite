<?php

namespace App\Service;

use App\Entity\FulfillmentCase;
use App\Entity\FulfillmentLine;
use App\Entity\FulfillmentShipment;
use App\Entity\ImportOrder;
use App\Entity\Quote;
use App\Entity\QuoteStatusHistory;
use App\Repository\FulfillmentCaseRepository;
use App\Repository\ImportOrderStatusHistoryRepository;
use App\Repository\QuoteStatusHistoryRepository;
use App\SupplyChain\SupplyChain;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

class FulfillmentService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private FulfillmentCaseRepository $cases,
        private QuoteStatusHistoryRepository $quoteHistory,
        private ImportOrderStatusHistoryRepository $orderHistory,
        private QuoteTrackerService $quoteTracker,
        private ImportOrderTrackerService $orderTracker,
        private MailerInterface $mailer,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private LoggerInterface $logger,
    ) {}

    public function ensureForQuote(Quote $quote): ?FulfillmentCase
    {
        $existing = $this->cases->findOneByQuote($quote);
        if ($existing instanceof FulfillmentCase) {
            $this->alignQuoteLines($existing, $quote);

            return $existing;
        }

        $floor = SupplyChain::legacyMilestone('quote', (string) $quote->getStatus());
        if ($floor === null) {
            return null;
        }
        if ($floor === SupplyChain::CONFIRMED && $quote->isPaymentRequired() && !$quote->isPaid()) {
            return null;
        }

        $case = new FulfillmentCase();
        $case->setQuote($quote);
        $case->setReference((string) $quote->getQuoteNumber());
        $case->setClientName($quote->getFullName());
        $case->setClientEmail((string) $quote->getEmail());
        $methods = $quote->getShippingMethod();
        $case->setPreferredMode($this->normalizeMode($methods[0] ?? null));

        foreach ($this->quoteLineSpecs($quote) as $spec) {
            $case->addLine($this->newLine($spec['label'], $spec['quantity']));
        }

        $this->seed($case, $floor, $this->quoteMilestoneDate($quote, $floor));
        $this->entityManager->persist($case);
        $this->entityManager->flush();

        return $case;
    }

    public function ensureForImportOrder(ImportOrder $order): ?FulfillmentCase
    {
        $existing = $this->cases->findOneByImportOrder($order);
        if ($existing instanceof FulfillmentCase) {
            return $existing;
        }

        $floor = SupplyChain::legacyMilestone('import', $order->getStatus());
        if ($floor === null) {
            return null;
        }

        $case = new FulfillmentCase();
        $case->setImportOrder($order);
        $case->setReference((string) $order->getOrderNumber());
        $case->setClientName((string) $order->getFullName());
        $case->setClientEmail((string) $order->getEmail());
        $case->setDeliveryAddress($order->getDeliveryAddress());
        $case->setPreferredMode($this->normalizeMode($order->getShippingType()));

        if ($order->getItems()->isEmpty()) {
            $label = trim((string) $order->getProductName());
            $case->addLine($this->newLine($label !== '' ? $label : 'Commande', 1));
        } else {
            foreach ($order->getItems() as $item) {
                $label = trim((string) $item->getProductName());
                $color = trim((string) $item->getColor());
                if ($color !== '') {
                    $label = trim($label.' — '.$color);
                }
                $case->addLine($this->newLine(mb_substr($label !== '' ? $label : 'Article', 0, 180), max(1, $item->getQuantity())));
            }
        }

        $this->seed($case, $floor, $this->orderMilestoneDate($order, $floor));
        $this->entityManager->persist($case);
        $this->entityManager->flush();

        return $case;
    }

    public function purchase(FulfillmentCase $case, int $lineId, \DateTimeImmutable $date, ?string $supplierReference, ?\DateTimeImmutable $expected): void
    {
        $line = $this->requireLine($case, $lineId, SupplyChain::present($case->snapshot())['purchaseLineIds']);
        $before = SupplyChain::current($case->snapshot());
        $this->markPurchased($line, $date, $supplierReference, $expected);
        $this->commit($case, $before);
    }

    /**
     * @param array<int|string, mixed> $rows
     */
    public function purchaseBatch(FulfillmentCase $case, array $rows): void
    {
        $allowed = SupplyChain::present($case->snapshot())['purchaseLineIds'];
        $before = SupplyChain::current($case->snapshot());
        $count = 0;
        foreach ($rows as $lineId => $row) {
            if (!is_array($row) || trim((string) ($row['date'] ?? '')) === '') {
                continue;
            }
            $id = (int) $lineId;
            $line = $this->requireLine($case, $id, $allowed);
            $expected = trim((string) ($row['expected'] ?? ''));
            $this->markPurchased(
                $line,
                $this->parseDay((string) $row['date']),
                isset($row['supplierReference']) ? (string) $row['supplierReference'] : null,
                $expected === '' ? null : $this->parseDay($expected)
            );
            ++$count;
        }
        if ($count === 0) {
            throw new \InvalidArgumentException('Indiquez la date d\'achat d\'au moins un article.');
        }
        $this->commit($case, $before);
    }

    public function receive(FulfillmentCase $case, int $lineId, \DateTimeImmutable $date, int $quantity): void
    {
        $line = $this->requireLine($case, $lineId, SupplyChain::present($case->snapshot())['receiveLineIds']);
        if ($quantity < 1 || $quantity > $line->getQuantity()) {
            throw new \InvalidArgumentException('La quantité reçue doit être comprise entre 1 et la quantité commandée.');
        }
        $before = SupplyChain::current($case->snapshot());
        $line->setReceived(true);
        $line->setReceivedAt($date);
        $line->setQuantityReceived($quantity);
        $this->commit($case, $before);
    }

    public function warehouse(FulfillmentCase $case, int $lineId, \DateTimeImmutable $date, string $inspection): void
    {
        $line = $this->requireLine($case, $lineId, SupplyChain::present($case->snapshot())['warehouseLineIds']);
        if (!in_array($inspection, ['ok', 'issue'], true)) {
            throw new \InvalidArgumentException('Indiquez si le contrôle est conforme ou en écart.');
        }
        $before = SupplyChain::current($case->snapshot());
        $line->setWarehoused(true);
        $line->setWarehousedAt($date);
        $line->setInspection($inspection);
        $this->commit($case, $before);
    }

    /**
     * @param list<int> $lineIds
     * @param array<string, mixed> $data
     */
    public function depart(FulfillmentCase $case, array $lineIds, array $data): void
    {
        $view = SupplyChain::present($case->snapshot());
        $allowed = $view['departLineIds'];
        $chosen = array_values(array_unique(array_map('intval', $lineIds)));
        if ($chosen === []) {
            throw new \InvalidArgumentException('Choisissez au moins un article pour ce départ.');
        }
        foreach ($chosen as $id) {
            if (!in_array($id, $allowed, true)) {
                throw new \InvalidArgumentException('Un article choisi n\'est pas prêt à partir.');
            }
        }
        $errors = SupplyChain::departureErrors($data, false);
        if ($errors !== []) {
            throw new \InvalidArgumentException(implode(' ', $errors));
        }

        $before = SupplyChain::current($case->snapshot());
        $shipment = new FulfillmentShipment();
        $shipment->setShippingMode((string) $data['shippingMode']);
        $shipment->setWeightKg($this->decimal((string) $data['weightKg'], 3));
        $shipment->setVolumeM3($this->decimal((string) $data['volumeM3'], 3));
        $shipment->setFreightCost($this->decimal((string) $data['freightCost'], 2));
        $shipment->setGoodsValue($this->decimal((string) $data['goodsValue'], 2));
        $quoted = $this->blankToNull(isset($data['quotedFreight']) ? (string) $data['quotedFreight'] : null);
        if ($quoted !== null) {
            $shipment->setQuotedFreight($this->decimal($quoted, 2));
        }
        $shipment->setTransportReference($this->blankToNull(isset($data['transportReference']) ? (string) $data['transportReference'] : null));
        $shipment->setEtaOn($data['etaOn'] instanceof \DateTimeImmutable ? $data['etaOn'] : null);
        $shipment->setDeparted(true);
        $shipment->setDepartedAt($data['departedAt'] instanceof \DateTimeImmutable ? $data['departedAt'] : new \DateTimeImmutable());
        $case->addShipment($shipment);
        $this->entityManager->persist($shipment);
        $this->entityManager->flush();

        foreach ($chosen as $id) {
            $line = $case->findLine($id);
            if ($line instanceof FulfillmentLine) {
                $line->setShipment($shipment);
            }
        }
        $this->commit($case, $before);
    }

    public function arrive(FulfillmentCase $case, int $shipmentId, \DateTimeImmutable $date, string $place): void
    {
        $shipment = $this->requireShipment($case, $shipmentId, SupplyChain::present($case->snapshot())['arriveShipmentIds']);
        $place = trim($place);
        if ($place === '') {
            throw new \InvalidArgumentException('Indiquez le lieu d\'arrivée.');
        }
        $before = SupplyChain::current($case->snapshot());
        $shipment->setArrived(true);
        $shipment->setArrivedAt($date);
        $shipment->setArrivalPlace(mb_substr($place, 0, 150));
        $this->commit($case, $before);
    }

    public function makeAvailable(FulfillmentCase $case, int $shipmentId, \DateTimeImmutable $date, string $mode, string $place): void
    {
        $shipment = $this->requireShipment($case, $shipmentId, SupplyChain::present($case->snapshot())['availableShipmentIds']);
        if (!in_array($mode, ['pickup', 'delivery'], true)) {
            throw new \InvalidArgumentException('Indiquez s\'il s\'agit d\'un retrait ou d\'une livraison.');
        }
        $place = trim($place);
        if ($place === '') {
            throw new \InvalidArgumentException('Indiquez le lieu de retrait ou l\'adresse de livraison.');
        }
        $before = SupplyChain::current($case->snapshot());
        $shipment->setAvailable(true);
        $shipment->setAvailableAt($date);
        $shipment->setHandoverMode($mode);
        $shipment->setHandoverPlace($place);
        $this->commit($case, $before);
    }

    public function handOver(FulfillmentCase $case, int $shipmentId, \DateTimeImmutable $date, string $receivedBy): void
    {
        $shipment = $this->requireShipment($case, $shipmentId, SupplyChain::present($case->snapshot())['handoverShipmentIds']);
        $receivedBy = trim($receivedBy);
        if ($receivedBy === '') {
            throw new \InvalidArgumentException('Indiquez qui a réceptionné la commande.');
        }
        $before = SupplyChain::current($case->snapshot());
        $shipment->setHandedOver(true);
        $shipment->setHandedOverAt($date);
        $shipment->setReceivedBy(mb_substr($receivedBy, 0, 150));
        $this->commit($case, $before);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function completeFreight(FulfillmentCase $case, int $shipmentId, array $data): void
    {
        $shipment = $case->findShipment($shipmentId);
        if (!$shipment instanceof FulfillmentShipment || !$shipment->isDeparted()) {
            throw new \InvalidArgumentException('Cette expédition ne peut pas recevoir de chiffres de fret.');
        }
        $errors = SupplyChain::departureErrors($data, false);
        if ($errors !== []) {
            throw new \InvalidArgumentException(implode(' ', $errors));
        }
        $shipment->setShippingMode((string) $data['shippingMode']);
        $shipment->setWeightKg($this->decimal((string) $data['weightKg'], 3));
        $shipment->setVolumeM3($this->decimal((string) $data['volumeM3'], 3));
        $shipment->setFreightCost($this->decimal((string) $data['freightCost'], 2));
        $shipment->setGoodsValue($this->decimal((string) $data['goodsValue'], 2));
        $quoted = $this->blankToNull(isset($data['quotedFreight']) ? (string) $data['quotedFreight'] : null);
        $shipment->setQuotedFreight($quoted !== null ? $this->decimal($quoted, 2) : null);
        $shipment->setTransportReference($this->blankToNull(isset($data['transportReference']) ? (string) $data['transportReference'] : null));
        $this->entityManager->flush();
    }

    public function updateAlerts(
        FulfillmentCase $case,
        bool $supplierDelay,
        bool $awaitingDeparture,
        ?\DateTimeImmutable $nextDepartureOn,
        bool $customsHold,
        ?string $customsNote
    ): void {
        $case->setSupplierDelay($supplierDelay);
        $case->setAwaitingDeparture($awaitingDeparture);
        $case->setNextDepartureOn($awaitingDeparture ? $nextDepartureOn : null);
        $case->setCustomsHold($customsHold);
        $case->setCustomsNote($customsHold ? $this->blankToNull($customsNote) : null);
        $this->entityManager->flush();
    }

    private function commit(FulfillmentCase $case, ?string $before): void
    {
        $this->entityManager->flush();
        $after = SupplyChain::current($case->snapshot());
        $this->syncCommercialStatus($case, $before, $after);
        $this->notify($case, $before, $after);
    }

    private function syncCommercialStatus(FulfillmentCase $case, ?string $before, ?string $after): void
    {
        if ($after === null || $before === $after) {
            return;
        }

        $quote = $case->getQuote();
        if ($quote instanceof Quote) {
            $status = (string) $quote->getStatus();
            try {
                if ($after === SupplyChain::HANDED_OVER && $status !== 'delivered' && $this->quoteTracker->isTransitionAllowed($status, 'delivered')) {
                    $this->quoteTracker->changeStatus($quote, 'delivered', 'Remise au client enregistrée dans le suivi logistique.', null, false);
                } elseif (
                    SupplyChain::position($after) >= SupplyChain::position(SupplyChain::DEPARTED)
                    && SupplyChain::position($before) < SupplyChain::position(SupplyChain::DEPARTED)
                    && !in_array($status, ['shipped', 'delivered'], true)
                    && $this->quoteTracker->isTransitionAllowed($status, 'shipped')
                ) {
                    $this->quoteTracker->changeStatus($quote, 'shipped', 'Départ de Chine enregistré dans le suivi logistique.', null, false);
                }
            } catch (\InvalidArgumentException $e) {
                $this->logger->warning('Suivi logistique : statut devis non synchronisé', ['error' => $e->getMessage()]);
            }
        }

        $order = $case->getImportOrder();
        if ($order instanceof ImportOrder) {
            $status = $order->getStatus();
            try {
                $possible = $this->orderTracker->getPossibleTransitions($status);
                if ($after === SupplyChain::HANDED_OVER && isset($possible['delivered'])) {
                    $this->orderTracker->changeStatus($order, 'delivered', 'Remise au client enregistrée dans le suivi logistique.', null, false);
                } elseif ($after === SupplyChain::ARRIVED && isset($possible['in_transit'])) {
                    $this->orderTracker->changeStatus($order, 'in_transit', 'Arrivée à Madagascar enregistrée dans le suivi logistique.', null, false);
                } elseif (
                    $after === SupplyChain::DEPARTED
                    && SupplyChain::position($before) < SupplyChain::position(SupplyChain::DEPARTED)
                    && isset($possible['shipped_from_china'])
                ) {
                    $this->orderTracker->changeStatus($order, 'shipped_from_china', 'Départ de Chine enregistré dans le suivi logistique.', null, false);
                }
            } catch (\InvalidArgumentException $e) {
                $this->logger->warning('Suivi logistique : statut commande non synchronisé', ['error' => $e->getMessage()]);
            }
        }
    }

    private function notify(FulfillmentCase $case, ?string $before, ?string $after): void
    {
        if ($after === null || $before === $after || empty(SupplyChain::NOTIFIED[$after])) {
            return;
        }
        $emailAddress = trim($case->getClientEmail());
        if ($emailAddress === '' || !filter_var($emailAddress, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $view = SupplyChain::present($case->snapshot());
        $detail = null;
        foreach ($view['steps'] as $step) {
            if ($step['code'] === $after) {
                $detail = $step['detail'];
                break;
            }
        }

        try {
            $email = (new Email())
                ->from(new Address('commercial@duoimport.mg', 'Duo Import MDG'))
                ->to($emailAddress)
                ->subject(sprintf('%s — %s', $case->getReference(), SupplyChain::LABELS[$after]))
                ->html($this->twig->render('emails/supply_chain_update.html.twig', [
                    'clientName' => $case->getClientName(),
                    'reference' => $case->getReference(),
                    'label' => SupplyChain::LABELS[$after],
                    'detail' => $detail,
                    'shipments' => $view['shipments'],
                    'trackingUrl' => $this->trackingUrl($case),
                ]));
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            $this->logger->error('Suivi logistique : e-mail client non envoyé', [
                'reference' => $case->getReference(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function trackingUrl(FulfillmentCase $case): string
    {
        $quote = $case->getQuote();
        if ($quote instanceof Quote && $quote->getTrackingToken()) {
            return $this->urls->generate('app_tracking_show', ['token' => $quote->getTrackingToken()], UrlGeneratorInterface::ABSOLUTE_URL);
        }
        $order = $case->getImportOrder();
        if ($order instanceof ImportOrder && $order->getTrackingToken()) {
            return $this->urls->generate('app_import_order_tracking_show', ['token' => $order->getTrackingToken()], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return '';
    }

    private function seed(FulfillmentCase $case, string $floor, \DateTimeImmutable $when): void
    {
        $case->setConfirmedAt($when);
        $case->setFloor($floor === SupplyChain::CONFIRMED ? null : $floor);
        $rank = SupplyChain::position($floor);
        foreach ($case->getLines() as $line) {
            if ($rank >= SupplyChain::position(SupplyChain::PURCHASED)) {
                $line->setPurchased(true);
            }
            if ($rank >= SupplyChain::position(SupplyChain::RECEIVED)) {
                $line->setReceived(true);
                $line->setQuantityReceived($line->getQuantity());
            }
            if ($rank >= SupplyChain::position(SupplyChain::WAREHOUSED)) {
                $line->setWarehoused(true);
            }
        }
        if ($rank < SupplyChain::position(SupplyChain::DEPARTED)) {
            return;
        }

        $shipment = new FulfillmentShipment();
        $shipment->setLegacy(true);
        $shipment->setDeparted(true);
        $shipment->setDepartedAt($when);
        if ($rank >= SupplyChain::position(SupplyChain::ARRIVED)) {
            $shipment->setArrived(true);
        }
        if ($rank >= SupplyChain::position(SupplyChain::AVAILABLE)) {
            $shipment->setAvailable(true);
        }
        if ($rank >= SupplyChain::position(SupplyChain::HANDED_OVER)) {
            $shipment->setHandedOver(true);
            $shipment->setHandedOverAt($when);
        }
        $case->addShipment($shipment);
        foreach ($case->getLines() as $line) {
            $line->setShipment($shipment);
        }
    }

    private function quoteMilestoneDate(Quote $quote, string $floor): \DateTimeImmutable
    {
        $wanted = $floor === SupplyChain::HANDED_OVER ? 'delivered' : ($floor === SupplyChain::DEPARTED ? 'shipped' : null);
        if ($wanted !== null) {
            foreach ($this->quoteHistory->findByQuoteOrderedAsc($quote) as $entry) {
                if ($entry instanceof QuoteStatusHistory && $entry->getNewStatus() === $wanted && $entry->getCreatedAt() instanceof \DateTimeImmutable) {
                    return $entry->getCreatedAt();
                }
            }
        }

        return $quote->getUpdatedAt() ?? $quote->getCreatedAt() ?? new \DateTimeImmutable();
    }

    private function orderMilestoneDate(ImportOrder $order, string $floor): \DateTimeImmutable
    {
        $wanted = match ($floor) {
            SupplyChain::HANDED_OVER => 'delivered',
            SupplyChain::DEPARTED => 'shipped_from_china',
            default => null,
        };
        if ($wanted !== null) {
            $history = array_reverse($this->orderHistory->findByImportOrder($order));
            foreach ($history as $entry) {
                if ($entry->getNewStatus() === $wanted && $entry->getCreatedAt() instanceof \DateTimeImmutable) {
                    return $entry->getCreatedAt();
                }
                if ($floor === SupplyChain::DEPARTED && $entry->getNewStatus() === 'in_transit' && $entry->getCreatedAt() instanceof \DateTimeImmutable) {
                    return $entry->getCreatedAt();
                }
            }
        }

        return $order->getUpdatedAt() ?? $order->getCreatedAt() ?? new \DateTimeImmutable();
    }

    /**
     * @return list<array{key: string, label: string, quantity: int}>
     */
    private function quoteLineSpecs(Quote $quote): array
    {
        $accepted = $this->acceptedSpecs($quote);
        if ($accepted !== []) {
            return $accepted;
        }

        $specs = [];
        foreach ($quote->getItems() as $item) {
            $label = SupplyChain::articleName((string) ($item->getDescription() ?: $item->getOtherProductType() ?: $item->getProductType() ?: 'Article'));
            $specs[] = [
                'key' => mb_strtolower($label),
                'label' => $label,
                'quantity' => max(1, (int) $item->getQuantity()),
            ];
        }
        if ($specs === []) {
            $specs[] = ['key' => 'commande', 'label' => 'Commande', 'quantity' => 1];
        }

        return $specs;
    }

    /**
     * Lignes encore présentes sur l'offre acceptée. Tableau vide s'il n'y a pas d'offre acceptée.
     *
     * @return list<array{key: string, label: string, quantity: int}>
     */
    private function acceptedSpecs(Quote $quote): array
    {
        $offer = null;
        foreach ($quote->getOffers() as $candidate) {
            if ($candidate->getStatus() === 'accepted') {
                $offer = $candidate;
            }
        }
        if ($offer === null) {
            return [];
        }

        $specs = [];
        foreach ($offer->getProductProposals() as $proposal) {
            $item = $proposal->getQuoteItem();
            if ($item === null) {
                continue;
            }
            $label = SupplyChain::articleName((string) ($item->getDescription() ?: $item->getOtherProductType() ?: $item->getProductType() ?: 'Article'));
            $specs[] = [
                'key' => mb_strtolower($label),
                'label' => $label,
                'quantity' => max(1, (int) $item->getQuantity()),
            ];
        }

        return $specs;
    }

    private function alignQuoteLines(FulfillmentCase $case, Quote $quote): void
    {
        $specs = $this->acceptedSpecs($quote);
        if ($specs === []) {
            $changed = false;
            foreach ($case->getLines() as $line) {
                $clean = SupplyChain::articleName($line->getLabel());
                if ($clean !== $line->getLabel()) {
                    $line->setLabel($clean);
                    $changed = true;
                }
            }
            if ($changed) {
                $this->entityManager->flush();
            }

            return;
        }

        $used = [];
        $changed = false;
        foreach ($case->getLines()->toArray() as $line) {
            $key = mb_strtolower(SupplyChain::articleName($line->getLabel()));
            $match = null;
            foreach ($specs as $index => $spec) {
                if (!isset($used[$index]) && $spec['key'] === $key) {
                    $match = $index;
                    break;
                }
            }
            if ($match === null) {
                if ($this->lineStarted($line)) {
                    continue;
                }
                $case->removeLine($line);
                $this->entityManager->remove($line);
                $changed = true;
                continue;
            }
            $used[$match] = true;
            if ($line->getLabel() !== $specs[$match]['label']) {
                $line->setLabel($specs[$match]['label']);
                $changed = true;
            }
            if (!$line->isPurchased() && $line->getQuantity() !== $specs[$match]['quantity']) {
                $line->setQuantity($specs[$match]['quantity']);
                $changed = true;
            }
        }
        foreach ($specs as $index => $spec) {
            if (isset($used[$index])) {
                continue;
            }
            $case->addLine($this->newLine($spec['label'], $spec['quantity']));
            $changed = true;
        }
        if ($changed) {
            $this->entityManager->flush();
        }
    }

    private function lineStarted(FulfillmentLine $line): bool
    {
        return $line->isPurchased() || $line->isReceived() || $line->isWarehoused() || $line->getShipment() !== null;
    }

    private function markPurchased(FulfillmentLine $line, \DateTimeImmutable $date, ?string $supplierReference, ?\DateTimeImmutable $expected): void
    {
        $line->setPurchased(true);
        $line->setPurchasedAt($date);
        $line->setSupplierReference($this->blankToNull($supplierReference));
        $line->setExpectedWarehouseOn($expected);
    }

    private function parseDay(string $value): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
        if (!$date instanceof \DateTimeImmutable) {
            throw new \InvalidArgumentException('Indiquez une date valide.');
        }

        return $date;
    }

    private function newLine(string $label, int $quantity): FulfillmentLine
    {
        $line = new FulfillmentLine();
        $line->setLabel($label !== '' ? $label : 'Article');
        $line->setQuantity($quantity);

        return $line;
    }

    /**
     * @param list<int> $allowed
     */
    private function requireLine(FulfillmentCase $case, int $lineId, array $allowed): FulfillmentLine
    {
        $line = $case->findLine($lineId);
        if (!$line instanceof FulfillmentLine || !in_array($lineId, $allowed, true)) {
            throw new \InvalidArgumentException('Cet article n\'est pas à cette étape.');
        }

        return $line;
    }

    /**
     * @param list<int> $allowed
     */
    private function requireShipment(FulfillmentCase $case, int $shipmentId, array $allowed): FulfillmentShipment
    {
        $shipment = $case->findShipment($shipmentId);
        if (!$shipment instanceof FulfillmentShipment || !in_array($shipmentId, $allowed, true)) {
            throw new \InvalidArgumentException('Cette expédition n\'est pas à cette étape.');
        }

        return $shipment;
    }

    private function normalizeMode(?string $mode): ?string
    {
        return match ($mode) {
            'air_express' => 'aerien_express',
            'air_normal' => 'aerien_normal',
            'maritime', 'aerien_express', 'aerien_normal' => $mode,
            default => null,
        };
    }

    private function blankToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function decimal(string $value, int $scale): string
    {
        $normalized = str_replace([' ', ','], ['', '.'], trim($value));
        if (!is_numeric($normalized)) {
            throw new \InvalidArgumentException('Nombre invalide.');
        }

        return number_format((float) $normalized, $scale, '.', '');
    }
}
