<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\EventListener;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use WEM\PlanningBundle\EventListener\ManageNotFoundListener;

class ManageNotFoundListenerTest extends TestCase
{
    public function testTurnsMarkedPageInto404(): void
    {
        $request = Request::create('/manage');
        $request->attributes->set(ManageNotFoundListener::ATTRIBUTE, true);

        $this->assertSame(404, $this->dispatch($request, HttpKernelInterface::MAIN_REQUEST)->getStatusCode());
    }

    public function testNoindexOnMarkedPage(): void
    {
        $request = Request::create('/manage');
        $request->attributes->set(ManageNotFoundListener::NOINDEX_ATTRIBUTE, true);
        $response = $this->dispatch($request, HttpKernelInterface::MAIN_REQUEST);

        $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function testLeavesOtherResponses(): void
    {
        $plain = $this->dispatch(Request::create('/manage'), HttpKernelInterface::MAIN_REQUEST);
        $this->assertSame(200, $plain->getStatusCode());
        $this->assertFalse($plain->headers->has('X-Robots-Tag'));

        $sub = Request::create('/manage');
        $sub->attributes->set(ManageNotFoundListener::ATTRIBUTE, true);
        $this->assertSame(200, $this->dispatch($sub, HttpKernelInterface::SUB_REQUEST)->getStatusCode());
    }

    private function dispatch(Request $request, int $type): Response
    {
        $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, $type, new Response('page'));
        (new ManageNotFoundListener())($event);

        return $event->getResponse();
    }
}
