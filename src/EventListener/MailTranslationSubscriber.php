<?php

namespace App\EventListener;

use App\I18n\ClientLocaleStore;
use App\I18n\HtmlTranslator;
use App\I18n\PageTranslator;
use App\I18n\TranslationStore;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\RouterInterface;

/** Traduit chaque e-mail dans la langue de son destinataire principal. */
class MailTranslationSubscriber implements EventSubscriberInterface
{
    private const PUBLIC_PATHS = 'tracking|user|quote|commande-import|suivi-commande|cgv|privacy-policy|login|register|forgot-password|contact|services|tarifs|about|paiement-papi';

    public function __construct(
        private readonly PageTranslator $translator,
        private readonly ClientLocaleStore $clients,
        private readonly RouterInterface $router,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Après le rendu des TemplatedEmail (priorité 0)
        return [MessageEvent::class => ['onMessage', -10]];
    }

    public function onMessage(MessageEvent $event): void
    {
        $email = $event->getMessage();
        if (!$email instanceof Email) {
            return;
        }

        $to = $email->getTo()[0] ?? null;
        $locale = $to ? $this->clients->get($to->getAddress()) : TranslationStore::DEFAULT_LOCALE;
        $marks = [HtmlTranslator::KEEP_START, HtmlTranslator::KEEP_END];
        $html = $email->getHtmlBody();
        $text = $email->getTextBody();

        if (TranslationStore::DEFAULT_LOCALE === $locale) {
            if (\is_string($html)) {
                $email->html(str_replace($marks, '', $html));
            }
            if (\is_string($text)) {
                $email->text(str_replace($marks, '', $text));
            }

            return;
        }

        if (null !== $email->getSubject()) {
            $email->subject($this->translator->subject($email->getSubject(), $locale));
        }
        if (\is_string($html)) {
            $html = $this->localizeLinks($this->translator->html($html, $locale), $locale);
            $email->html($html);
            // La version texte, restée en français, est refaite depuis le HTML traduit
            if (\is_string($text)) {
                $email->text(trim(html_entity_decode(strip_tags(preg_replace('~<(style|script)\b.*?</\1>~si', '', $html)), \ENT_QUOTES | \ENT_HTML5)));
            }
        }
    }

    private function localizeLinks(string $html, string $locale): string
    {
        $host = preg_quote($this->router->getContext()->getHost(), '~');

        return preg_replace(
            '~(href="(?:https?://(?:' . $host . '|(?:www\.)?duoimport\.mg)(?::\d+)?)?)(/(?:' . self::PUBLIC_PATHS . ')(?=[/?#"]))~i',
            '$1/' . $locale . '$2',
            $html
        );
    }
}
