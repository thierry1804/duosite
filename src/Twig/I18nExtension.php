<?php

namespace App\Twig;

use App\I18n\HtmlTranslator;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class I18nExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        $wrap = static fn (mixed $value, string $flag = '') => '' === (string) $value ? '' : HtmlTranslator::KEEP_START . $flag . $value . HtmlTranslator::KEEP_END;

        return [
            // « keep » : valeur variable à l'intérieur d'une phrase (nom, référence libre…), jamais traduite
            new TwigFilter('keep', static fn (mixed $value) => $wrap($value)),
            // « tr » : valeur à l'intérieur d'une phrase, traduite à part (mode d'envoi, mois, statut…)
            new TwigFilter('tr', static fn (mixed $value) => $wrap($value, HtmlTranslator::LOOKUP)),
        ];
    }
}
