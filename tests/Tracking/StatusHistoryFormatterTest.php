<?php

namespace App\Tests\Tracking;

use App\Entity\QuoteStatusHistory;
use App\Tracking\StatusHistoryFormatter;
use PHPUnit\Framework\TestCase;

class StatusHistoryFormatterTest extends TestCase
{
    public function testClientHistoryIsNewestFirstAndHidesInternalNoise(): void
    {
        $formatter = new StatusHistoryFormatter();
        $days = $formatter->forClient([
            $this->entry('2026-11-21 17:43:14', 'new', 'pending', 'system', 'Devis créé'),
            $this->entry('2026-11-25 16:17:47', 'pending', 'pending', 'admin@duoimport.mg', 'Paiement confirme (reference: PP261121.1742.D7798, date: 25/11/2026 16:17).'),
            $this->entry('2026-11-25 16:17:52', 'pending', 'in_progress', 'admin@duoimport.mg', 'Devis pris en charge par l\'équipe commerciale'),
            $this->entry('2026-11-25 16:18:00', 'in_progress', 'viewed', 'admin@duoimport.mg', null),
            $this->entry('2026-11-25 17:30:53', 'in_progress', 'waiting_customer', 'admin@duoimport.mg', 'Offre envoyée par email au client - en attente de réponse'),
            $this->entry('2026-11-25 21:39:38', 'waiting_customer', 'accepted', 'client_tracking', 'Offre acceptée par le client. Lignes retenues : Accessoires mobiles — Écouteurs Bluetooth QCY T13 https://www.qcy.com/products/qc… × 6 (75.00 RMB) ; Accessoires mobiles — Powerbank LDNIO PQ25 https://www.tvcmall.com/d… × 4 (68.00 RMB). Lignes retirées : Accessoires mobiles — Chargeur LDNIO A2423C https://www.ldnio.com/product/…. Total : 722,00 RMB.'),
        ]);

        $this->assertSame('25 novembre 2026', $days[0]['label']);
        $this->assertSame('Offre acceptée', $days[0]['events'][0]['title']);
        $this->assertSame('21:39', $days[0]['events'][0]['time']);
        $this->assertSame('Écouteurs Bluetooth QCY T13', $days[0]['events'][0]['kept'][0]['name']);
        $this->assertSame('6', $days[0]['events'][0]['kept'][0]['qty']);
        $this->assertSame('75 RMB', $days[0]['events'][0]['kept'][0]['price']);
        $this->assertSame('Powerbank LDNIO PQ25', $days[0]['events'][0]['kept'][1]['name']);
        $this->assertSame(['Chargeur LDNIO A2423C'], $days[0]['events'][0]['removed']);
        $this->assertSame('722 RMB', $days[0]['events'][0]['total']);

        $titles = array_column($days[0]['events'], 'title');
        $this->assertSame(['Offre acceptée', 'Offre envoyée', 'Demande prise en charge', 'Paiement confirmé'], $titles);
        $this->assertSame('Référence PP261121.1742.D7798', $days[0]['events'][3]['detail']);
        $this->assertSame('21 novembre 2026', $days[1]['label']);
        $this->assertSame('Demande enregistrée', $days[1]['events'][0]['title']);
        $this->assertNull($days[1]['events'][0]['detail']);

        $track = $formatter->track([
            $this->entry('2026-11-21 17:43:14', 'new', 'pending', 'system', 'Devis créé'),
            $this->entry('2026-11-25 16:17:47', 'pending', 'pending', 'admin@duoimport.mg', 'Paiement confirme (reference: PP261121.1742.D7798, date: 25/11/2026 16:17).'),
            $this->entry('2026-11-25 21:39:38', 'waiting_customer', 'accepted', 'client_tracking', 'Offre acceptée par le client. Lignes retenues : Accessoires mobiles — Écouteurs Bluetooth QCY T13 https://www.qcy.com/products/qc… × 6 (75.00 RMB). Total : 450 RMB.'),
        ]);
        $this->assertSame(['Demande', 'Paiement', 'Acceptée'], array_column($track['stops'], 'caption'));
        $this->assertSame('21 nov.', $track['stops'][0]['day']);
        $this->assertSame('PP261121.1742.D7798', $track['payment']);
        $this->assertSame('Acceptée', $track['order']['caption']);
    }

    public function testCustomCommentStaysVisible(): void
    {
        $formatter = new StatusHistoryFormatter();
        $days = $formatter->forClient([
            $this->entry('2026-12-01 09:00:00', 'accepted', 'in_progress', 'admin@duoimport.mg', 'Le fournisseur est en rupture, nouvelle offre en préparation.'),
        ]);

        $this->assertSame('Demande prise en charge', $days[0]['events'][0]['title']);
        $this->assertSame('Le fournisseur est en rupture, nouvelle offre en préparation.', $days[0]['events'][0]['detail']);
    }

    private function entry(string $at, string $old, string $new, string $by, ?string $comment): QuoteStatusHistory
    {
        $entry = new QuoteStatusHistory();
        $entry->setOldStatus($old);
        $entry->setNewStatus($new);
        $entry->setChangedBy($by);
        $entry->setComment($comment);
        $entry->setCreatedAt(new \DateTimeImmutable($at));

        return $entry;
    }
}
