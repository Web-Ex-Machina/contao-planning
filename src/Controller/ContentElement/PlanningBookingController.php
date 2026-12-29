<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Controller\ContentElement;

use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WEM\PlanningBundle\Front\BookingPage;

#[AsContentElement('planning_booking', category: 'wem_planning')]
class PlanningBookingController extends AbstractContentElementController
{
    public function __construct(private readonly BookingPage $page)
    {
    }

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        $view = $this->page->handle($request, (int) $model->__get('wem_planning'), (int) $model->__get('wem_planning_type') ?: null, new \DateTimeImmutable());

        if (null !== $view->redirect) {
            return new RedirectResponse($request->getBaseUrl().$request->getPathInfo().$view->redirect, Response::HTTP_SEE_OTHER);
        }

        $template->set('step', $view->step);
        $template->set('view', $view->data);

        // Slots change with every booking: never serve this page from cache.
        $response = $template->getResponse();
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
