<?php

namespace App\Service;

/**
 * Détecte les liens produit Chine et les formats courts / codes partagés.
 */
class ProductLinkHelper
{
    private const PLATFORM_HOST_FRAGMENTS = [
        '1688.com',
        'taobao.com',
        'tmall.com',
        'pinduoduo.com',
        'yangkeduo.com',
        'mobile.yangkeduo.com',
    ];

    /**
     * Lien court ou code partagé → capture d'écran obligatoire.
     */
    public function requiresScreenshot(?string $raw): bool
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return false;
        }

        if (!preg_match('#^https?://#i', $value)) {
            return true;
        }

        $host = strtolower((string) parse_url($value, PHP_URL_HOST));
        if ($host === '') {
            return true;
        }

        $shortHosts = [
            'm.tb.cn',
            's.tb.cn',
            'u.jd.com',
            'qr.1688.com',
            'qr.taobao.com',
            'e.tb.cn',
            'a.tb.cn',
        ];
        foreach ($shortHosts as $short) {
            if ($host === $short || str_ends_with($host, '.'.$short)) {
                return true;
            }
        }

        if (preg_match('#/(s|share|qr)/#i', $value)) {
            return true;
        }

        return strlen($value) < 40;
    }

    public function looksLikeKnownPlatform(?string $raw): bool
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return false;
        }

        $haystack = strtolower($value);
        foreach (self::PLATFORM_HOST_FRAGMENTS as $fragment) {
            if (str_contains($haystack, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
