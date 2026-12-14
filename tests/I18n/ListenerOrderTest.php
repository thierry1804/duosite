<?php

namespace App\Tests\I18n;

use App\EventListener\PageTranslationSubscriber;
use App\EventListener\PerformanceListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelEvents;

class ListenerOrderTest extends TestCase
{
    public function testPagesAreTranslatedBeforeTheyAreCompressed(): void
    {
        self::assertGreaterThan(
            PerformanceListener::getSubscribedEvents()[KernelEvents::RESPONSE][1],
            PageTranslationSubscriber::getSubscribedEvents()[KernelEvents::RESPONSE][1]
        );
    }
}
