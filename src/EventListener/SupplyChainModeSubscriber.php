<?php

namespace App\EventListener;

use App\Shipping\ShippingCatalog;
use App\SupplyChain\SupplyChain;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/** Donne à SupplyChain (classe statique) les noms de modes lus en base, à la demande. */
class SupplyChainModeSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly ShippingCatalog $catalog)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => 'register',
            ConsoleEvents::COMMAND => 'register',
        ];
    }

    public function register(): void
    {
        SupplyChain::setModeNameResolver($this->catalog->name(...));
    }
}
