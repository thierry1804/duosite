<?php

namespace App\Tests\Service;

use App\Service\ProductLinkHelper;
use PHPUnit\Framework\TestCase;

class ProductLinkHelperTest extends TestCase
{
    private ProductLinkHelper $helper;

    protected function setUp(): void
    {
        $this->helper = new ProductLinkHelper();
    }

    public function testFullPlatformLinkDoesNotRequireScreenshot(): void
    {
        $url = 'https://detail.1688.com/offer/1234567890.html';

        $this->assertFalse($this->helper->requiresScreenshot($url));
        $this->assertTrue($this->helper->looksLikeKnownPlatform($url));
    }

    public function testShortLinkRequiresScreenshot(): void
    {
        $this->assertTrue($this->helper->requiresScreenshot('https://m.tb.cn/h.abc123'));
        $this->assertTrue($this->helper->requiresScreenshot('CODEPARTAGE123'));
    }

    public function testUnknownHostAcceptedWithWarningSignal(): void
    {
        $url = 'https://example.com/product/1';

        $this->assertFalse($this->helper->looksLikeKnownPlatform($url));
    }
}
