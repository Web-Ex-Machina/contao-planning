<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Controller;

use Contao\ContentModel;
use Contao\CoreBundle\Twig\FragmentTemplate;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use WEM\PlanningBundle\Controller\ContentElement\PlanningManageController;
use WEM\PlanningBundle\EventListener\ManageNotFoundListener;
use WEM\PlanningBundle\Front\ManagePage;
use WEM\PlanningBundle\Front\PageView;

class PlanningManageControllerTest extends TestCase
{
    public function testInvalidMarksMainRequestNotFound(): void
    {
        $main = Request::create('/manage?booking=x');
        $this->call(new PageView('invalid', status: 404), Request::create('/manage?booking=x'), $main);

        $this->assertTrue($main->attributes->get(ManageNotFoundListener::ATTRIBUTE));
    }

    public function testNoindexHeaders(): void
    {
        $main = Request::create('/manage');
        $response = $this->call(new PageView('summary'), $main, $main);

        $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertFalse($main->attributes->has(ManageNotFoundListener::ATTRIBUTE));
        $this->assertTrue($main->attributes->get(ManageNotFoundListener::NOINDEX_ATTRIBUTE));
    }

    public function testRedirect303(): void
    {
        $main = Request::create('https://example.com/manage.html?booking=x', 'POST');
        $response = $this->call(new PageView('redirect', redirect: '?booking=x&moved=1'), $main, $main);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(303, $response->getStatusCode());
        $this->assertSame('/manage.html?booking=x&moved=1', $response->getTargetUrl());
    }

    private function call(PageView $view, Request $request, Request $main): Response
    {
        $page = $this->createStub(ManagePage::class);
        $page
            ->method('handle')
            ->willReturn($view)
        ;

        $stack = new RequestStack();
        $stack->push($main);

        $template = new FragmentTemplate('content_element/planning_manage', static fn (): Response => new Response('ok'));
        $controller = new PlanningManageController($page, $stack);

        return (new \ReflectionMethod($controller, 'getResponse'))->invoke($controller, $template, $this->createStub(ContentModel::class), $request);
    }
}
