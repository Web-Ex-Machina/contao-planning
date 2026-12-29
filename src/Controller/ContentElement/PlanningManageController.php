<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Controller\ContentElement;

use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use WEM\PlanningBundle\EventListener\ManageNotFoundListener;
use WEM\PlanningBundle\Front\ManagePage;

#[AsContentElement('planning_manage', category: 'wem_planning')]
class PlanningManageController extends AbstractContentElementController
{
    public function __construct(
        private readonly ManagePage $page,
        private readonly RequestStack $requestStack,
    ) {
    }

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        $view = $this->page->handle($request, new \DateTimeImmutable());

        if (null !== $view->redirect) {
            return new RedirectResponse($request->getBaseUrl().$request->getPathInfo().$view->redirect, Response::HTTP_SEE_OTHER);
        }

        $main = $this->requestStack->getMainRequest();
        $main?->attributes->set(ManageNotFoundListener::NOINDEX_ATTRIBUTE, true);

        if (404 === $view->status) {
            $main?->attributes->set(ManageNotFoundListener::ATTRIBUTE, true);
        }

        $template->set('step', $view->step);
        $template->set('view', $view->data);

        // The URL carries a personal token: keep it out of caches and search engines.
        $response = $template->getResponse();
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
