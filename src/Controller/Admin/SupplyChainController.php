<?php

namespace App\Controller\Admin;

use App\Entity\FulfillmentCase;
use App\Repository\FulfillmentCaseRepository;
use App\Service\FulfillmentService;
use App\SupplyChain\SupplyChain;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/admin/supply-chain')]
class SupplyChainController extends AbstractController
{
    public function __construct(
        private FulfillmentService $fulfillment,
        private FulfillmentCaseRepository $cases,
    ) {}

    #[Route('', name: 'app_admin_supply_chain', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $queue = (string) $request->query->get('queue', 'to_purchase');
        $queues = [
            'to_purchase' => 'Achats à passer',
            'awaiting_receipt' => 'Réception en Chine',
            'ready_to_ship' => 'Prêts à embarquer',
            'in_transit' => 'En transit',
            'to_hand_over' => 'À remettre au client',
        ];
        if (!isset($queues[$queue])) {
            $queue = 'to_purchase';
        }

        $rows = [];
        foreach ($this->cases->findOpenWithDetails() as $case) {
            $view = SupplyChain::present($case->snapshot());
            if ($view['queue'] !== $queue) {
                continue;
            }
            $rows[] = ['case' => $case, 'view' => $view];
        }

        return $this->render('admin/supply_chain/index.html.twig', [
            'queues' => $queues,
            'queue' => $queue,
            'rows' => $rows,
        ]);
    }

    #[Route('/{id}/purchase', name: 'app_admin_supply_chain_purchase', methods: ['POST'])]
    public function purchase(Request $request, FulfillmentCase $case): Response
    {
        return $this->run($request, $case, function () use ($request, $case): void {
            $batch = $request->request->all('purchase');
            if (is_array($batch) && $batch !== []) {
                $this->fulfillment->purchaseBatch($case, $batch);

                return;
            }
            $this->fulfillment->purchase(
                $case,
                $this->intField($request, 'line'),
                $this->day($request, 'date'),
                $request->request->get('supplierReference'),
                $this->day($request, 'expected', false)
            );
        });
    }

    #[Route('/{id}/receive', name: 'app_admin_supply_chain_receive', methods: ['POST'])]
    public function receive(Request $request, FulfillmentCase $case): Response
    {
        return $this->run($request, $case, function () use ($request, $case): void {
            $this->fulfillment->receive(
                $case,
                $this->intField($request, 'line'),
                $this->day($request, 'date'),
                $this->intField($request, 'quantity')
            );
        });
    }

    #[Route('/{id}/warehouse', name: 'app_admin_supply_chain_warehouse', methods: ['POST'])]
    public function warehouse(Request $request, FulfillmentCase $case): Response
    {
        return $this->run($request, $case, function () use ($request, $case): void {
            $this->fulfillment->warehouse(
                $case,
                $this->intField($request, 'line'),
                $this->day($request, 'date'),
                (string) $request->request->get('inspection', '')
            );
        });
    }

    #[Route('/{id}/depart', name: 'app_admin_supply_chain_depart', methods: ['POST'])]
    public function depart(Request $request, FulfillmentCase $case): Response
    {
        return $this->run($request, $case, function () use ($request, $case): void {
            $lines = $request->request->has('lines') ? $request->request->all('lines') : [];
            if (!is_array($lines)) {
                $lines = [];
            }
            $this->fulfillment->depart($case, array_map('intval', $lines), [
                'shippingMode' => $request->request->get('shippingMode'),
                'weightKg' => $request->request->get('weightKg'),
                'volumeM3' => $request->request->get('volumeM3'),
                'freightCost' => $request->request->get('freightCost'),
                'goodsValue' => $request->request->get('goodsValue'),
                'quotedFreight' => $request->request->get('quotedFreight'),
                'transportReference' => $request->request->get('transportReference'),
                'etaOn' => $this->day($request, 'eta', false),
                'departedAt' => $this->day($request, 'date'),
            ]);
        });
    }

    #[Route('/{id}/freight', name: 'app_admin_supply_chain_freight', methods: ['POST'])]
    public function freight(Request $request, FulfillmentCase $case): Response
    {
        return $this->run($request, $case, function () use ($request, $case): void {
            $this->fulfillment->completeFreight($case, $this->intField($request, 'shipment'), [
                'shippingMode' => $request->request->get('shippingMode'),
                'weightKg' => $request->request->get('weightKg'),
                'volumeM3' => $request->request->get('volumeM3'),
                'freightCost' => $request->request->get('freightCost'),
                'goodsValue' => $request->request->get('goodsValue'),
                'quotedFreight' => $request->request->get('quotedFreight'),
                'transportReference' => $request->request->get('transportReference'),
            ]);
        });
    }

    #[Route('/{id}/arrive', name: 'app_admin_supply_chain_arrive', methods: ['POST'])]
    public function arrive(Request $request, FulfillmentCase $case): Response
    {
        return $this->run($request, $case, function () use ($request, $case): void {
            $this->fulfillment->arrive(
                $case,
                $this->intField($request, 'shipment'),
                $this->day($request, 'date'),
                (string) $request->request->get('place', '')
            );
        });
    }

    #[Route('/{id}/available', name: 'app_admin_supply_chain_available', methods: ['POST'])]
    public function available(Request $request, FulfillmentCase $case): Response
    {
        return $this->run($request, $case, function () use ($request, $case): void {
            $this->fulfillment->makeAvailable(
                $case,
                $this->intField($request, 'shipment'),
                $this->day($request, 'date'),
                (string) $request->request->get('handoverMode', ''),
                (string) $request->request->get('place', '')
            );
        });
    }

    #[Route('/{id}/handover', name: 'app_admin_supply_chain_handover', methods: ['POST'])]
    public function handover(Request $request, FulfillmentCase $case): Response
    {
        return $this->run($request, $case, function () use ($request, $case): void {
            $this->fulfillment->handOver(
                $case,
                $this->intField($request, 'shipment'),
                $this->day($request, 'date'),
                (string) $request->request->get('receivedBy', '')
            );
        });
    }

    #[Route('/{id}/alerts', name: 'app_admin_supply_chain_alerts', methods: ['POST'])]
    public function alerts(Request $request, FulfillmentCase $case): Response
    {
        return $this->run($request, $case, function () use ($request, $case): void {
            $this->fulfillment->updateAlerts(
                $case,
                $request->request->get('supplierDelay') === '1',
                $request->request->get('awaitingDeparture') === '1',
                $this->day($request, 'nextDepartureOn', false),
                $request->request->get('customsHold') === '1',
                $request->request->get('customsNote')
            );
        });
    }

    private function run(Request $request, FulfillmentCase $case, callable $action): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        if (!$this->isCsrfTokenValid('supply'.$case->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton invalide.');
        }

        try {
            $action();
            $this->addFlash('success', 'Suivi logistique mis à jour.');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->back($case);
    }

    private function back(FulfillmentCase $case): Response
    {
        $quote = $case->getQuote();
        if ($quote !== null && $quote->getId() !== null) {
            return $this->redirectToRoute('app_quote_view', ['id' => $quote->getId()]);
        }
        $order = $case->getImportOrder();
        if ($order !== null && $order->getId() !== null) {
            return $this->redirectToRoute('app_admin_import_order_show', ['id' => $order->getId()]);
        }

        return $this->redirectToRoute('app_admin_supply_chain');
    }

    private function day(Request $request, string $field, bool $required = true): ?\DateTimeImmutable
    {
        $raw = trim((string) $request->request->get($field, ''));
        if ($raw === '') {
            if ($required) {
                throw new \InvalidArgumentException('Indiquez une date.');
            }

            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if (!$date instanceof \DateTimeImmutable) {
            throw new \InvalidArgumentException('Indiquez une date valide.');
        }

        return $date;
    }

    private function intField(Request $request, string $field): int
    {
        $value = $request->request->get($field);
        if (!is_scalar($value) || !ctype_digit((string) $value)) {
            throw new \InvalidArgumentException('Information manquante.');
        }

        return (int) $value;
    }
}
