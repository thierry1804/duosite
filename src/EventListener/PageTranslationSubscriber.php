<?php

namespace App\EventListener;

use App\I18n\HtmlTranslator;
use App\I18n\PageTranslator;
use App\I18n\TranslationStore;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Traduit les pages publiques (balise <html data-i18n-front>) après leur rendu.
 * Un admin qui a activé la correction au clic reçoit en plus les clés des textes.
 */
class PageTranslationSubscriber implements EventSubscriberInterface
{
    public const EDIT_COOKIE = 'i18n_edit';

    public function __construct(
        private readonly PageTranslator $translator,
        private readonly TranslationStore $store,
        private readonly Security $security,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Avant le routeur : une URL inconnue lève une 404 et les écouteurs suivants ne tournent plus.
            KernelEvents::REQUEST => ['onRequest', 40],
            // Avant le rendu d'erreur, pour que les liens localisés restent générables.
            KernelEvents::EXCEPTION => ['onException', 16],
            // Après les écouteurs qui réécrivent le <head> (priorité 0), avant la compression
            // gzip de PerformanceListener (-10) : une page compressée ne se traduit plus
            KernelEvents::RESPONSE => ['onResponse', -9],
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if ($request->attributes->has('_locale')) {
            return;
        }

        // Sans route (404), Symfony garderait "en" : les URL localisées fr/mg ne se génèrent plus.
        $request->setLocale(preg_match('~^/mg(/|$)~', $request->getPathInfo()) ? 'mg' : 'fr');
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if ($request->attributes->has('_locale')) {
            return;
        }

        $request->setLocale(preg_match('~^/mg(/|$)~', $request->getPathInfo()) ? 'mg' : 'fr');
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();
        $content = $response->getContent();
        if (!\is_string($content)
            || !str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || !preg_match('~<html\b[^>]*\sdata-i18n-front~', substr($content, 0, 2000))) {
            return;
        }

        $locale = $request->getLocale();
        $edit = $this->isEditing($request);
        if (TranslationStore::DEFAULT_LOCALE === $locale && !$edit && !$this->store->overrides($locale)) {
            $response->setContent(str_replace([HtmlTranslator::KEEP_START, HtmlTranslator::KEEP_END], '', $content));

            return;
        }

        $translator = $this->translator->forLocale($locale);
        $content = $translator->translate($content, $edit);

        $scripts = [];
        foreach ($this->store->scriptSources() as $source) {
            $translated = $this->store->get($locale, $source);
            if (null !== $translated) {
                $scripts[$source] = $translated;
            }
        }
        if ($scripts) {
            $content = preg_replace('~<head\b[^>]*>~i', '$0<script>window.I18N=' . addcslashes($this->json($scripts), '\\$') . '</script>', $content, 1);
        }

        if ($edit) {
            $data = [];
            foreach ([...$translator->sources(), ...$this->store->scriptSources()] as $source) {
                $data[HtmlTranslator::hash($source)] = [
                    'source' => $source,
                    'fr' => $this->store->get('fr', $source) ?? $source,
                    'mg' => $this->store->get('mg', $source) ?? '',
                    'script' => \in_array($source, $this->store->scriptSources(), true),
                ];
            }
            $block = '<script type="application/json" id="i18nData">' . $this->json($data) . '</script>';
            $position = strripos($content, '</body>');
            if (false !== $position) {
                $content = substr_replace($content, $block, $position, 0);
            }
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        $response->setContent($content);
    }

    private function isEditing(Request $request): bool
    {
        if ('1' !== $request->cookies->get(self::EDIT_COOKIE)) {
            return false;
        }

        try {
            return $this->security->isGranted('ROLE_ADMIN');
        } catch (\Throwable) {
            return false;
        }
    }

    private function json(array $data): string
    {
        return json_encode($data, \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }
}
