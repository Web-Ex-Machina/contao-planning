<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Controller;

use Contao\ContentModel;
use Contao\CoreBundle\Twig\FragmentTemplate;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WEM\PlanningBundle\Controller\ContentElement\PlanningBookingController;
use WEM\PlanningBundle\Front\BookingPage;
use WEM\PlanningBundle\Front\PageView;

class PlanningBookingControllerTest extends TestCase
{
    public function testSuccessRedirects303(): void
    {
        $response = $this->call(new PageView('redirect', redirect: '?done=5&k=abc'), Request::create('https://example.com/book.html?slot=x', 'POST'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(303, $response->getStatusCode());
        $this->assertSame('/book.html?done=5&k=abc', $response->getTargetUrl());
    }

    public function testRendersStepAndPassesElementSettings(): void
    {
        $data = [];
        $response = $this->call(new PageView('day', ['week' => []]), Request::create('/book'), $data, planning: 3, type: 9);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('day', $data['step']);
        $this->assertSame(['week' => []], $data['view']);
        $this->assertSame([3, 9], $data['args']);
    }

    public function testResponseIsNotCacheable(): void
    {
        $response = $this->call(new PageView('day'), Request::create('/book'));

        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function call(PageView $view, Request $request, array &$data = [], int $planning = 1, int $type = 0): Response
    {
        $page = $this->createStub(BookingPage::class);
        $page
            ->method('handle')
            ->willReturnCallback(
                static function (Request $r, int $p, int|null $t) use ($view, &$data): PageView {
                    $data['args'] = [$p, $t];

                    return $view;
                },
            )
        ;

        $model = $this->createStub(ContentModel::class);
        $model
            ->method('__get')
            ->willReturnCallback(static fn (string $key): mixed => ['wem_planning' => $planning, 'wem_planning_type' => $type][$key] ?? null)
        ;

        $template = new FragmentTemplate(
            'content_element/planning_booking',
            static function (FragmentTemplate $t) use (&$data): Response {
                $data += $t->getData();

                return new Response('ok');
            },
        );

        $controller = new PlanningBookingController($page);
        $method = new \ReflectionMethod($controller, 'getResponse');

        return $method->invoke($controller, $template, $model, $request);
    }
}
