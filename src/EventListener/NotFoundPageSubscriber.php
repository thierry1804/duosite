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

        try {
            $content = $this->twig->render('@Twig/Exception/error404.html.twig', ['status_code' => 404]);
        } catch (\Throwable) {
            return;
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
