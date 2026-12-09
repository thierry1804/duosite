<?php

namespace App\Tests\SupplyChain;

use App\SupplyChain\SupplyChain;
use PHPUnit\Framework\TestCase;

class SupplyChainTest extends TestCase
{
    public function testOrderStaysConfirmedUntilEveryLineIsPurchased(): void
    {
        $case = $this->order([
            $this->line(purchased: true),
            $this->line(),
        ]);

        $this->assertSame(SupplyChain::CONFIRMED, SupplyChain::current($case));
        $this->assertSame('to_purchase', SupplyChain::queue($case));
    }

    public function testReceiptDoesNotAdvanceUntilQuantityIsComplete(): void
    {
        $case = $this->order([
            $this->line(purchased: true, received: true, quantity: 4, quantityReceived: 2),
        ]);

        $view = SupplyChain::present($case);

        $this->assertSame(SupplyChain::PURCHASED, $view['current']);
        $this->assertTrue($view['alerts']['partial']);
        $this->assertSame('awaiting_receipt', $view['queue']);
        $this->assertSame('receive', $view['next']);
    }

    public function testDepartureRequiresWeightVolumeModeAndFreight(): void
    {
        $errors = SupplyChain::departureErrors([
            'shippingMode' => 'maritime',
            'weightKg' => '',
            'volumeM3' => '0.2',
            'freightCost' => '150000',
            'goodsValue' => '800000',
        ]);

        $this->assertNotEmpty($errors);

        $this->assertSame([], SupplyChain::departureErrors([
            'shippingMode' => 'maritime',
            'weightKg' => '12.4',
            'volumeM3' => '0.18',
            'freightCost' => '0',
            'goodsValue' => '800000',
        ]));
    }

    public function testLegacyDepartureDoesNotRequireFreightFigures(): void
    {
        $this->assertSame([], SupplyChain::departureErrors([
            'shippingMode' => null,
            'weightKg' => null,
            'volumeM3' => null,
            'freightCost' => null,
            'goodsValue' => null,
        ], true));
    }

    public function testOneDepartedLineDoesNotCloseTheOrder(): void
    {
        $case = $this->order(
            [
                $this->line(purchased: true, received: true, warehoused: true, shipmentId: 1),
                $this->line(purchased: true, received: true, warehoused: true),
            ],
            [
                $this->shipment(1, departed: true),
            ]
        );

        $view = SupplyChain::present($case);

        $this->assertSame(SupplyChain::WAREHOUSED, $view['current']);
        $this->assertSame('ready_to_ship', $view['queue']);
        $this->assertSame('1 article au dépôt, 1 déjà parti', $view['steps'][3]['detail']);
    }

    public function testCustomsShowsOnlyWhileArrivalIsBlocked(): void
    {
        $case = $this->order(
            [$this->line(purchased: true, received: true, warehoused: true, shipmentId: 1)],
            [$this->shipment(1, departed: true, arrived: true)],
            ['customsHold' => true, 'customsNote' => 'Dossier en attente']
        );

        $view = SupplyChain::present($case);

        $this->assertSame(SupplyChain::ARRIVED, $view['current']);
        $this->assertSame('Formalités en cours', $view['steps'][5]['detail']);

        $case['shipments'][0]['available'] = true;
        $case['shipments'][0]['availableAt'] = new \DateTimeImmutable('2026-03-01');
        $released = SupplyChain::present($case);

        $this->assertSame(SupplyChain::AVAILABLE, $released['current']);
        $this->assertNull($released['steps'][5]['detail']);
    }

    public function testLegacyShippedOrderShowsDepartureWithoutInventedDates(): void
    {
        $when = new \DateTimeImmutable('2026-02-10 09:00:00');
        $case = $this->order(
            [$this->line(purchased: true, received: true, warehoused: true, shipmentId: 1)],
            [$this->shipment(1, departed: true, departedAt: $when, legacy: true)],
            ['floor' => SupplyChain::DEPARTED]
        );

        $view = SupplyChain::present($case);

        $this->assertSame(SupplyChain::DEPARTED, $view['current']);
        $this->assertSame('done', $view['steps'][0]['state']);
        $this->assertNull($view['steps'][0]['date']);
        $this->assertSame('done', $view['steps'][1]['state']);
        $this->assertSame('current', $view['steps'][4]['state']);
        $this->assertSame('10/02/2026', $view['steps'][4]['date']);
        $this->assertSame('upcoming', $view['steps'][5]['state']);
        $this->assertFalse($view['notified'][SupplyChain::RECEIVED]);
        $this->assertTrue($view['notified'][SupplyChain::DEPARTED]);
    }

    public function testHandedOverHighlightsTheLastStep(): void
    {
        $case = $this->order(
            [$this->line(purchased: true, received: true, warehoused: true, shipmentId: 1)],
            [$this->shipment(1, departed: true, arrived: true, available: true, handedOver: true)]
        );

        $view = SupplyChain::present($case);

        $this->assertSame(SupplyChain::HANDED_OVER, $view['current']);
        $this->assertSame('done', $view['queue']);
        $this->assertSame('current', $view['steps'][7]['state']);
        $this->assertSame('none', $view['next']);
    }

    public function testLegacyStatusMapping(): void
    {
        $this->assertSame(SupplyChain::CONFIRMED, SupplyChain::legacyMilestone('quote', 'converted'));
        $this->assertSame(SupplyChain::DEPARTED, SupplyChain::legacyMilestone('quote', 'shipped'));
        $this->assertSame(SupplyChain::HANDED_OVER, SupplyChain::legacyMilestone('quote', 'delivered'));
        $this->assertNull(SupplyChain::legacyMilestone('quote', 'accepted'));
        $this->assertSame(SupplyChain::DEPARTED, SupplyChain::legacyMilestone('import', 'in_transit'));
        $this->assertSame(SupplyChain::CONFIRMED, SupplyChain::legacyMilestone('import', 'paid'));
        $this->assertNull(SupplyChain::legacyMilestone('import', 'registered'));
    }

    public function testAwaitingDepartureIsVisibleOnTheWarehouseStep(): void
    {
        $case = $this->order(
            [$this->line(purchased: true, received: true, warehoused: true)],
            [],
            [
                'awaitingDeparture' => true,
                'nextDepartureOn' => new \DateTimeImmutable('2026-04-02'),
            ]
        );

        $view = SupplyChain::present($case);

        $this->assertSame('En attente du prochain départ — 02/04/2026', $view['steps'][3]['detail']);
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param list<array<string, mixed>> $shipments
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public function testArticleNameDropsTheProductUrl(): void
    {
        $name = SupplyChain::articleName("Écouteurs Bluetooth QCY T13\nhttps://www.qcy.com/products/qcy-t13-wireless-earphones\nQuatre microphones avec réduction du bruit");

        $this->assertSame('Écouteurs Bluetooth QCY T13', $name);
    }

    public function testParseDayReadsFrenchDates(): void
    {
        $this->assertSame('2026-12-09', SupplyChain::parseDay('09/12/2026')->format('Y-m-d'));
        $this->assertSame('2026-12-09', SupplyChain::parseDay('9/12/2026')->format('Y-m-d'));

        $this->expectException(\InvalidArgumentException::class);
        SupplyChain::parseDay('31/02/2026');
    }

    private function order(array $lines, array $shipments = [], array $extra = []): array
    {
        return array_merge([
            'confirmedAt' => new \DateTimeImmutable('2026-01-01'),
            'floor' => null,
            'awaitingDeparture' => false,
            'nextDepartureOn' => null,
            'supplierDelay' => false,
            'customsHold' => false,
            'customsNote' => null,
            'lines' => $lines,
            'shipments' => $shipments,
        ], $extra);
    }

    /**
     * @return array<string, mixed>
     */
    private function line(
        bool $purchased = false,
        bool $received = false,
        bool $warehoused = false,
        int $quantity = 2,
        ?int $quantityReceived = null,
        ?int $shipmentId = null,
        ?string $inspection = null,
    ): array {
        return [
            'id' => 1,
            'label' => 'Article',
            'quantity' => $quantity,
            'purchased' => $purchased,
            'purchasedAt' => $purchased ? new \DateTimeImmutable('2026-01-02') : null,
            'received' => $received,
            'receivedAt' => $received ? new \DateTimeImmutable('2026-01-03') : null,
            'quantityReceived' => $quantityReceived,
            'warehoused' => $warehoused,
            'warehousedAt' => $warehoused ? new \DateTimeImmutable('2026-01-04') : null,
            'inspection' => $inspection,
            'shipmentId' => $shipmentId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function shipment(
        int $id,
        bool $departed = false,
        bool $arrived = false,
        bool $available = false,
        bool $handedOver = false,
        bool $legacy = false,
        ?\DateTimeImmutable $departedAt = null,
    ): array {
        return [
            'id' => $id,
            'legacy' => $legacy,
            'shippingMode' => $legacy ? null : 'maritime',
            'weightKg' => $legacy ? null : '10.000',
            'volumeM3' => $legacy ? null : '0.200',
            'freightCost' => $legacy ? null : '100000.00',
            'goodsValue' => $legacy ? null : '500000.00',
            'quotedFreight' => null,
            'transportReference' => null,
            'departed' => $departed,
            'departedAt' => $departed ? ($departedAt ?? new \DateTimeImmutable('2026-01-10')) : null,
            'etaOn' => null,
            'arrived' => $arrived,
            'arrivedAt' => $arrived ? new \DateTimeImmutable('2026-02-20') : null,
            'arrivalPlace' => $arrived ? 'Toamasina' : null,
            'available' => $available,
            'availableAt' => $available ? new \DateTimeImmutable('2026-02-22') : null,
            'handoverMode' => $available ? 'pickup' : null,
            'handoverPlace' => $available ? 'Dépôt Duo' : null,
            'handedOver' => $handedOver,
            'handedOverAt' => $handedOver ? new \DateTimeImmutable('2026-02-25') : null,
            'receivedBy' => $handedOver ? 'Rakoto' : null,
        ];
    }
}
