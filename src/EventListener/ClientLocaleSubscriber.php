<?php

namespace App\EventListener;

use App\Entity\User;
use App\I18n\ClientLocaleStore;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Retient la langue d'un client quand il envoie un formulaire public.
 * Avant le contrôleur, pour que l'e-mail envoyé par la même requête soit déjà dans sa langue.
 */
class ClientLocaleSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ClientLocaleStore $store,
        private readonly Security $security,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => 'onController'];
    }

    public function onController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->isMethod('POST')
            || preg_match('~^(/mg)?/(admin|webhook)~', $request->getPathInfo())
            || $this->security->isGranted('ROLE_ADMIN')) {
            return;
        }

        $emails = [];
        $fields = $request->request->all();
        array_walk_recursive($fields, static function ($value, $key) use (&$emails): void {
            if (\is_string($value) && str_contains(strtolower((string) $key), 'email')) {
                $emails[] = $value;
            }
        });
        $user = $this->security->getUser();
        if ($user instanceof User) {
            $emails[] = $user->getEmail();
        }

        foreach (array_unique($emails) as $email) {
            $this->store->remember($email, $request->getLocale());
        }
    }
}
