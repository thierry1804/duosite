<?php

namespace App\I18n;

/** Applique le catalogue d'une langue à un document ou à un texte. */
class PageTranslator
{
    public function __construct(private readonly TranslationStore $store)
    {
    }

    public function forLocale(string $locale): HtmlTranslator
    {
        return new HtmlTranslator(fn (string $source) => $this->store->get($locale, $source));
    }

    public function html(string $html, string $locale): string
    {
        return $this->forLocale($locale)->translate($html);
    }

    /** Objet d'e-mail : à défaut du texte entier, traduit ses morceaux séparés par « : », « - » ou « — ». */
    public function subject(string $subject, string $locale): string
    {
        $translator = $this->forLocale($locale);
        $whole = $translator->translateText($subject);
        if ($whole !== $translator->strip($subject)) {
            return $whole;
        }

        $parts = preg_split('~( : | - | — )~u', $subject, -1, \PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            if (0 === $i % 2) {
                $parts[$i] = $translator->translateText($part);
            }
        }

        return implode('', $parts);
    }
}
