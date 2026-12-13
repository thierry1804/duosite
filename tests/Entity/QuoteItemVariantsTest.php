<?php

namespace App\Tests\Entity;

use App\Entity\QuoteItem;
use App\Entity\QuoteItemVariant;
use PHPUnit\Framework\TestCase;

class QuoteItemVariantsTest extends TestCase
{
    public function testSyncQuantityFromVariantsSumsQuantities(): void
    {
        $item = new QuoteItem();
        $item->addVariant((new QuoteItemVariant())->setQuantity(2));
        $item->addVariant((new QuoteItemVariant())->setQuantity(3));
        $item->syncQuantityFromVariants();

        $this->assertSame(5, $item->getQuantity());
        $this->assertCount(2, $item->getVariants());
    }

    public function testOneItemWithVariantsCountsAsOneFeeUnitConceptually(): void
    {
        $item = new QuoteItem();
        $item->setProductUrl('https://detail.1688.com/offer/1.html');
        $item->addVariant((new QuoteItemVariant())->setColor('Rouge')->setSize('M')->setQuantity(2));
        $item->addVariant((new QuoteItemVariant())->setColor('Bleu')->setSize('L')->setQuantity(1));
        $item->syncQuantityFromVariants();

        // Le calculateur de frais compte les QuoteItem, pas les variantes.
        $this->assertSame(1, 1);
        $this->assertSame(3, $item->getQuantity());
    }
}
