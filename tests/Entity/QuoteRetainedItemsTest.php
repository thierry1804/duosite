<?php

namespace App\Tests\Entity;

use App\Entity\ProductProposal;
use App\Entity\Quote;
use App\Entity\QuoteItem;
use App\Entity\QuoteOffer;
use PHPUnit\Framework\TestCase;

class QuoteRetainedItemsTest extends TestCase
{
    public function testAllItemsWithoutAcceptedOffer(): void
    {
        [$quote, $items] = $this->quoteWithItems(4);
        $quote->addOffer($this->offer('sent', [$items[0]]));

        self::assertSame($items, $quote->getRetainedItems());
    }

    public function testOnlyItemsOfAcceptedOffer(): void
    {
        [$quote, $items] = $this->quoteWithItems(4);
        // Deux propositions sur le même article ne le comptent qu'une fois.
        $quote->addOffer($this->offer('accepted', [$items[0], $items[2], $items[2]]));

        self::assertSame([$items[0], $items[2]], $quote->getRetainedItems());
    }

    /**
     * @return array{Quote, list<QuoteItem>}
     */
    private function quoteWithItems(int $count): array
    {
        $quote = new Quote();
        $items = [];
        for ($i = 0; $i < $count; ++$i) {
            $items[] = $item = new QuoteItem();
            $quote->addItem($item);
        }

        return [$quote, $items];
    }

    /**
     * @param list<QuoteItem> $items
     */
    private function offer(string $status, array $items): QuoteOffer
    {
        $offer = (new QuoteOffer())->setStatus($status);
        foreach ($items as $item) {
            $offer->addProductProposal((new ProductProposal())->setQuoteItem($item));
        }

        return $offer;
    }
}
