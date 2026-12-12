<?php

namespace App\Twig;

use App\Dossier\DossierBoard;
use App\Dossier\DossierRoute;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

class DossierExtension extends AbstractExtension
{
    public function __construct(private readonly DossierBoard $board)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('admin_counts', $this->board->counts(...)),
            new TwigFunction('quote_route', $this->board->quoteRoute(...)),
            new TwigFunction('order_route', $this->board->orderRoute(...)),
            new TwigFunction('route_stages', static fn (): array => DossierRoute::STAGES),
        ];
    }

    public function getFilters(): array
    {
        return [new TwigFilter('since', [self::class, 'since'])];
    }

    /** Ancienneté courte : « 5 min », « 3 h », « 12 j ». */
    public static function since(\DateTimeInterface $date): string
    {
        $seconds = max(0, time() - $date->getTimestamp());

        return match (true) {
            $seconds < 3600 => max(1, intdiv($seconds, 60)).' min',
            $seconds < 86400 => intdiv($seconds, 3600).' h',
            default => intdiv($seconds, 86400).' j',
        };
    }
}
