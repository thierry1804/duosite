<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class AppExtension extends AbstractExtension
{
    public function getFilters()
    {
        return [
            new TwigFilter('autolink', [$this, 'autolinkFilter']),
            new TwigFilter('autolink_text', [$this, 'autolinkTextFilter'], ['is_safe' => ['html']]),
            new TwigFilter('article_parts', [$this, 'articlePartsFilter']),
        ];
    }

    /**
     * Découpe la description d'un article : un nom (première ligne de texte),
     * les liens réduits au nom du site, et le reste du texte.
     *
     * @return array{title: string, links: list<array{url: string, host: string}>, details: string}
     */
    public function articlePartsFilter(?string $text): array
    {
        $pattern = '~(?:https?://|www\.)[^\s<>"]+(?<![.,:;)])~i';
        $text = str_replace("\r", '', (string) $text);

        preg_match_all($pattern, $text, $matches);
        $links = [];
        foreach (array_unique($matches[0]) as $match) {
            $url = preg_match('~^https?://~i', $match) ? $match : 'http://' . $match;
            $host = preg_replace('~^www\.~i', '', (string) parse_url($url, PHP_URL_HOST));
            $links[] = ['url' => $url, 'host' => $host ?: 'lien'];
        }

        $lines = array_values(array_filter(
            array_map(static fn (string $line): string => trim($line, " \t-–—:"), explode("\n", preg_replace($pattern, '', $text))),
            static fn (string $line): bool => $line !== ''
        ));
        $title = array_shift($lines) ?? '';
        // Un nom trop long reste entier dans les détails.
        if (mb_strlen($title) > 90) {
            array_unshift($lines, $title);
            $title = mb_strimwidth($title, 0, 90, '…');
        }

        return ['title' => $title, 'links' => $links, 'details' => implode("\n", $lines)];
    }

    /**
     * Comme « autolink », sur un texte non échappé : tout est échappé, puis les liens sont créés.
     */
    public function autolinkTextFilter(string $text): string
    {
        return $this->autolinkFilter(htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8'));
    }

    /**
     * Convertit les URLs en liens cliquables sécurisés
     */
    public function autolinkFilter(string $text): string
    {
        // Regex plus robuste pour détecter les URLs
        $pattern = '~(?:(https?)://([^\s<]+)|(www\.[^\s<]+?\.[^\s<]+))(?<![\.,:])~i';
        
        // Remplacer les URLs par des liens avec attributs de sécurité
        return preg_replace_callback($pattern, function($matches) {
            $url = $matches[0];
            
            // Ajouter http:// si l'URL commence par www.
            if (!preg_match('~^https?://~i', $url)) {
                $url = 'http://' . $url;
            }
            
            // Échapper l'URL pour éviter les injections XSS
            $escapedUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            $displayUrl = htmlspecialchars($matches[0], ENT_QUOTES, 'UTF-8');
            
            // Créer le lien avec des attributs de sécurité
            return sprintf(
                '<a href="%s" target="_blank" rel="noopener noreferrer nofollow" class="external-link">%s</a>',
                $escapedUrl,
                $displayUrl
            );
        }, $text);
    }
} 