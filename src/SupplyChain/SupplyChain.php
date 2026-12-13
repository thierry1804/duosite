<?php

namespace App\SupplyChain;

/**
 * Règles de la chaîne logistique, indépendantes de la base.
 * Les étapes 1 à 4 portent sur les articles. Les étapes 5 à 8 portent sur les expéditions.
 */
final class SupplyChain
{
    public const CONFIRMED = 'confirmed';
    public const PURCHASED = 'purchased';
    public const RECEIVED = 'received_supplier';
    public const WAREHOUSED = 'in_warehouse_cn';
    public const DEPARTED = 'departed';
    public const ARRIVED = 'arrived_mg';
    public const AVAILABLE = 'available';
    public const HANDED_OVER = 'handed_over';

    public const ORDER = [
        self::CONFIRMED,
        self::PURCHASED,
        self::RECEIVED,
        self::WAREHOUSED,
        self::DEPARTED,
        self::ARRIVED,
        self::AVAILABLE,
        self::HANDED_OVER,
    ];

    public const LABELS = [
        self::CONFIRMED => 'Commande confirmée',
        self::PURCHASED => 'Achat effectué',
        self::RECEIVED => 'Reçu du fournisseur',
        self::WAREHOUSED => 'Au dépôt en Chine',
        self::DEPARTED => 'Parti de Chine',
        self::ARRIVED => 'Arrivé à Madagascar',
        self::AVAILABLE => 'Disponible',
        self::HANDED_OVER => 'Remis',
    ];

    /** Étapes qui changent l'attente du client et justifient un e-mail. */
    public const NOTIFIED = [
        self::CONFIRMED => false,
        self::PURCHASED => true,
        self::RECEIVED => false,
        self::WAREHOUSED => true,
        self::DEPARTED => true,
        self::ARRIVED => true,
        self::AVAILABLE => true,
        self::HANDED_OVER => true,
    ];

    /** @var (\Closure(?string): string)|null Nom d'un mode à partir de son code, fourni par l'application. */
    private static ?\Closure $modeName = null;

    public static function setModeNameResolver(?\Closure $resolver): void
    {
        self::$modeName = $resolver;
    }

    /**
     * @param array<string, mixed> $case
     */
    public static function current(array $case): ?string
    {
        $computed = self::computed($case);
        $floor = $case['floor'] ?? null;
        if (!is_string($floor) || !in_array($floor, self::ORDER, true)) {
            return $computed;
        }
        if ($computed === null) {
            return $floor;
        }

        return self::position($computed) >= self::position($floor) ? $computed : $floor;
    }

    /**
     * @param array<string, mixed> $case
     */
    public static function queue(array $case): string
    {
        return match (self::current($case)) {
            self::CONFIRMED => 'to_purchase',
            self::PURCHASED, self::RECEIVED => 'awaiting_receipt',
            self::WAREHOUSED => 'ready_to_ship',
            self::DEPARTED => 'in_transit',
            self::ARRIVED, self::AVAILABLE => 'to_hand_over',
            default => 'done',
        };
    }

    public static function next(?string $current): string
    {
        return match ($current) {
            self::CONFIRMED => 'purchase',
            self::PURCHASED => 'receive',
            self::RECEIVED => 'warehouse',
            self::WAREHOUSED => 'depart',
            self::DEPARTED => 'arrive',
            self::ARRIVED => 'available',
            self::AVAILABLE => 'handover',
            default => 'none',
        };
    }

    public static function legacyMilestone(string $channel, string $status): ?string
    {
        if ($channel === 'quote') {
            return match ($status) {
                'delivered' => self::HANDED_OVER,
                'shipped' => self::DEPARTED,
                'converted' => self::CONFIRMED,
                default => null,
            };
        }

        return match ($status) {
            'delivered' => self::HANDED_OVER,
            'in_transit', 'shipped_from_china' => self::DEPARTED,
            'paid' => self::CONFIRMED,
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    public static function departureErrors(array $data, bool $legacy = false): array
    {
        if ($legacy) {
            return [];
        }

        $errors = [];
        $mode = $data['shippingMode'] ?? null;
        if (!is_string($mode) || trim($mode) === '') {
            $errors[] = 'Indiquez le mode d\'envoi.';
        }
        if (self::positiveNumber($data['weightKg'] ?? null) === null) {
            $errors[] = 'Indiquez le poids en kg.';
        }
        if (self::positiveNumber($data['volumeM3'] ?? null) === null) {
            $errors[] = 'Indiquez le volume en m³.';
        }
        if (self::zeroOrMore($data['freightCost'] ?? null) === null) {
            $errors[] = 'Indiquez le coût du fret.';
        }
        if (self::zeroOrMore($data['goodsValue'] ?? null) === null) {
            $errors[] = 'Indiquez la valeur de la marchandise.';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $case
     * @return array<string, mixed>
     */
    public static function present(array $case): array
    {
        $current = self::current($case);
        $byId = self::shipmentsById($case);
        $steps = [];
        foreach (self::ORDER as $code) {
            $state = self::state($code, $current);
            $steps[] = [
                'code' => $code,
                'label' => self::LABELS[$code],
                'state' => $state,
                'date' => $state === 'upcoming' ? null : self::visibleDate($code, $case, $byId),
                'detail' => self::detail($code, $case, $current, $byId),
            ];
        }

        return [
            'steps' => $steps,
            'current' => $current,
            'currentLabel' => $current !== null ? self::LABELS[$current] : null,
            'queue' => self::queue($case),
            'next' => self::next($current),
            'alerts' => self::alerts($case, $byId),
            'notified' => self::NOTIFIED,
            'lines' => self::publicLines($case, $byId),
            'shipments' => self::publicShipments($case['shipments'] ?? []),
            'freightMissing' => self::freightMissing($case),
            'purchaseLineIds' => self::lineIds($case, $byId, 'purchase'),
            'receiveLineIds' => self::lineIds($case, $byId, 'receive'),
            'warehouseLineIds' => self::lineIds($case, $byId, 'warehouse'),
            'departLineIds' => self::lineIds($case, $byId, 'depart'),
            'arriveShipmentIds' => self::shipmentIds($case, 'arrive'),
            'availableShipmentIds' => self::shipmentIds($case, 'available'),
            'handoverShipmentIds' => self::shipmentIds($case, 'handover'),
        ];
    }

    public static function position(?string $code): int
    {
        if ($code === null) {
            return -1;
        }
        $position = array_search($code, self::ORDER, true);

        return $position === false ? -1 : (int) $position;
    }

    public static function articleName(string $label): string
    {
        $name = preg_replace('#https?://\S+#iu', "\n", $label) ?? $label;
        $lines = preg_split('/\R/u', $name) ?: [];
        $first = '';
        foreach ($lines as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $line) ?? $line);
            if ($line !== '') {
                $first = trim($line, " \t\n\r\0\x0B-—·");
                break;
            }
        }
        if ($first === '') {
            return 'Article';
        }
        if (mb_strlen($first) > 140) {
            return mb_substr($first, 0, 137).'…';
        }

        return $first;
    }

    public static function parseDay(string $value): \DateTimeImmutable
    {
        $value = trim($value);
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $match) === 1) {
            $value = sprintf('%04d-%02d-%02d', (int) $match[3], (int) $match[2], (int) $match[1]);
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if (
            !$date instanceof \DateTimeImmutable
            || ($errors !== false && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0))
        ) {
            throw new \InvalidArgumentException('Indiquez une date au format jj/mm/aaaa.');
        }

        return $date;
    }

    public static function modeLabel(?string $mode): ?string
    {
        if ($mode === null || $mode === '') {
            return null;
        }

        return self::$modeName ? (self::$modeName)($mode) : $mode;
    }

    /**
     * @param array<string, mixed> $case
     */
    private static function computed(array $case): ?string
    {
        if (!($case['confirmedAt'] ?? null) instanceof \DateTimeInterface) {
            return null;
        }

        $lines = self::lines($case);
        $byId = self::shipmentsById($case);
        if (!self::every($lines, static fn (array $line): bool => self::linePurchased($line))) {
            return self::CONFIRMED;
        }
        if (!self::every($lines, static fn (array $line): bool => self::lineReceived($line))) {
            return self::PURCHASED;
        }
        if (!self::every($lines, static fn (array $line): bool => self::lineWarehoused($line))) {
            return self::RECEIVED;
        }
        if (!self::every($lines, static fn (array $line): bool => self::lineDeparted($line, $byId))) {
            return self::WAREHOUSED;
        }
        if (!self::everyShipment($lines, $byId, 'arrived')) {
            return self::DEPARTED;
        }
        if (!self::everyShipment($lines, $byId, 'available')) {
            return self::ARRIVED;
        }
        if (!self::everyShipment($lines, $byId, 'handedOver')) {
            return self::AVAILABLE;
        }

        return self::HANDED_OVER;
    }

    /**
     * @param array<string, mixed> $case
     * @param array<int, array<string, mixed>> $byId
     */
    private static function visibleDate(string $code, array $case, array $byId): ?string
    {
        $floor = $case['floor'] ?? null;
        if (is_string($floor) && self::position($code) < self::position($floor)) {
            return null;
        }
        $date = self::stepDate($code, $case, $byId);

        return $date?->format('d/m/Y');
    }

    /**
     * @param array<string, mixed> $case
     * @param array<int, array<string, mixed>> $byId
     */
    private static function stepDate(string $code, array $case, array $byId): ?\DateTimeInterface
    {
        $lines = self::lines($case);

        return match ($code) {
            self::CONFIRMED => self::asDate($case['confirmedAt'] ?? null),
            self::PURCHASED => self::every($lines, self::linePurchased(...))
                ? self::latest(array_map(static fn (array $line) => $line['purchasedAt'] ?? null, $lines))
                : null,
            self::RECEIVED => self::every($lines, self::lineReceived(...))
                ? self::latest(array_map(static fn (array $line) => $line['receivedAt'] ?? null, $lines))
                : null,
            self::WAREHOUSED => self::every($lines, self::lineWarehoused(...))
                ? self::latest(array_map(static fn (array $line) => $line['warehousedAt'] ?? null, $lines))
                : null,
            self::DEPARTED => self::every($lines, static fn (array $line): bool => self::lineDeparted($line, $byId))
                ? self::latest(array_map(static fn (array $line) => $byId[$line['shipmentId']]['departedAt'] ?? null, $lines))
                : null,
            self::ARRIVED => self::everyShipment($lines, $byId, 'arrived')
                ? self::latest(array_map(static fn (array $line) => $byId[$line['shipmentId']]['arrivedAt'] ?? null, $lines))
                : null,
            self::AVAILABLE => self::everyShipment($lines, $byId, 'available')
                ? self::latest(array_map(static fn (array $line) => $byId[$line['shipmentId']]['availableAt'] ?? null, $lines))
                : null,
            self::HANDED_OVER => self::everyShipment($lines, $byId, 'handedOver')
                ? self::latest(array_map(static fn (array $line) => $byId[$line['shipmentId']]['handedOverAt'] ?? null, $lines))
                : null,
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $case
     * @param array<int, array<string, mixed>> $byId
     */
    private static function detail(string $code, array $case, ?string $current, array $byId): ?string
    {
        if ($code === self::WAREHOUSED) {
            $atDepot = 0;
            $gone = 0;
            foreach (self::lines($case) as $line) {
                if (self::lineDeparted($line, $byId)) {
                    ++$gone;
                } elseif (self::lineWarehoused($line)) {
                    ++$atDepot;
                }
            }
            if ($atDepot > 0 && $gone > 0) {
                return self::articles($atDepot).' au dépôt, '.$gone.' déjà parti';
            }
            if ($current === self::WAREHOUSED && !empty($case['awaitingDeparture'])) {
                $when = self::asDate($case['nextDepartureOn'] ?? null);
                if ($when instanceof \DateTimeInterface) {
                    return 'En attente du prochain départ — '.$when->format('d/m/Y');
                }

                return 'En attente du prochain départ';
            }
        }

        if ($code === self::ARRIVED && $current === self::ARRIVED && !empty($case['customsHold'])) {
            return 'Formalités en cours';
        }

        if ($code === self::DEPARTED && self::state($code, $current) !== 'upcoming') {
            return self::freightDetail($case['shipments'] ?? []);
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $shipments
     */
    private static function freightDetail(array $shipments): ?string
    {
        $parts = [];
        foreach ($shipments as $shipment) {
            if (empty($shipment['departed'])) {
                continue;
            }
            if (self::positiveNumber($shipment['weightKg'] ?? null) === null) {
                continue;
            }
            $mode = self::modeLabel(is_string($shipment['shippingMode'] ?? null) ? $shipment['shippingMode'] : null);
            $bit = trim(($mode ?? '').' · '.self::formatMeasure($shipment['weightKg'], 'kg').' · '.self::formatMeasure($shipment['volumeM3'], 'm³'));
            $freight = self::zeroOrMore($shipment['freightCost'] ?? null);
            if ($freight !== null) {
                $quoted = self::zeroOrMore($shipment['quotedFreight'] ?? null);
                if ($quoted !== null && abs((float) $quoted - (float) $freight) >= 0.01) {
                    $bit .= ' · fret estimé '.self::formatMoney($quoted).' · fret réel '.self::formatMoney($freight);
                } else {
                    $bit .= ' · fret '.self::formatMoney($freight);
                }
            }
            $parts[] = $bit;
        }

        if ($parts === []) {
            return null;
        }

        return implode(' / ', $parts);
    }

    /**
     * @param array<string, mixed> $case
     * @param array<int, array<string, mixed>> $byId
     * @return array<string, mixed>
     */
    private static function alerts(array $case, array $byId): array
    {
        $partial = false;
        $nonConform = false;
        $stages = [];
        foreach (self::lines($case) as $line) {
            $stages[] = self::lineStage($line, $byId);
            if (!empty($line['received']) && !self::lineReceived($line)) {
                $partial = true;
            }
            if (($line['inspection'] ?? null) === 'issue') {
                $nonConform = true;
            }
            $receivedQty = $line['quantityReceived'] ?? null;
            if ($receivedQty !== null && (int) $receivedQty < (int) ($line['quantity'] ?? 0) && (int) $receivedQty > 0) {
                $nonConform = true;
            }
        }
        if (count(array_unique($stages)) > 1) {
            $partial = true;
        }

        return [
            'partial' => $partial,
            'supplier_delay' => !empty($case['supplierDelay']),
            'customs_hold' => !empty($case['customsHold']),
            'awaiting_departure' => !empty($case['awaitingDeparture']),
            'non_conform' => $nonConform,
            'customs_note' => is_string($case['customsNote'] ?? null) && $case['customsNote'] !== '' ? $case['customsNote'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $line
     * @param array<int, array<string, mixed>> $byId
     */
    private static function lineStage(array $line, array $byId): string
    {
        if (!self::linePurchased($line)) {
            return 'confirmed';
        }
        if (!self::lineReceived($line)) {
            return 'purchased';
        }
        if (!self::lineWarehoused($line)) {
            return 'received';
        }
        if (!self::lineDeparted($line, $byId)) {
            return 'warehoused';
        }
        $shipment = $byId[$line['shipmentId']] ?? [];
        if (empty($shipment['arrived'])) {
            return 'departed';
        }
        if (empty($shipment['available'])) {
            return 'arrived';
        }
        if (empty($shipment['handedOver'])) {
            return 'available';
        }

        return 'handed_over';
    }

    /**
     * @param array<string, mixed> $case
     * @param array<int, array<string, mixed>> $byId
     * @return list<array<string, mixed>>
     */
    private static function publicLines(array $case, array $byId): array
    {
        $rows = [];
        foreach (self::lines($case) as $line) {
            $rows[] = [
                'id' => (int) ($line['id'] ?? 0),
                'label' => (string) ($line['label'] ?? 'Article'),
                'quantity' => (int) ($line['quantity'] ?? 0),
                'quantityReceived' => isset($line['quantityReceived']) && $line['quantityReceived'] !== null ? (int) $line['quantityReceived'] : null,
                'supplierReference' => is_string($line['supplierReference'] ?? null) && $line['supplierReference'] !== '' ? $line['supplierReference'] : null,
                'inspection' => $line['inspection'] ?? null,
                'stage' => self::stageLabel(self::lineStage($line, $byId)),
            ];
        }

        return $rows;
    }

    private static function stageLabel(string $stage): string
    {
        return match ($stage) {
            'confirmed' => 'À acheter',
            'purchased' => 'Achat passé',
            'received' => 'Reçu du fournisseur',
            'warehoused' => 'Au dépôt',
            'departed' => 'Parti',
            'arrived' => 'Arrivé',
            'available' => 'Disponible',
            'handed_over' => 'Remis',
            default => $stage,
        };
    }

    /**
     * @param list<array<string, mixed>> $shipments
     * @return list<array<string, mixed>>
     */
    private static function publicShipments(array $shipments): array
    {
        $rows = [];
        foreach ($shipments as $shipment) {
            if (empty($shipment['departed'])) {
                continue;
            }
            $rows[] = [
                'id' => (int) ($shipment['id'] ?? 0),
                'mode' => self::modeLabel(is_string($shipment['shippingMode'] ?? null) ? $shipment['shippingMode'] : null),
                'weight' => self::positiveNumber($shipment['weightKg'] ?? null) !== null ? self::formatMeasure($shipment['weightKg'], 'kg') : null,
                'volume' => self::positiveNumber($shipment['volumeM3'] ?? null) !== null ? self::formatMeasure($shipment['volumeM3'], 'm³') : null,
                'freight' => self::zeroOrMore($shipment['freightCost'] ?? null) !== null ? self::formatMoney($shipment['freightCost']) : null,
                'quotedFreight' => self::zeroOrMore($shipment['quotedFreight'] ?? null) !== null ? self::formatMoney($shipment['quotedFreight']) : null,
                'goodsValue' => self::zeroOrMore($shipment['goodsValue'] ?? null) !== null ? self::formatMoney($shipment['goodsValue']) : null,
                'reference' => is_string($shipment['transportReference'] ?? null) && $shipment['transportReference'] !== '' ? $shipment['transportReference'] : null,
                'departedAt' => self::asDate($shipment['departedAt'] ?? null)?->format('d/m/Y'),
                'eta' => self::asDate($shipment['etaOn'] ?? null)?->format('d/m/Y'),
                'arrivedAt' => self::asDate($shipment['arrivedAt'] ?? null)?->format('d/m/Y'),
                'arrivalPlace' => $shipment['arrivalPlace'] ?? null,
                'availableAt' => self::asDate($shipment['availableAt'] ?? null)?->format('d/m/Y'),
                'handoverMode' => ($shipment['handoverMode'] ?? null) === 'delivery' ? 'Livraison' : (($shipment['handoverMode'] ?? null) === 'pickup' ? 'Retrait' : null),
                'handoverPlace' => $shipment['handoverPlace'] ?? null,
                'handedOverAt' => self::asDate($shipment['handedOverAt'] ?? null)?->format('d/m/Y'),
                'receivedBy' => $shipment['receivedBy'] ?? null,
                'legacy' => !empty($shipment['legacy']),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $case
     */
    private static function freightMissing(array $case): bool
    {
        foreach ($case['shipments'] ?? [] as $shipment) {
            if (!empty($shipment['departed']) && self::departureErrors($shipment, false) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $case
     * @param array<int, array<string, mixed>> $byId
     * @return list<int>
     */
    private static function lineIds(array $case, array $byId, string $action): array
    {
        $ids = [];
        foreach (self::lines($case) as $line) {
            $id = (int) ($line['id'] ?? 0);
            $match = match ($action) {
                'purchase' => !self::linePurchased($line),
                'receive' => self::linePurchased($line) && !self::lineReceived($line),
                'warehouse' => self::lineReceived($line) && !self::lineWarehoused($line),
                'depart' => self::lineWarehoused($line) && !self::lineDeparted($line, $byId),
                default => false,
            };
            if ($match) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $case
     * @return list<int>
     */
    private static function shipmentIds(array $case, string $action): array
    {
        $ids = [];
        foreach ($case['shipments'] ?? [] as $shipment) {
            $match = match ($action) {
                'arrive' => !empty($shipment['departed']) && empty($shipment['arrived']),
                'available' => !empty($shipment['arrived']) && empty($shipment['available']),
                'handover' => !empty($shipment['available']) && empty($shipment['handedOver']),
                default => false,
            };
            if ($match) {
                $ids[] = (int) ($shipment['id'] ?? 0);
            }
        }

        return $ids;
    }

    private static function state(string $code, ?string $current): string
    {
        if ($current === null) {
            return 'upcoming';
        }
        if ($code === $current) {
            return 'current';
        }

        return self::position($code) < self::position($current) ? 'done' : 'upcoming';
    }

    /**
     * @param array<string, mixed> $line
     */
    private static function linePurchased(array $line): bool
    {
        return !empty($line['purchased']);
    }

    /**
     * @param array<string, mixed> $line
     */
    private static function lineReceived(array $line): bool
    {
        if (empty($line['received']) || !self::linePurchased($line)) {
            return false;
        }
        $quantity = (int) ($line['quantity'] ?? 0);
        if ($quantity < 1) {
            return false;
        }
        $received = $line['quantityReceived'] ?? null;
        if ($received === null) {
            return true;
        }

        return (int) $received >= $quantity;
    }

    /**
     * @param array<string, mixed> $line
     */
    private static function lineWarehoused(array $line): bool
    {
        return self::lineReceived($line) && !empty($line['warehoused']);
    }

    /**
     * @param array<string, mixed> $line
     * @param array<int, array<string, mixed>> $byId
     */
    private static function lineDeparted(array $line, array $byId): bool
    {
        if (!self::lineWarehoused($line)) {
            return false;
        }
        $id = $line['shipmentId'] ?? null;
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return false;
        }
        $shipment = $byId[(int) $id] ?? null;

        return is_array($shipment) && !empty($shipment['departed']);
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param array<int, array<string, mixed>> $byId
     */
    private static function everyShipment(array $lines, array $byId, string $flag): bool
    {
        if (!self::every($lines, static fn (array $line): bool => self::lineDeparted($line, $byId))) {
            return false;
        }
        foreach ($lines as $line) {
            $shipment = $byId[(int) $line['shipmentId']] ?? null;
            if (!is_array($shipment) || empty($shipment[$flag])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param callable(array<string, mixed>): bool $check
     */
    private static function every(array $lines, callable $check): bool
    {
        if ($lines === []) {
            return false;
        }
        foreach ($lines as $line) {
            if (!$check($line)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $case
     * @return list<array<string, mixed>>
     */
    private static function lines(array $case): array
    {
        $lines = $case['lines'] ?? [];

        return is_array($lines) ? array_values($lines) : [];
    }

    /**
     * @param array<string, mixed> $case
     * @return array<int, array<string, mixed>>
     */
    private static function shipmentsById(array $case): array
    {
        $byId = [];
        foreach ($case['shipments'] ?? [] as $shipment) {
            if (is_array($shipment) && isset($shipment['id'])) {
                $byId[(int) $shipment['id']] = $shipment;
            }
        }

        return $byId;
    }

    private static function articles(int $count): string
    {
        return $count.' '.($count > 1 ? 'articles' : 'article');
    }

    private static function asDate(mixed $value): ?\DateTimeInterface
    {
        return $value instanceof \DateTimeInterface ? $value : null;
    }

    /**
     * @param list<mixed> $dates
     */
    private static function latest(array $dates): ?\DateTimeInterface
    {
        $best = null;
        foreach ($dates as $date) {
            if (!$date instanceof \DateTimeInterface) {
                continue;
            }
            if ($best === null || $date > $best) {
                $best = $date;
            }
        }

        return $best;
    }

    private static function positiveNumber(mixed $value): ?string
    {
        $number = self::normalizeNumber($value);
        if ($number === null || (float) $number <= 0) {
            return null;
        }

        return $number;
    }

    private static function zeroOrMore(mixed $value): ?string
    {
        $number = self::normalizeNumber($value);
        if ($number === null || (float) $number < 0) {
            return null;
        }

        return $number;
    }

    private static function normalizeNumber(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $raw = str_replace([' ', ','], ['', '.'], trim((string) $value));
        if ($raw === '' || !is_numeric($raw)) {
            return null;
        }

        return $raw;
    }

    private static function formatMeasure(mixed $value, string $unit): string
    {
        $number = self::normalizeNumber($value) ?? '0';
        $formatted = rtrim(rtrim(number_format((float) $number, 3, ',', ' '), '0'), ',');

        return $formatted.' '.$unit;
    }

    private static function formatMoney(mixed $value): string
    {
        $number = self::normalizeNumber($value) ?? '0';

        return number_format((float) $number, 0, ',', ' ').' Ar';
    }
}
