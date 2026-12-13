<?php

namespace App\Twig;

use App\Repository\QuoteSettingsRepository;
use App\Shipping\ShippingCatalog;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class ShippingExtension extends AbstractExtension
{
    public function __construct(
        private readonly ShippingCatalog $catalog,
        private readonly QuoteSettingsRepository $quoteSettings,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('quote_item_price', fn (): int => $this->quoteSettings->getSettings()->getItemPrice()),
            new TwigFunction('shipping_modes', fn (): array => array_values($this->catalog->active())),
            new TwigFunction('shipping_mode', $this->catalog->get(...)),
            new TwigFunction('shipping_mode_name', $this->catalog->name(...)),
            new TwigFunction('shipping_mode_label', $this->catalog->fullLabel(...)),
            new TwigFunction('shipping_mode_code', $this->catalog->normalize(...)),
        ];
    }
}
