<?php

namespace App\Tests\Entity;

use App\Entity\QuoteOffer;
use PHPUnit\Framework\TestCase;

class QuoteOfferValidityTest extends TestCase
{
    public function testMarkValidForDaysSetsFutureDate(): void
    {
        $offer = new QuoteOffer();
        $offer->markValidForDays(7);

        $this->assertNotNull($offer->getValidUntil());
        $this->assertFalse($offer->isExpired());
        $this->assertGreaterThan(new \DateTimeImmutable('+6 days'), $offer->getValidUntil());
    }

    public function testExpiredWhenValidUntilInPast(): void
    {
        $offer = new QuoteOffer();
        $offer->setValidUntil(new \DateTimeImmutable('-1 day'));

        $this->assertTrue($offer->isExpired());
    }

    public function testNotExpiredWhenNoValidUntil(): void
    {
        $offer = new QuoteOffer();

        $this->assertFalse($offer->isExpired());
    }
}
