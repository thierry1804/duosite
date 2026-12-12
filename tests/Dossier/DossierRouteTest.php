<?php

namespace App\Tests\Dossier;

use App\Dossier\DossierRoute;
use App\SupplyChain\SupplyChain;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DossierRouteTest extends TestCase
{
    #[DataProvider('quoteStatuses')]
    public function testQuoteStatusPlacesTheDossier(string $status, bool $feeDue, int $stage, string $tone, bool $todo): void
    {
        $route = DossierRoute::forQuote($status, $feeDue);

        self::assertSame($stage, $route->stage);
        self::assertSame($tone, $route->tone);
        self::assertSame($todo, $route->isTodo());
    }

    public static function quoteStatuses(): iterable
    {
        yield 'nouvelle demande' => ['pending', false, 0, '', true];
        yield 'frais dus avant traitement' => ['pending', true, 0, '', true];
        yield 'offre à envoyer' => ['in_progress', false, 1, '', true];
        yield 'chez le client' => ['waiting_customer', false, 1, 'wait', false];
        yield 'frais dus avant conversion' => ['accepted', true, 2, '', true];
        yield 'converti sans suivi' => ['converted', false, 3, '', true];
        yield 'expédié' => ['shipped', false, 4, 'wait', false];
        yield 'livré' => ['delivered', false, 6, 'done', false];
        yield 'rejeté' => ['rejected', false, 0, 'closed', false];
    }

    public function testSupplyCaseOverridesTheStatus(): void
    {
        $route = DossierRoute::forQuote('converted', false, ['floor' => SupplyChain::DEPARTED]);

        self::assertSame(4, $route->stage);
        self::assertSame('En transit', $route->label);
    }

    public function testBlockingAlertIsReportedAsAProblem(): void
    {
        $route = DossierRoute::forOrder('paid', ['floor' => SupplyChain::ARRIVED, 'customsHold' => true]);

        self::assertSame('late', $route->tone);
        self::assertSame('Bloqué aux formalités', $route->label);
        self::assertTrue($route->isTodo());
    }

    public function testHandedOverDossierIsClosedEvenWithAnOldAlert(): void
    {
        $route = DossierRoute::forOrder('delivered', ['floor' => SupplyChain::HANDED_OVER, 'supplierDelay' => true]);

        self::assertSame('done', $route->tone);
        self::assertFalse($route->isOpen());
    }

    public function testCanceledOrderStaysClosed(): void
    {
        self::assertSame('closed', DossierRoute::forOrder('canceled', ['floor' => SupplyChain::DEPARTED])->tone);
    }
}
