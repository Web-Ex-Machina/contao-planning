<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Page-level effects of the manage element: 404 for an invalid personal link,
 * noindex/no-store always.
 */
#[AsEventListener]
class ManageNotFoundListener
{
    public const ATTRIBUTE = '_wem_planning_404';

    public const NOINDEX_ATTRIBUTE = '_wem_planning_noindex';

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $attributes = $event->getRequest()->attributes;
        $response = $event->getResponse();

        if (true === $attributes->get(self::ATTRIBUTE)) {
            $response->setStatusCode(404);
        }

        // The URL carries a personal token: keep it out of caches and search engines.
        if (true === $attributes->get(self::NOINDEX_ATTRIBUTE)) {
            $response->headers->set('X-Robots-Tag', 'noindex');
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-store');
        }
    }
}
