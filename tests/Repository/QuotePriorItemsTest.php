<?php

namespace App\Tests\Repository;

use App\Entity\Quote;
use App\Entity\User;
use App\Repository\QuoteRepository;
use PHPUnit\Framework\TestCase;

class QuotePriorItemsTest extends TestCase
{
    private function userWithId(int $id): User
    {
        $user = new User();
        $ref = new \ReflectionProperty(User::class, 'id');
        $ref->setAccessible(true);
        $ref->setValue($user, $id);

        return $user;
    }

    private function quoteWithId(int $id, User $user, string $createdAt): Quote
    {
        $quote = new Quote();
        $quote->setUser($user);
        $quote->setCreatedAt(new \DateTimeImmutable($createdAt));
        $ref = new \ReflectionProperty(Quote::class, 'id');
        $ref->setAccessible(true);
        $ref->setValue($quote, $id);

        return $quote;
    }

    public function testCountsOnlyEarlierQuotesOfTheSameAccount(): void
    {
        $user = $this->userWithId(7);
        $current = $this->quoteWithId(30, $user, '2026-06-01 12:00:00');
        $rows = [
            ['id' => 10, 'createdAt' => new \DateTimeImmutable('2026-05-01 12:00:00'), 'itemCount' => 1],
            ['id' => 20, 'createdAt' => new \DateTimeImmutable('2026-06-01 12:00:00'), 'itemCount' => 1],
            ['id' => 30, 'createdAt' => new \DateTimeImmutable('2026-06-01 12:00:00'), 'itemCount' => 1],
            ['id' => 40, 'createdAt' => new \DateTimeImmutable('2026-07-01 12:00:00'), 'itemCount' => 4],
        ];

        $this->assertSame(2, QuoteRepository::sumPriorFromRows($current, $rows));
    }

    public function testUnsavedQuoteCountsEveryExistingRow(): void
    {
        $user = $this->userWithId(7);
        $draft = new Quote();
        $draft->setUser($user);
        $rows = [
            ['id' => 10, 'createdAt' => new \DateTimeImmutable('2026-05-01 12:00:00'), 'itemCount' => 1],
            ['id' => 40, 'createdAt' => new \DateTimeImmutable('2026-07-01 12:00:00'), 'itemCount' => 4],
        ];

        $this->assertSame(5, QuoteRepository::sumPriorFromRows($draft, $rows));
    }

    public function testNoUserMeansNoConsumedArticles(): void
    {
        $quote = new Quote();

        $this->assertSame(0, QuoteRepository::sumPriorFromRows($quote, [
            ['id' => 10, 'createdAt' => new \DateTimeImmutable('2026-05-01 12:00:00'), 'itemCount' => 2],
        ]));
    }
}
