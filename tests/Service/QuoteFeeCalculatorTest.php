<?php

namespace App\Tests\Service;

use App\Entity\Quote;
use App\Entity\QuoteItem;
use App\Entity\QuoteSettings;
use App\Entity\User;
use App\Repository\QuoteRepository;
use App\Repository\QuoteSettingsRepository;
use App\Service\QuoteFeeCalculator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class QuoteFeeCalculatorTest extends TestCase
{
    private QuoteSettingsRepository&MockObject $settingsRepository;
    private QuoteRepository&MockObject $quoteRepository;
    private QuoteFeeCalculator $calculator;

    protected function setUp(): void
    {
        $this->settingsRepository = $this->createMock(QuoteSettingsRepository::class);
        $this->quoteRepository = $this->createMock(QuoteRepository::class);
        $this->quoteRepository->method('sumPriorItemCount')->willReturn(0);
        $this->calculator = new QuoteFeeCalculator($this->settingsRepository, $this->quoteRepository);
    }

    private function quoteWithItems(int $itemCount): Quote
    {
        $quote = new Quote();
        for ($i = 0; $i < $itemCount; $i++) {
            $quote->addItem(new QuoteItem());
        }

        return $quote;
    }

    private function userWithId(int $id): User
    {
        $user = new User();
        $ref = new \ReflectionProperty(User::class, 'id');
        $ref->setAccessible(true);
        $ref->setValue($user, $id);

        return $user;
    }

    public function testNoFeeWhenAccountStillHasFreeSlots(): void
    {
        $this->settingsRepository->method('getSettings')->willReturn(new QuoteSettings());
        $quote = $this->quoteWithItems(2);

        $result = $this->calculator->calculateFee($quote);

        $this->assertSame(0, $result['totalFee']);
        $this->assertSame(0, $result['paidItems']);
        $this->assertFalse($result['paymentRequired']);
        $this->assertSame('not_required', $quote->getPaymentStatus());
    }

    public function testFeeChargedForItemsBeyondAccountFreeLimit(): void
    {
        $settings = new QuoteSettings();
        $settings->setItemPrice(1500);
        $this->settingsRepository->method('getSettings')->willReturn($settings);

        $quote = $this->quoteWithItems(5);
        $result = $this->calculator->calculateFee($quote, 0);

        $this->assertSame(3, $result['paidItems']);
        $this->assertSame(2, $result['freeItems']);
        $this->assertSame(4500, $result['totalFee']);
        $this->assertTrue($result['paymentRequired']);
        $this->assertSame('pending', $quote->getPaymentStatus());
    }

    public function testFallsBackToDefaultItemPriceWhenSettingsRowHasDefaultPrice(): void
    {
        $this->settingsRepository->method('getSettings')->willReturn(new QuoteSettings());
        $quote = $this->quoteWithItems(3);

        $result = $this->calculator->calculateFee($quote, 0);

        $this->assertSame(2000, $result['itemPrice']);
        $this->assertSame(2000, $result['totalFee']);
    }

    public function testKeepsCompletedPaymentStatusOnRecalculation(): void
    {
        $this->settingsRepository->method('getSettings')->willReturn(new QuoteSettings());
        $quote = $this->quoteWithItems(4);
        $quote->setPaymentStatus('completed');

        $result = $this->calculator->calculateFee($quote, 0);

        $this->assertSame('completed', $quote->getPaymentStatus());
        $this->assertFalse($result['paymentRequired']);
        $this->assertSame(2, $result['paidItems']);
    }

    public function testSecondSingleItemQuoteStaysFree(): void
    {
        $this->settingsRepository->method('getSettings')->willReturn(new QuoteSettings());
        $quote = $this->quoteWithItems(1);
        $quote->setUser($this->userWithId(42));

        $result = $this->calculator->calculateFee($quote, 1);

        $this->assertSame(0, $result['paidItems']);
        $this->assertSame(1, $result['freeItems']);
        $this->assertFalse($result['paymentRequired']);
        $this->assertSame('not_required', $quote->getPaymentStatus());
        $this->assertFalse($result['isFirstQuote']);
    }

    public function testThirdSingleItemQuoteIsPaid(): void
    {
        $this->settingsRepository->method('getSettings')->willReturn(new QuoteSettings());
        $quote = $this->quoteWithItems(1);
        $quote->setUser($this->userWithId(42));

        $result = $this->calculator->calculateFee($quote, 2);

        $this->assertSame(1, $result['paidItems']);
        $this->assertSame(0, $result['freeItems']);
        $this->assertSame(2000, $result['totalFee']);
        $this->assertTrue($result['paymentRequired']);
        $this->assertSame('pending', $quote->getPaymentStatus());
    }

    public function testPartialFreeSlotOnLaterQuote(): void
    {
        $settings = new QuoteSettings();
        $settings->setItemPrice(1500);
        $this->settingsRepository->method('getSettings')->willReturn($settings);

        $quote = $this->quoteWithItems(3);
        $result = $this->calculator->calculateFee($quote, 1);

        $this->assertSame(1, $result['freeItems']);
        $this->assertSame(2, $result['paidItems']);
        $this->assertSame(3000, $result['totalFee']);
        $this->assertSame(1, $result['freeRemaining']);
    }

    public function testExplicitPriorCountSkipsRepositoryLookup(): void
    {
        $settingsRepository = $this->createMock(QuoteSettingsRepository::class);
        $settingsRepository->method('getSettings')->willReturn(new QuoteSettings());
        $quoteRepository = $this->createMock(QuoteRepository::class);
        $quoteRepository->expects($this->never())->method('sumPriorItemCount');
        $calculator = new QuoteFeeCalculator($settingsRepository, $quoteRepository);

        $result = $calculator->calculateFee($this->quoteWithItems(1), 2);

        $this->assertSame(1, $result['paidItems']);
    }

    public function testPendingQuoteBecomesFreeWhenPriorCountLeavesASlot(): void
    {
        $this->settingsRepository->method('getSettings')->willReturn(new QuoteSettings());
        $quote = $this->quoteWithItems(1);
        $quote->setPaymentStatus('pending');

        $this->calculator->calculateFee($quote, 0);

        $this->assertSame('not_required', $quote->getPaymentStatus());
    }

    public function testCompletedQuoteStaysCompletedWhenRecalculationIsFree(): void
    {
        $this->settingsRepository->method('getSettings')->willReturn(new QuoteSettings());
        $quote = $this->quoteWithItems(1);
        $quote->setPaymentStatus('completed');

        $result = $this->calculator->calculateFee($quote, 0);

        $this->assertSame('completed', $quote->getPaymentStatus());
        $this->assertSame(0, $result['paidItems']);
        $this->assertFalse($result['paymentRequired']);
    }
}
