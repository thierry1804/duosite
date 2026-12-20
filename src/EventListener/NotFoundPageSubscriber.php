<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

/**
 * Affiche la page 404 du site, y compris en mode debug (sinon Symfony montre sa page technique).
 */
class NotFoundPageSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest() || !$event->getThrowable() instanceof NotFoundHttpException) {
            return;
        }

        $request = $event->getRequest();
        if ($request->getRequestFormat() !== 'html' && !str_contains((string) $request->headers->get('Accept'), 'text/html')) {
            return;
        }

        if (!$request->attributes->has('_locale')) {
            $request->setLocale(preg_match('~^/mg(/|$)~', $request->getPathInfo()) ? 'mg' : 'fr');
        }

        try {
            $content = $this->twig->render('@Twig/Exception/error404.html.twig', ['status_code' => 404]);
        } catch (\Throwable) {
            $mg = str_starts_with($request->getPathInfo(), '/mg');
            $home = $mg ? '/mg' : '/';
            $lang = $mg ? 'mg' : 'fr';
            $content = '<!DOCTYPE html><html lang="'.$lang.'"><head><meta charset="UTF-8"><title>Page introuvable</title></head><body><h1>Page introuvable</h1><p><a href="'.$home.'">Retour à l\'accueil</a></p></body></html>';
        }

        $event->setResponse(new Response($content, Response::HTTP_NOT_FOUND));
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => ['onKernelException', 10],
        ];
    }
}
